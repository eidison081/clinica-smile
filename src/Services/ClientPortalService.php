<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Área do cliente "Minha Consulta".
 *
 * O acesso é feito com o código de acompanhamento gerado na solicitação
 * pública (appointment_requests.request_code) + telefone ou e-mail
 * informados no agendamento. O cliente enxerga somente a própria
 * solicitação/agendamento e o contrato financeiro vinculado a ele.
 * Valores aparecem apenas dentro desta área autenticada e no admin —
 * nunca no site público.
 */
final class ClientPortalService
{
    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', trim($code)) ?? '');
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        // Remove o DDI 55 quando presente (ex.: +55 11 99999-0000).
        if (strlen($digits) > 11 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        return $digits;
    }

    /**
     * Confere código + telefone/e-mail. Retorna o id da solicitação ou null.
     * Erro sempre genérico no controlador: não revela se o código existe.
     */
    public static function authenticate(string $code, string $phoneOrEmail): ?int
    {
        $normalizedCode = self::normalizeCode($code);
        $contact = trim($phoneOrEmail);
        if ($normalizedCode === '' || $contact === '') {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, request_code, patient_phone, patient_email
             FROM appointment_requests WHERE UPPER(request_code) = ? LIMIT 1'
        );
        $stmt->execute([$normalizedCode]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if (!hash_equals(strtoupper((string) $row['request_code']), $normalizedCode)) {
            return null;
        }

        $isEmail = str_contains($contact, '@');
        if ($isEmail) {
            $ok = hash_equals(
                strtolower(trim((string) $row['patient_email'])),
                strtolower($contact)
            );
        } else {
            $given = self::normalizePhone($contact);
            $stored = self::normalizePhone((string) $row['patient_phone']);
            $ok = $given !== '' && hash_equals($stored, $given);
        }

        return $ok ? (int) $row['id'] : null;
    }

    /** Solicitação fictícia da demonstração em 1 clique (só com acesso aberto). */
    public static function demoRequestId(): ?int
    {
        $stmt = Database::pdo()->prepare(
            "SELECT id FROM appointment_requests WHERE UPPER(request_code) = 'SMILE-DEMO2026' LIMIT 1"
        );
        $stmt->execute();
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Detalhes completos da consulta do cliente (somente a dele).
     */
    public static function details(int $requestId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT r.id AS request_id, r.request_code, r.status AS request_status,
                    r.patient_name, r.patient_phone, r.patient_email,
                    r.preferred_date, r.preferred_time, r.notes AS request_notes,
                    r.appointment_id, r.procedure_id, r.preferred_professional_id,
                    pr.name AS procedure_name, pr.duration_minutes,
                    pref.name AS preferred_professional_name,
                    a.patient_id, a.professional_id AS appointment_professional_id,
                    a.appointment_date, a.start_time, a.end_time,
                    a.status AS appointment_status,
                    aprof.name AS appointment_professional_name,
                    aprof.title AS appointment_professional_title,
                    pref.title AS preferred_professional_title
             FROM appointment_requests r
             INNER JOIN procedures pr ON pr.id = r.procedure_id
             LEFT JOIN professionals pref ON pref.id = r.preferred_professional_id
             LEFT JOIN appointments a ON a.id = r.appointment_id
             LEFT JOIN professionals aprof ON aprof.id = a.professional_id
             WHERE r.id = ? LIMIT 1'
        );
        $stmt->execute([$requestId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $hasAppointment = !empty($row['appointment_id']);
        $status = self::statusLabel(
            (string) $row['request_status'],
            $hasAppointment ? (string) ($row['appointment_status'] ?? '') : null
        );

        $contract = null;
        $payments = [];
        $installments = [];
        if ($hasAppointment && !empty($row['patient_id'])) {
            $contract = self::findContract(
                (int) $row['appointment_id'],
                (int) $row['patient_id'],
                (int) $row['procedure_id']
            );
            if ($contract) {
                $payStmt = Database::pdo()->prepare(
                    'SELECT id, amount, payment_date, payment_method, notes
                     FROM payments WHERE contract_id = ?
                     ORDER BY payment_date ASC, id ASC'
                );
                $payStmt->execute([(int) $contract['id']]);
                $payments = $payStmt->fetchAll();
                $instStmt = Database::pdo()->prepare(
                    'SELECT id, installment_number, due_date, amount_due, amount_paid, status
                     FROM installments WHERE contract_id = ?
                     ORDER BY installment_number ASC'
                );
                $instStmt->execute([(int) $contract['id']]);
                $installments = $instStmt->fetchAll();
            }
        }

        // Saldo em centavos, igual ao financeiro do admin: sem deriva
        // de float nem tolerância escondendo centavo pendente.
        $totalCents = $contract ? (int) round(((float) $contract['contracted_amount']) * 100) : null;
        $paidCents = $contract ? (int) round(((float) $contract['total_received']) * 100) : null;
        $balanceCents = ($totalCents !== null && $paidCents !== null)
            ? max(0, $totalCents - $paidCents)
            : null;
        $total = $totalCents !== null ? round($totalCents / 100, 2) : null;
        $paid = $paidCents !== null ? round($paidCents / 100, 2) : null;
        $balance = $balanceCents !== null ? round($balanceCents / 100, 2) : null;
        $financialStatus = null;
        if ($contract) {
            $financialStatus = $balanceCents === 0
                ? 'Quitado'
                : ($paidCents > 0 ? 'Sinal pago' : 'Pendente');
        }

        [$confirmationTitle, $confirmationText] = self::confirmation($status);
        $timeline = self::timeline($status, $paid);

        $base = [
            'confirmation_title' => $confirmationTitle,
            'confirmation_text' => $confirmationText,
            'timeline' => $timeline,
            'request_id' => (int) $row['request_id'],
            'code' => (string) $row['request_code'],
            'patient_name' => (string) $row['patient_name'],
            'procedure_name' => (string) $row['procedure_name'],
            'duration_minutes' => (int) $row['duration_minutes'],
            'date' => $hasAppointment ? (string) $row['appointment_date'] : (string) $row['preferred_date'],
            'time' => $hasAppointment ? substr((string) $row['start_time'], 0, 5) : substr((string) $row['preferred_time'], 0, 5),
            'end_time' => $hasAppointment && $row['end_time'] ? substr((string) $row['end_time'], 0, 5) : null,
            'professional_name' => $hasAppointment
                ? (string) ($row['appointment_professional_name'] ?? 'A definir pela equipe')
                : (string) ($row['preferred_professional_name'] ?? 'A definir pela equipe'),
            'professional_title' => $hasAppointment
                ? (string) ($row['appointment_professional_title'] ?? '')
                : (string) ($row['preferred_professional_title'] ?? ''),
            'status' => $status,
            'has_appointment' => $hasAppointment,
            'contract' => $contract,
            'total' => $total,
            'paid' => $paid,
            'balance' => $balance,
            'financial_status' => $financialStatus,
            'payments' => $payments,
            'installments' => $installments,
            'procedure_id' => (int) $row['procedure_id'],
            'professional_id' => $hasAppointment
                ? ($row['appointment_professional_id'] ? (int) $row['appointment_professional_id'] : null)
                : ($row['preferred_professional_id'] ? (int) $row['preferred_professional_id'] : null),
            'patient_id' => !empty($row['patient_id']) ? (int) $row['patient_id'] : null,
            'appointment_id' => $hasAppointment ? (int) $row['appointment_id'] : null,
        ];

        // Área do cliente +45%: plano, documentos, histórico, checklist etc.
        return array_merge($base, ClientAreaService::extras($base));
    }

    /** Título e texto do selo de confirmação conforme o status real. */
    private static function confirmation(string $status): array
    {
        return match ($status) {
            'Confirmado' => ['Consulta confirmada', 'Seu horário está reservado. Confira abaixo o que está marcado e chegue alguns minutos antes.'],
            'Realizado' => ['Consulta realizada', 'Obrigado pela confiança. Abaixo fica o registro do seu atendimento e dos valores.'],
            'Cancelado' => ['Solicitação cancelada', 'Esta solicitação não está mais ativa. Fale com a clínica pelo WhatsApp para remarcar.'],
            'Faltou' => ['Presença não registrada', 'Não registramos sua presença neste horário. Fale com a clínica pelo WhatsApp para remarcar.'],
            default => ['Solicitação recebida', 'Recebemos seu pedido e ele está aguardando a confirmação da equipe. Acompanhe por aqui ou fale com a clínica pelo WhatsApp.'],
        };
    }

    /** Linha do tempo: Solicitado → Confirmado → Sinal registrado → Consulta. */
    private static function timeline(string $status, ?float $paid): array
    {
        $cancelled = in_array($status, ['Cancelado', 'Faltou'], true);
        $confirmed = in_array($status, ['Confirmado', 'Realizado'], true);
        $deposit = $paid !== null && $paid > 0;
        $done = $status === 'Realizado';
        $steps = [
            ['label' => 'Solicitado', 'done' => true],
            ['label' => 'Confirmado', 'done' => $confirmed],
            ['label' => 'Sinal registrado', 'done' => $deposit],
            ['label' => 'Consulta', 'done' => $done],
        ];
        $currentAssigned = false;
        foreach ($steps as &$step) {
            $step['current'] = false;
            if (!$cancelled && !$currentAssigned && !$step['done']) {
                $step['current'] = true;
                $currentAssigned = true;
            }
        }
        unset($step);
        if (!$cancelled && !$currentAssigned) {
            $steps[array_key_last($steps)]['current'] = true;
        }
        return $steps;
    }

    private static function findContract(int $appointmentId, int $patientId, int $procedureId): ?array
    {
        // 1) Contrato vinculado diretamente ao agendamento.
        $stmt = Database::pdo()->prepare(
            'SELECT c.*, COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.contract_id = c.id), 0) AS total_received
             FROM revenue_contracts c
             WHERE c.appointment_id = ? AND c.status != \'cancelled\'
             ORDER BY c.id DESC LIMIT 1'
        );
        $stmt->execute([$appointmentId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }

        // 2) Contrato do mesmo paciente e procedimento (admin pode lançar
        //    sem vincular ao agendamento).
        $stmt = Database::pdo()->prepare(
            'SELECT c.*, COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.contract_id = c.id), 0) AS total_received
             FROM revenue_contracts c
             WHERE c.patient_id = ? AND c.procedure_id = ? AND c.status != \'cancelled\'
             ORDER BY c.id DESC LIMIT 1'
        );
        $stmt->execute([$patientId, $procedureId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private static function statusLabel(string $requestStatus, ?string $appointmentStatus): string
    {
        if ($appointmentStatus !== null && $appointmentStatus !== '') {
            return match ($appointmentStatus) {
                'pending' => 'Solicitado',
                'confirmed' => 'Confirmado',
                'completed' => 'Realizado',
                'cancelled' => 'Cancelado',
                'no_show' => 'Faltou',
                default => 'Solicitado',
            };
        }
        return match ($requestStatus) {
            'approved' => 'Confirmado',
            'rejected' => 'Cancelado',
            default => 'Solicitado',
        };
    }
}
