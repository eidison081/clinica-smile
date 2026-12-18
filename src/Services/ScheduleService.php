<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Professional;
use App\Models\ScheduleBlock;

/**
 * Agenda: disponibilidade, criação e reagendamento.
 *
 * Regras do servidor (nada disso vem do cliente):
 * - especialidade: na busca automática de horários, só profissionais da
 *   especialidade do procedimento, sem fallback para "qualquer um"
 *   (profissional escolhido explicitamente é respeitado);
 * - duração: sempre a do procedimento gravada no banco;
 * - status/origem do agendamento: definidos aqui, nunca pelo formulário;
 * - datas e horários precisam existir de verdade (31/02 não passa);
 * - criar/reagendar confere conflito e grava na mesma transação
 *   (BEGIN IMMEDIATE no SQLite; SELECT ... FOR UPDATE no MySQL),
 *   respeitando uma transação já aberta por quem chamou.
 */
final class ScheduleService
{
    public static function isRealDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    public static function isRealTime(string $time): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr($time, 0, 5))
            && strlen(trim($time)) === 5;
    }

    public static function timeToMinutes(string $hhmm): int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', trim($hhmm), $m)) {
            return 0;
        }
        return ((int) $m[1] * 60) + (int) $m[2];
    }

    public static function minutesToTime(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return sprintf('%02d:%02d', $h, $m);
    }

    public static function checkAvailability(
        int $professionalId,
        string $date,
        string $startTime,
        int $durationMinutes,
        ?int $excludeAppointmentId = null,
        bool $strictWorkHours = true
    ): ?string {
        if (!self::isRealDate($date)) {
            return 'Data inválida: informe uma data que exista no calendário.';
        }
        if (!self::isRealTime($startTime)) {
            return 'Horário inválido: informe um horário válido (HH:MM).';
        }
        if ($durationMinutes < 15) {
            return 'Duração inválida para o atendimento.';
        }

        $prof = Professional::find($professionalId);
        if (!$prof || $prof['status'] !== 'active') {
            return 'Profissional não encontrado ou inativo.';
        }

        $startMin = self::timeToMinutes($startTime);
        $endMin = $startMin + $durationMinutes;
        if ($endMin > 24 * 60) {
            return 'O atendimento ultrapassaria o fim do dia.';
        }

        if ($strictWorkHours) {
            $dayOfWeek = (int) (new \DateTimeImmutable($date))->format('N');
            $workDays = json_decode((string) $prof['work_days'], true);
            if (is_array($workDays) && !in_array($dayOfWeek, array_map('intval', $workDays), true)) {
                return "{$prof['name']} não atende neste dia da semana.";
            }

            $workStart = self::timeToMinutes($prof['work_start']);
            $workEnd = self::timeToMinutes($prof['work_end']);
            if ($startMin < $workStart || $endMin > $workEnd) {
                return "Horário fora do expediente de {$prof['name']} ({$prof['work_start']} às {$prof['work_end']}).";
            }

            if (!empty($prof['lunch_start']) && !empty($prof['lunch_end'])) {
                $lunchStart = self::timeToMinutes($prof['lunch_start']);
                $lunchEnd = self::timeToMinutes($prof['lunch_end']);
                if ($startMin < $lunchEnd && $endMin > $lunchStart) {
                    return "Horário coincide com o intervalo de {$prof['name']} ({$prof['lunch_start']} às {$prof['lunch_end']}).";
                }
            }
        }

        $blocks = ScheduleBlock::forDateAndProfessional($date, $professionalId);
        foreach ($blocks as $block) {
            $bStart = self::timeToMinutes($block['start_time']);
            $bEnd = self::timeToMinutes($block['end_time']);
            if ($startMin < $bEnd && $endMin > $bStart) {
                return "Horário bloqueado ({$block['start_time']}–{$block['end_time']}: {$block['reason']}).";
            }
        }

        $existing = Appointment::activeOnDateForProfessional($professionalId, $date, $excludeAppointmentId);
        foreach ($existing as $appt) {
            $aStart = self::timeToMinutes($appt['start_time']);
            $aEnd = self::timeToMinutes($appt['end_time']);
            if ($startMin < $aEnd && $endMin > $aStart) {
                return "Conflito de horário: {$prof['name']} já possui atendimento das {$appt['start_time']} às {$appt['end_time']}.";
            }
        }

        return null;
    }

    public static function availableSlots(int $procedureId, string $date, ?int $professionalId = null): array
    {
        if (!self::isRealDate($date)) {
            return [];
        }

        $procedure = Procedure::find($procedureId);
        if (!$procedure || $procedure['status'] !== 'active') {
            return [];
        }

        // Duração somente do banco. Especialidade sem fallback: sem um
        // profissional explícito, só entram os da especialidade do
        // procedimento — se não houver nenhum ativo, não há horário
        // (nunca cai para "todos os profissionais").
        $duration = (int) $procedure['duration_minutes'];
        $specialtyId = (int) $procedure['specialty_id'];
        if ($professionalId) {
            $prof = Professional::find($professionalId);
            $professionals = ($prof && $prof['status'] === 'active' && (int) $prof['specialty_id'] === $specialtyId) ? [$prof] : [];
        } else {
            $professionals = array_values(array_filter(
                Professional::all(true),
                fn ($p) => (int) $p['specialty_id'] === $specialtyId
            ));
        }

        $slotsMap = [];
        $step = 30;

        foreach ($professionals as $prof) {
            $wStart = self::timeToMinutes($prof['work_start']);
            $wEnd = self::timeToMinutes($prof['work_end']);

            for ($t = $wStart; $t + $duration <= $wEnd; $t += $step) {
                $timeStr = self::minutesToTime($t);
                $conflict = self::checkAvailability((int) $prof['id'], $date, $timeStr, $duration, null, true);
                if ($conflict === null) {
                    if (!isset($slotsMap[$timeStr])) {
                        $slotsMap[$timeStr] = [
                            'time' => $timeStr,
                            'end_time' => self::minutesToTime($t + $duration),
                            'professionals' => [],
                        ];
                    }
                    $slotsMap[$timeStr]['professionals'][] = [
                        'id' => (int) $prof['id'],
                        'name' => $prof['name'],
                    ];
                }
            }
        }

        ksort($slotsMap);
        return array_values($slotsMap);
    }

    /**
     * Cria o agendamento de forma atômica: trava, relê procedimento e
     * profissional do banco, confere disponibilidade e grava.
     *
     * $source é definido pelo código chamador (servidor), nunca pelo
     * formulário; 'duration_minutes', 'status' e 'source' vindos em $data
     * são ignorados de propósito.
     */
    public static function createAppointment(array $data, string $source = 'admin'): array
    {
        $patientId = (int) ($data['patient_id'] ?? 0);
        $profId = (int) ($data['professional_id'] ?? 0);
        $procedureId = (int) ($data['procedure_id'] ?? 0);
        $date = trim((string) ($data['appointment_date'] ?? ''));
        $startTime = trim((string) ($data['start_time'] ?? ''));

        if (!self::isRealDate($date)) {
            return ['ok' => false, 'error' => 'Data inválida: informe uma data que exista no calendário.'];
        }
        if (!self::isRealTime($startTime)) {
            return ['ok' => false, 'error' => 'Horário inválido: informe um horário válido (HH:MM).'];
        }
        $source = in_array($source, ['admin', 'website'], true) ? $source : 'admin';
        // Status definido pelo servidor: agendamento criado pela equipe ou
        // por solicitação aprovada nasce confirmado.
        $status = 'confirmed';

        return self::withProfessionalLock($profId, static function () use (
            $patientId, $profId, $procedureId, $date, $startTime, $source, $status, $data
        ): array {
            $procedure = Procedure::find($procedureId);
            if (!$procedure) {
                return ['ok' => false, 'error' => 'Procedimento não encontrado.'];
            }
            $prof = Professional::find($profId);
            if (!$prof || $prof['status'] !== 'active') {
                return ['ok' => false, 'error' => 'Profissional não encontrado ou inativo.'];
            }
            if ((int) $prof['specialty_id'] !== (int) $procedure['specialty_id']) {
                return ['ok' => false, 'error' => 'Profissional incompatível com a especialidade do procedimento.'];
            }
            if (!Patient::find($patientId)) {
                return ['ok' => false, 'error' => 'Paciente não encontrado.'];
            }

            // Duração somente do banco (procedimento), nunca do cliente.
            $duration = (int) $procedure['duration_minutes'];

            $conflict = self::checkAvailability($profId, $date, $startTime, $duration);
            if ($conflict !== null) {
                return ['ok' => false, 'error' => $conflict];
            }

            $endTime = self::minutesToTime(self::timeToMinutes($startTime) + $duration);

            $id = Appointment::create([
                'patient_id' => $patientId,
                'professional_id' => $profId,
                'procedure_id' => $procedureId,
                'appointment_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'duration_minutes' => $duration,
                'status' => $status,
                'source' => $source,
                'notes' => $data['notes'] ?? '',
            ]);

            return [
                'ok' => true,
                'id' => $id,
                'status' => $status,
                'source' => $source,
                'duration_minutes' => $duration,
                'end_time' => $endTime,
            ];
        });
    }

    /**
     * Reagenda de forma atômica, com a duração atual do procedimento no
     * banco (profissional explícito é respeitado).
     */
    public static function rescheduleAppointment(int $id, string $date, string $startTime, ?int $professionalId = null): array
    {
        $date = trim($date);
        $startTime = trim($startTime);
        if (!self::isRealDate($date)) {
            return ['ok' => false, 'error' => 'Data inválida: informe uma data que exista no calendário.'];
        }
        if (!self::isRealTime($startTime)) {
            return ['ok' => false, 'error' => 'Horário inválido: informe um horário válido (HH:MM).'];
        }

        $appt = Appointment::find($id);
        if (!$appt) {
            return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
        }
        $profId = $professionalId ?? (int) $appt['professional_id'];

        return self::withProfessionalLock($profId, static function () use ($id, $date, $startTime, $profId): array {
            // Relê dentro da trava: o agendamento pode ter mudado entre a
            // leitura inicial e a obtenção da trava.
            if (Database::driver() === 'mysql') {
                $lock = Database::pdo()->prepare('SELECT id FROM appointments WHERE id = ? FOR UPDATE');
                $lock->execute([$id]);
                $lock->fetch();
            }
            $appt = Appointment::find($id);
            if (!$appt) {
                return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
            }

            $procedure = Procedure::find((int) $appt['procedure_id']);
            if (!$procedure) {
                return ['ok' => false, 'error' => 'Procedimento não encontrado.'];
            }
            $prof = Professional::find($profId);
            if (!$prof || $prof['status'] !== 'active') {
                return ['ok' => false, 'error' => 'Profissional não encontrado ou inativo.'];
            }
            if ((int) $prof['specialty_id'] !== (int) $procedure['specialty_id']) {
                return ['ok' => false, 'error' => 'Profissional incompatível com a especialidade do procedimento.'];
            }

            // Duração somente do banco (procedimento), nunca do cliente
            // nem de um valor antigo gravado no agendamento.
            $duration = (int) $procedure['duration_minutes'];

            $conflict = self::checkAvailability($profId, $date, $startTime, $duration, $id);
            if ($conflict !== null) {
                return ['ok' => false, 'error' => $conflict];
            }

            $endTime = self::minutesToTime(self::timeToMinutes($startTime) + $duration);
            if (!Appointment::reschedule($id, $date, $startTime, $endTime, $duration, $profId)) {
                return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
            }

            return ['ok' => true, 'duration_minutes' => $duration, 'end_time' => $endTime];
        });
    }

    /**
     * Executa $work serializado por profissional:
     * - SQLite: BEGIN IMMEDIATE (trava de escrita do banco inteiro);
     * - MySQL: transação + SELECT ... FOR UPDATE na linha do profissional.
     * Se já houver uma transação aberta (ex.: aprovação de solicitação),
     * ela é respeitada: não abre outra, não confirma nem desfaz por fora —
     * no MySQL o FOR UPDATE ainda trava a linha dentro dela.
     * Resultado com ok=false desfaz a transação quando ela é nossa.
     */
    private static function withProfessionalLock(int $professionalId, callable $work): array
    {
        $owned = Database::beginTransaction(true);
        try {
            if (Database::driver() === 'mysql' && $professionalId > 0) {
                $lock = Database::pdo()->prepare('SELECT id FROM professionals WHERE id = ? FOR UPDATE');
                $lock->execute([$professionalId]);
                $lock->fetch();
            }

            $result = $work();

            if (($result['ok'] ?? false) === true) {
                Database::commitTransaction($owned);
            } else {
                Database::rollBackTransaction($owned);
            }
            return $result;
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }
}
