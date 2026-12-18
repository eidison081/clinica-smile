<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Appointment;
use App\Models\Procedure;
use App\Models\Professional;
use App\Models\ScheduleBlock;

final class ScheduleService
{
    public static function timeToMinutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));
        return ($h * 60) + $m;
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
        $prof = Professional::find($professionalId);
        if (!$prof || $prof['status'] !== 'active') {
            return 'Profissional não encontrado ou inativo.';
        }

        $startMin = self::timeToMinutes($startTime);
        $endMin = $startMin + $durationMinutes;

        if ($strictWorkHours) {
            $dayOfWeek = (int) date('N', strtotime($date));
            $workDays = json_decode((string) $prof['work_days'], true);
            if (is_array($workDays) && !in_array($dayOfWeek, $workDays, true)) {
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
        $procedure = Procedure::find($procedureId);
        if (!$procedure || $procedure['status'] !== 'active') {
            return [];
        }

        $duration = (int) $procedure['duration_minutes'];
        $professionals = $professionalId
            ? array_filter([Professional::find($professionalId)], fn ($p) => $p && $p['status'] === 'active')
            : array_values(array_filter(
                Professional::all(true),
                fn ($p) => (int) $p['specialty_id'] === (int) $procedure['specialty_id']
            ));

        if (empty($professionals) && !$professionalId) {
            $professionals = Professional::all(true);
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

    public static function createAppointment(array $data): array
    {
        $procedure = Procedure::find((int) $data['procedure_id']);
        if (!$procedure) {
            return ['ok' => false, 'error' => 'Procedimento não encontrado.'];
        }

        $duration = !empty($data['duration_minutes'])
            ? (int) $data['duration_minutes']
            : (int) $procedure['duration_minutes'];
        $profId = (int) $data['professional_id'];
        $date = $data['appointment_date'];
        $startTime = $data['start_time'];

        $conflict = self::checkAvailability($profId, $date, $startTime, $duration);
        if ($conflict !== null) {
            return ['ok' => false, 'error' => $conflict];
        }

        $endTime = self::minutesToTime(self::timeToMinutes($startTime) + $duration);

        $id = Appointment::create([
            'patient_id' => (int) $data['patient_id'],
            'professional_id' => $profId,
            'procedure_id' => (int) $data['procedure_id'],
            'appointment_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $duration,
            'status' => $data['status'] ?? 'confirmed',
            'source' => $data['source'] ?? 'admin',
            'notes' => $data['notes'] ?? '',
        ]);

        return ['ok' => true, 'id' => $id];
    }

    public static function rescheduleAppointment(int $id, string $date, string $startTime, ?int $professionalId = null): array
    {
        $appt = Appointment::find($id);
        if (!$appt) {
            return ['ok' => false, 'error' => 'Agendamento não encontrado.'];
        }

        $profId = $professionalId ?? (int) $appt['professional_id'];
        $duration = (int) $appt['duration_minutes'];

        $conflict = self::checkAvailability($profId, $date, $startTime, $duration, $id);
        if ($conflict !== null) {
            return ['ok' => false, 'error' => $conflict];
        }

        $endTime = self::minutesToTime(self::timeToMinutes($startTime) + $duration);
        Appointment::reschedule($id, $date, $startTime, $endTime, $duration, $profId);

        return ['ok' => true];
    }
}
