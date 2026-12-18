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
 * Agenda: disponibilidade, criação, reagendamento, transições de status
 * e bloqueios.
 *
 * Regras do servidor (nada disso vem do cliente):
 * - especialidade: na busca automática de horários, só profissionais da
 *   especialidade do procedimento, sem fallback para "qualquer um"
 *   (profissional escolhido explicitamente é respeitado);
 * - duração: sempre a do procedimento gravada no banco;
 * - status/origem do agendamento: definidos aqui, nunca pelo formulário;
 * - datas e horários precisam existir de verdade (31/02 não passa);
 * - transições de status seguem STATUS_TRANSITIONS: pendente só confirma,
 *   cancela ou reagenda; confirmado conclui, registra ausência, cancela ou
 *   reagenda; concluído/cancelado/ausência são terminais e só voltam por
 *   reativação explícita (transitionAppointmentStatus com $reactivate=true
 *   ou reactivateAppointment()), que revalida expediente, dia da semana,
 *   almoço, bloqueios e sobreposição antes de gravar;
 * - reagendamento só para pendente/confirmado (terminal é recusado);
 * - bloqueio (individual ou global) não sobrepõe consulta ativa nem outro
 *   bloqueio aplicável, e exige profissional ativo quando individual;
 * - criar/reagendar/transicionar/bloquear confere e grava na mesma
 *   transação (BEGIN IMMEDIATE no SQLite; SELECT ... FOR UPDATE na linha
 *   do profissional — e na do agendamento/bloqueio — no MySQL),
 *   respeitando uma transação já aberta por quem chamou.
 */
final class ScheduleService
{
    /** Transições diretas permitidas (reagendar não muda o status). */
    public const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['completed', 'no_show', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    /** Status terminais: sem transição direta nem reagendamento. */
    public const TERMINAL_STATUSES = ['completed', 'cancelled', 'no_show'];

    /** Destinos aceitos numa reativação explícita. */
    public const REACTIVATION_TARGETS = ['pending', 'confirmed'];

    private const STATUS_LABELS = [
        'pending' => 'pendente',
        'confirmed' => 'confirmado',
        'completed' => 'concluído',
        'cancelled' => 'cancelado',
        'no_show' => 'ausência registrada',
    ];

    /** Fuso da clínica (config/app.php), nunca o fuso do servidor. */
    public static function timezone(): \DateTimeZone
    {
        $name = function_exists('app_config')
            ? (string) app_config('timezone', 'America/Sao_Paulo')
            : 'America/Sao_Paulo';
        try {
            return new \DateTimeZone($name);
        } catch (\Throwable) {
            return new \DateTimeZone('America/Sao_Paulo');
        }
    }

    /** Agora no fuso da clínica. */
    public static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', self::timezone());
    }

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

