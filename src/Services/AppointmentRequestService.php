<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\AmbiguousPatientException;
use App\Models\AppointmentRequest;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Professional;

final class AppointmentRequestService
{
    public static function submitPublicRequest(array $data): array
    {
        $procedure = Procedure::find((int) ($data['procedure_id'] ?? 0));
        if (!$procedure || $procedure['status'] !== 'active') {
            return ['ok' => false, 'error' => 'O procedimento selecionado não está disponível.'];
        }

        $preferredDate = trim((string) ($data['preferred_date'] ?? ''));
        $preferredTime = trim((string) ($data['preferred_time'] ?? ''));
        if (!ScheduleService::isRealDate($preferredDate) || !ScheduleService::isRealTime($preferredTime)) {
            return ['ok' => false, 'error' => 'Escolha uma data e um horário válidos.'];
        }

        $profId = !empty($data['preferred_professional_id']) ? (int) $data['preferred_professional_id'] : null;
        if ($profId !== null) {
            $prof = Professional::find($profId);
            if (!$prof || $prof['status'] !== 'active') {
                return [
                    'ok' => false,
                    'error' => 'O profissional selecionado não está disponível. Escolha outro ou deixe a clínica indicar.',
                ];
            }
        }

        $slots = ScheduleService::availableSlots((int) $procedure['id'], $preferredDate, $profId);
        $slotMatches = array_filter($slots, fn ($s) => $s['time'] === $preferredTime);

        if (empty($slotMatches)) {
            return [
                'ok' => false,
                'error' => 'O horário escolhido não está mais disponível ou há conflito na agenda. Selecione outro horário livre.',
            ];
        }

        $data['preferred_date'] = $preferredDate;
        $data['preferred_time'] = $preferredTime;
        $created = AppointmentRequest::create($data);
        return ['ok' => true, 'request' => $created];
    }

    /**
     * Aprova uma solicitação pendente de forma atômica: trava a solicitação
     * (BEGIN IMMEDIATE no SQLite / FOR UPDATE no MySQL), resolve o paciente
     * sem ambiguidade, cria o agendamento (duração/status do servidor)
     * e só então marca como aprovada — a marcação
     * é condicional a status='pending'. Qualquer erro desfaz tudo.
     */
    public static function approveRequest(int $requestId, int $professionalId, ?string $date = null, ?string $time = null): array
    {
        $owned = Database::beginTransaction(true);
        try {
            self::lockRequestRow($requestId);

            $req = AppointmentRequest::find($requestId);
            if (!$req) {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Solicitação não encontrada.'];
            }
            if ($req['status'] !== 'pending') {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Esta solicitação já foi processada anteriormente.'];
            }

            $prof = Professional::find($professionalId);
            if (!$prof || $prof['status'] !== 'active') {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Profissional selecionado está inativo ou não existe.'];
            }

            $finalDate = trim((string) ($date ?: $req['preferred_date']));
            $finalTime = trim((string) ($time ?: $req['preferred_time']));
            if (!ScheduleService::isRealDate($finalDate) || !ScheduleService::isRealTime($finalTime)) {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Data ou horário inválidos para aprovar a solicitação.'];
            }

            try {
                $patient = Patient::findByEmailOrPhone($req['patient_email'], $req['patient_phone']);
            } catch (AmbiguousPatientException $e) {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Não foi possível aprovar: ' . $e->getMessage()];
            }

            if ($patient) {
                $patientId = (int) $patient['id'];
            } else {
                $patientId = Patient::create([
                    'name' => $req['patient_name'],
                    // Nascimento desconhecido: NULL, nunca data fictícia.
                    'birth_date' => null,
                    'phone' => $req['patient_phone'],
                    'email' => $req['patient_email'],
                    'notes' => 'Paciente criado automaticamente via solicitação online ' . $req['request_code'] . '.',
                    'status' => 'active',
                ]);
            }

            // Respeita a transação já aberta; duração e status são do servidor.
            $res = ScheduleService::createAppointment([
                'patient_id' => $patientId,
                'professional_id' => $professionalId,
                'procedure_id' => (int) $req['procedure_id'],
                'appointment_date' => $finalDate,
                'start_time' => $finalTime,
                'notes' => trim('Solicitação ' . $req['request_code'] . ($req['notes'] ? ' — ' . $req['notes'] : '')),
            ], 'website');

            if (!$res['ok']) {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Não foi possível aprovar: ' . $res['error']];
            }

            if (!AppointmentRequest::markApproved($requestId, (int) $res['id'])) {
                Database::rollBackTransaction($owned);
                return ['ok' => false, 'error' => 'Esta solicitação já foi processada anteriormente.'];
            }

            Database::commitTransaction($owned);
            return ['ok' => true, 'appointment_id' => $res['id'], 'patient_id' => $patientId];
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }

    /** Recusa somente se ainda estiver pendente; erro se já processada. */
    public static function rejectRequest(int $requestId): array
    {
        $owned = Database::beginTransaction(true);
        try {
            self::lockRequestRow($requestId);

            if (!AppointmentRequest::markRejected($requestId)) {
                $exists = AppointmentRequest::find($requestId) !== null;
                Database::rollBackTransaction($owned);
                return [
                    'ok' => false,
                    'error' => $exists
                        ? 'Esta solicitação já foi processada anteriormente.'
                        : 'Solicitação não encontrada.',
                ];
            }

            Database::commitTransaction($owned);
            return ['ok' => true];
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }

    /** No MySQL, trava a linha da solicitação dentro da transação atual. */
    private static function lockRequestRow(int $requestId): void
    {
        if (Database::driver() === 'mysql') {
            $lock = Database::pdo()->prepare('SELECT id FROM appointment_requests WHERE id = ? FOR UPDATE');
            $lock->execute([$requestId]);
            $lock->fetch();
        }
    }
}
