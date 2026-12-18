<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AppointmentRequest;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Professional;

final class AppointmentRequestService
{
    public static function submitPublicRequest(array $data): array
    {
        $procedure = Procedure::find((int) $data['procedure_id']);
        if (!$procedure || $procedure['status'] !== 'active') {
            return ['ok' => false, 'error' => 'O procedimento selecionado não está disponível.'];
        }

        $profId = !empty($data['preferred_professional_id']) ? (int) $data['preferred_professional_id'] : null;
        $slots = ScheduleService::availableSlots((int) $procedure['id'], $data['preferred_date'], $profId);
        $slotMatches = array_filter($slots, fn ($s) => $s['time'] === $data['preferred_time']);

        if (empty($slotMatches)) {
            return [
                'ok' => false,
                'error' => 'O horário escolhido não está mais disponível ou há conflito na agenda. Selecione outro horário livre.',
            ];
        }

        $created = AppointmentRequest::create($data);
        return ['ok' => true, 'request' => $created];
    }

    public static function approveRequest(int $requestId, int $professionalId, ?string $date = null, ?string $time = null): array
    {
        $req = AppointmentRequest::find($requestId);
        if (!$req) {
            return ['ok' => false, 'error' => 'Solicitação não encontrada.'];
        }
        if ($req['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'Esta solicitação já foi processada anteriormente.'];
        }

        $prof = Professional::find($professionalId);
        if (!$prof || $prof['status'] !== 'active') {
            return ['ok' => false, 'error' => 'Profissional selecionado está inativo ou não existe.'];
        }

        $finalDate = $date ?: $req['preferred_date'];
        $finalTime = $time ?: $req['preferred_time'];
        $duration = (int) $req['duration_minutes'];

        $conflict = ScheduleService::checkAvailability($professionalId, $finalDate, $finalTime, $duration);
        if ($conflict !== null) {
            return ['ok' => false, 'error' => 'Não foi possível aprovar: ' . $conflict];
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $patient = Patient::findByEmailOrPhone($req['patient_email'], $req['patient_phone']);
            if ($patient) {
                $patientId = (int) $patient['id'];
            } else {
                $patientId = Patient::create([
                    'name' => $req['patient_name'],
                    'birth_date' => '1990-01-01',
                    'phone' => $req['patient_phone'],
                    'email' => $req['patient_email'],
                    'notes' => 'Paciente criado automaticamente via solicitação online ' . $req['request_code'] . '.',
                    'status' => 'active',
                ]);
            }

            $res = ScheduleService::createAppointment([
                'patient_id' => $patientId,
                'professional_id' => $professionalId,
                'procedure_id' => (int) $req['procedure_id'],
                'appointment_date' => $finalDate,
                'start_time' => $finalTime,
                'duration_minutes' => $duration,
                'status' => 'confirmed',
                'source' => 'website',
                'notes' => trim('Solicitação ' . $req['request_code'] . ($req['notes'] ? ' — ' . $req['notes'] : '')),
            ]);

            if (!$res['ok']) {
                $pdo->rollBack();
                return $res;
            }

            AppointmentRequest::markApproved($requestId, (int) $res['id']);
            $pdo->commit();

            return ['ok' => true, 'appointment_id' => $res['id'], 'patient_id' => $patientId];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