    public static function availableSlots(
        int $procedureId,
        string $date,
        ?int $professionalId = null,
        ?int $excludeAppointmentId = null
    ): array {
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
                $conflict = self::checkAvailability((int) $prof['id'], $date, $timeStr, $duration, $excludeAppointmentId, true);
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

    /** IDs dos profissionais ativos compatíveis com a especialidade do procedimento. */
    public static function compatibleActiveProfessionalIds(int $procedureId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.id FROM professionals p
             INNER JOIN procedures pr ON pr.id = ? AND pr.specialty_id = p.specialty_id
             WHERE p.status = \'active\'
             ORDER BY p.id ASC'
        );
        $stmt->execute([$procedureId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }

    /**
     * Primeira vaga real (futura) para o procedimento, de hoje até
     * $daysAhead dias à frente, no fuso da clínica: profissional ativo
     * compatível, dia/expediente/almoço/bloqueios/consultas respeitados
     * (via availableSlots) e início estritamente depois de agora.
     * Vence o horário mais cedo; no mesmo horário, o profissional
     * preferido (se compatível e livre) tem prioridade.
     *
     * É uma leitura: quem for gravar na vaga deve segurar a trava dos
     * profissionais candidatos na mesma transação (lockProfessionals),
     * como faz ClientAreaService::restoreDemo().
     *
     * @return array{date:string,time:string,start_time:string,end_time:string,
     *               professional_id:int,professional_name:string,duration_minutes:int}|null
     */
    public static function findAvailableSlot(
        int $procedureId,
        ?int $preferredProfessionalId = null,
        ?int $excludeAppointmentId = null,
        int $daysAhead = 30,
        ?\DateTimeImmutable $now = null
    ): ?array {
        $procedure = Procedure::find($procedureId);
        if (!$procedure || $procedure['status'] !== 'active') {
            return null;
        }
        $tz = self::timezone();
        $now = ($now ?? self::now())->setTimezone($tz);
        $today = $now->setTime(0, 0);

        for ($offset = 0; $offset <= max(0, $daysAhead); $offset++) {
            $date = $today->modify("+{$offset} days")->format('Y-m-d');
            foreach (self::availableSlots($procedureId, $date, null, $excludeAppointmentId) as $slot) {
                $slotStart = new \DateTimeImmutable($date . ' ' . $slot['time'], $tz);
                if ($slotStart <= $now) {
                    continue;
                }
                $chosen = $slot['professionals'][0];
                foreach ($slot['professionals'] as $candidate) {
                    if ($preferredProfessionalId !== null && (int) $candidate['id'] === $preferredProfessionalId) {
                        $chosen = $candidate;
                        break;
                    }
                }
                return [
                    'date' => $date,
                    'time' => $slot['time'],
                    'start_time' => $slot['time'],
                    'end_time' => $slot['end_time'],
                    'professional_id' => (int) $chosen['id'],
                    'professional_name' => (string) $chosen['name'],
                    'duration_minutes' => (int) $procedure['duration_minutes'],
                ];
            }
        }
        return null;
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
     * banco e profissional compatível com a especialidade. Só pendente ou
     * confirmado reagenda: concluído, cancelado ou ausência são recusados
     * (terminal não volta direto — ver reativação explícita).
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

        // Trava origem e destino (ordem crescente de id, sem deadlock).
        return self::withProfessionalLocks([(int) $appt['professional_id'], $profId], static function () use ($id, $date, $startTime, $profId): array {
            // Relê dentro da trava: o agendamento pode ter mudado entre a
            // leitura inicial e a obtenção da trava.
            self::lockAppointmentRow($id);
            $appt = Appointment::find($id);
            if (!$appt) {
                return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
            }
            if (!in_array($appt['status'], ['pending', 'confirmed'], true)) {
                $label = self::STATUS_LABELS[$appt['status']] ?? $appt['status'];
                return ['ok' => false, 'error' => "Agendamento {$label} não pode ser reagendado. Para voltar à agenda, use a reativação explícita."];
            }
            if ((int) $appt['professional_id'] !== $profId) {
                // Profissional de origem mudou desde a leitura inicial.
                self::lockProfessionals([(int) $appt['professional_id']]);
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
                return ['ok' => false, 'error' => 'Agendamento não encontrado ou não está mais ativo.'];
            }

            return [
                'ok' => true,
                'status' => $appt['status'],
                'professional_id' => $profId,
                'appointment_date' => $date,
                'start_time' => $startTime,
                'duration_minutes' => $duration,
                'end_time' => $endTime,
            ];
        });
    }

    /**
     * Transição de status do agendamento, atômica e com trava de linha +
     * profissional. Sem $reactivate, só as transições de
     * STATUS_TRANSITIONS (mesmo status também é recusado). Com
     * $reactivate=true, só a partir de status terminal para
     * pendente/confirmado, revalidando dia da semana, expediente, almoço,
     * bloqueios e sobreposição com a duração atual do procedimento no
     * banco (fim/duração são regravados).
     *
     * @return array{ok:bool,error?:string,status?:string,previous_status?:string,
     *               reactivated?:bool,duration_minutes?:int,end_time?:string}
     */
    public static function transitionAppointmentStatus(int $id, string $targetStatus, bool $reactivate = false): array
    {
        $targetStatus = trim($targetStatus);
        if (!isset(self::STATUS_TRANSITIONS[$targetStatus])) {
            return ['ok' => false, 'error' => 'Status inválido para o agendamento.'];
        }

        $appt = Appointment::find($id);
        if (!$appt) {
            return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
        }

        return self::withProfessionalLock((int) $appt['professional_id'], static function () use ($id, $targetStatus, $reactivate): array {
            self::lockAppointmentRow($id);
            $appt = Appointment::find($id);
            if (!$appt) {
                return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
            }
            // O profissional pode ter mudado desde a leitura inicial.
            self::lockProfessionals([(int) $appt['professional_id']]);

            $current = (string) $appt['status'];
            $currentLabel = self::STATUS_LABELS[$current] ?? $current;
            $targetLabel = self::STATUS_LABELS[$targetStatus];

            if ($reactivate) {
                if (!in_array($current, self::TERMINAL_STATUSES, true)) {
                    return ['ok' => false, 'error' => 'Reativação só se aplica a agendamento concluído, cancelado ou com ausência registrada.'];
                }
                if (!in_array($targetStatus, self::REACTIVATION_TARGETS, true)) {
                    return ['ok' => false, 'error' => 'A reativação deve voltar o agendamento para pendente ou confirmado.'];
                }

                $procedure = Procedure::find((int) $appt['procedure_id']);
                if (!$procedure) {
                    return ['ok' => false, 'error' => 'Procedimento não encontrado.'];
                }
                $profId = (int) $appt['professional_id'];
                $prof = Professional::find($profId);
                if (!$prof || $prof['status'] !== 'active') {
                    return ['ok' => false, 'error' => 'Não foi possível reativar: profissional não encontrado ou inativo.'];
                }
                if ((int) $prof['specialty_id'] !== (int) $procedure['specialty_id']) {
                    return ['ok' => false, 'error' => 'Não foi possível reativar: profissional incompatível com a especialidade do procedimento.'];
                }

                // Duração atual do procedimento no banco; revalida dia,
                // expediente, almoço, bloqueios e sobreposição (sem contar
                // o próprio agendamento).
                $duration = (int) $procedure['duration_minutes'];
                $date = (string) $appt['appointment_date'];
                $startTime = substr((string) $appt['start_time'], 0, 5);
                $conflict = self::checkAvailability($profId, $date, $startTime, $duration, $id);
                if ($conflict !== null) {
                    return ['ok' => false, 'error' => 'Não foi possível reativar: ' . $conflict];
                }

                $endTime = self::minutesToTime(self::timeToMinutes($startTime) + $duration);
                if (!Appointment::reactivate($id, $current, $targetStatus, $endTime, $duration)) {
                    return ['ok' => false, 'error' => 'O agendamento mudou durante a operação. Atualize a agenda e tente novamente.'];
                }

                return [
                    'ok' => true,
                    'status' => $targetStatus,
                    'previous_status' => $current,
                    'reactivated' => true,
                    'duration_minutes' => $duration,
                    'end_time' => $endTime,
                ];
            }

            if ($targetStatus === $current) {
                return ['ok' => false, 'error' => "O agendamento já está como {$currentLabel}."];
            }
            if (!in_array($targetStatus, self::STATUS_TRANSITIONS[$current] ?? [], true)) {
                if (in_array($current, self::TERMINAL_STATUSES, true)) {
                    return ['ok' => false, 'error' => "Agendamento {$currentLabel} não pode voltar direto para {$targetLabel}. Use a reativação explícita, que revalida a agenda."];
                }
                return ['ok' => false, 'error' => "Transição de {$currentLabel} para {$targetLabel} não é permitida."];
            }

            if (!Appointment::updateStatusIfCurrent($id, $current, $targetStatus)) {
                return ['ok' => false, 'error' => 'O agendamento mudou durante a operação. Atualize a agenda e tente novamente.'];
            }

            return [
                'ok' => true,
                'status' => $targetStatus,
                'previous_status' => $current,
                'reactivated' => false,
            ];
        });
    }

    /** Reativação explícita (atalho para transitionAppointmentStatus com $reactivate=true). */
    public static function reactivateAppointment(int $id, string $targetStatus = 'confirmed'): array
    {
        return self::transitionAppointmentStatus($id, $targetStatus, true);
    }

    /**
     * Cria bloqueio de horário de forma atômica. Individual exige
     * profissional ativo; global (professional_id vazio) vale para toda a
     * clínica. Recusa sobreposição com consulta que ocupa a agenda
     * (pendente/confirmada/concluída) e com bloqueio aplicável: o global
     * conflita com qualquer bloqueio, o individual com global e com
     * bloqueio do mesmo profissional.
     *
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function createBlock(array $data): array
    {
        $date = trim((string) ($data['block_date'] ?? ''));
        $startTime = trim((string) ($data['start_time'] ?? ''));
        $endTime = trim((string) ($data['end_time'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));

        $rawProfessional = $data['professional_id'] ?? null;
        $professionalId = null;
        if ($rawProfessional !== null && trim((string) $rawProfessional) !== '') {
            if (!preg_match('/^\d+$/', trim((string) $rawProfessional)) || (int) $rawProfessional <= 0) {
                return ['ok' => false, 'error' => 'Profissional inválido para o bloqueio.'];
            }
            $professionalId = (int) $rawProfessional;
        }

        if (!self::isRealDate($date)) {
            return ['ok' => false, 'error' => 'Data inválida: informe uma data que exista no calendário.'];
        }
        if (!self::isRealTime($startTime) || !self::isRealTime($endTime)) {
            return ['ok' => false, 'error' => 'Horário inválido: informe horários válidos (HH:MM).'];
        }
        if (self::timeToMinutes($endTime) <= self::timeToMinutes($startTime)) {
            return ['ok' => false, 'error' => 'A hora final do bloqueio deve ser posterior à hora inicial.'];
        }
        if ($reason === '') {
            return ['ok' => false, 'error' => 'Motivo do bloqueio é obrigatório.'];
        }

        $lockIds = $professionalId !== null ? [$professionalId] : self::allProfessionalIds();

        return self::withProfessionalLocks($lockIds, static function () use ($professionalId, $date, $startTime, $endTime, $reason): array {
            if ($professionalId === null) {
                // Global: trava também quem entrou depois da leitura inicial.
                self::lockProfessionals(self::allProfessionalIds());
            } else {
                $prof = Professional::find($professionalId);
                if (!$prof || $prof['status'] !== 'active') {
                    return ['ok' => false, 'error' => 'Profissional não encontrado ou inativo.'];
                }
            }

            $startMin = self::timeToMinutes($startTime);
            $endMin = self::timeToMinutes($endTime);
            $overlaps = static fn (array $row): bool => $startMin < self::timeToMinutes((string) $row['end_time'])
                && $endMin > self::timeToMinutes((string) $row['start_time']);

            $appointments = $professionalId !== null
                ? Appointment::activeOnDateForProfessional($professionalId, $date)
                : Appointment::activeOnDate($date);
            foreach ($appointments as $appt) {
                if ($overlaps($appt)) {
                    $who = $professionalId === null && !empty($appt['professional_name'])
                        ? " de {$appt['professional_name']}"
                        : '';
                    return ['ok' => false, 'error' => "O bloqueio conflita com atendimento{$who} das " . substr((string) $appt['start_time'], 0, 5) . ' às ' . substr((string) $appt['end_time'], 0, 5) . '. Cancele ou reagende a consulta antes de bloquear.'];
                }
            }

            foreach (ScheduleBlock::forDate($date) as $block) {
                $blockProfessional = $block['professional_id'] === null ? null : (int) $block['professional_id'];
                $applies = $professionalId === null
                    || $blockProfessional === null
                    || $blockProfessional === $professionalId;
                if ($applies && $overlaps($block)) {
                    $scope = $blockProfessional === null ? 'toda a clínica' : ($block['professional_name'] ?? 'profissional');
                    return ['ok' => false, 'error' => 'Já existe bloqueio nesse horário (' . substr((string) $block['start_time'], 0, 5) . '–' . substr((string) $block['end_time'], 0, 5) . ", {$scope}: {$block['reason']})."];
                }
            }

            $id = ScheduleBlock::create([
                'professional_id' => $professionalId,
                'block_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'reason' => $reason,
            ]);

            return ['ok' => true, 'id' => $id];
        });
    }

    /**
     * Remove bloqueio verificando a existência dentro da trava: id
     * inexistente (ou removido em corrida) é erro, nunca sucesso.
     *
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function deleteBlock(int $id): array
    {
        $block = ScheduleBlock::find($id);
        if (!$block) {
            return ['ok' => false, 'error' => 'Bloqueio não encontrado.'];
        }
        $lockIds = $block['professional_id'] !== null
            ? [(int) $block['professional_id']]
            : self::allProfessionalIds();

        return self::withProfessionalLocks($lockIds, static function () use ($id): array {
            self::lockBlockRow($id);
            $block = ScheduleBlock::find($id);
            if (!$block) {
                return ['ok' => false, 'error' => 'Bloqueio não encontrado.'];
            }
            if ($block['professional_id'] === null) {
                self::lockProfessionals(self::allProfessionalIds());
            }
            if (!ScheduleBlock::delete($id)) {
                return ['ok' => false, 'error' => 'Bloqueio não encontrado.'];
            }
            return ['ok' => true, 'id' => $id];
        });
    }

    /** @return int[] */
    private static function allProfessionalIds(): array
    {
        $rows = Database::pdo()->query('SELECT id FROM professionals ORDER BY id ASC')->fetchAll();
        return array_map('intval', array_column($rows, 'id'));
    }

    /**
     * Trava as linhas dos profissionais (MySQL: SELECT ... FOR UPDATE em
     * ordem crescente de id). Deve ser chamada dentro de uma transação;
     * no SQLite a serialização vem do BEGIN IMMEDIATE de quem abriu a
     * transação, então aqui é no-op.
     *
     * @param int[] $professionalIds
     */
    public static function lockProfessionals(array $professionalIds): void
    {
        if (Database::driver() !== 'mysql') {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $professionalIds), fn ($id) => $id > 0)));
        sort($ids);
        $lock = Database::pdo()->prepare('SELECT id FROM professionals WHERE id = ? FOR UPDATE');
        foreach ($ids as $id) {
            $lock->execute([$id]);
            $lock->fetch();
        }
    }

    private static function lockAppointmentRow(int $id): void
    {
        if (Database::driver() === 'mysql') {
            $lock = Database::pdo()->prepare('SELECT id FROM appointments WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $lock->fetch();
        }
    }

    private static function lockBlockRow(int $id): void
    {
        if (Database::driver() === 'mysql') {
            $lock = Database::pdo()->prepare('SELECT id FROM schedule_blocks WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $lock->fetch();
        }
    }

    private static function withProfessionalLock(int $professionalId, callable $work): array
    {
        return self::withProfessionalLocks([$professionalId], $work);
    }

    /**
     * Executa $work serializado por profissional(is):
     * - SQLite: BEGIN IMMEDIATE (trava de escrita do banco inteiro);
     * - MySQL: transação + SELECT ... FOR UPDATE nas linhas dos
     *   profissionais (ordem crescente de id).
     * Se já houver uma transação aberta (ex.: aprovação de solicitação),
     * ela é respeitada: não abre outra, não confirma nem desfaz por fora —
     * no MySQL o FOR UPDATE ainda trava as linhas dentro dela.
     * Resultado com ok=false desfaz a transação quando ela é nossa.
     *
     * @param int[] $professionalIds
     */
    private static function withProfessionalLocks(array $professionalIds, callable $work): array
    {
        $owned = Database::beginTransaction(true);
        try {
            self::lockProfessionals($professionalIds);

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
