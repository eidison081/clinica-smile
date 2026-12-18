<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class AppointmentRequest
{
    public static function all(?string $status = null): array
    {
        $sql = 'SELECT r.*, pr.name AS procedure_name, pr.duration_minutes, pr.specialty_id, pr.price AS procedure_price,
                       prof.name AS preferred_professional_name
                FROM appointment_requests r
                INNER JOIN procedures pr ON pr.id = r.procedure_id
                LEFT JOIN professionals prof ON prof.id = r.preferred_professional_id
                WHERE 1=1';
        $params = [];
        if ($status !== null && $status !== '') {
            $sql .= ' AND r.status = ?';
            $params[] = $status;
        }
        $sql .= " ORDER BY CASE WHEN r.status = 'pending' THEN 0 ELSE 1 END, r.created_at DESC";
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function countPending(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM appointment_requests WHERE status = 'pending'")->fetchColumn();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT r.*, pr.name AS procedure_name, pr.duration_minutes, pr.specialty_id
             FROM appointment_requests r
             INNER JOIN procedures pr ON pr.id = r.procedure_id
             WHERE r.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function generateTrackingCode(): string
    {
        // SMILE- + 8 caracteres sem ambiguidade visual (sem 0/O, 1/I/L),
        // sorteados com random_bytes: não sequencial e não adivinhável.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = 'SMILE-';
        $bytes = random_bytes(8);
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[ord($bytes[$i]) % strlen($alphabet)];
        }
        return $code;
    }

    public static function create(array $data): array
    {
        $pdo = Database::pdo();
        $code = self::generateTrackingCode();
        $check = $pdo->prepare('SELECT COUNT(*) FROM appointment_requests WHERE request_code = ?');
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $check->execute([$code]);
            if ((int) $check->fetchColumn() === 0) {
                break;
            }
            $code = self::generateTrackingCode();
        }
        $stmt = Database::pdo()->prepare(
            'INSERT INTO appointment_requests
             (request_code, procedure_id, preferred_professional_id, patient_name, patient_phone, patient_email, preferred_date, preferred_time, notes, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $code,
            (int) $data['procedure_id'],
            !empty($data['preferred_professional_id']) ? (int) $data['preferred_professional_id'] : null,
            trim($data['patient_name']),
            trim($data['patient_phone']),
            Patient::normalizeEmail($data['patient_email'] ?? ''),
            $data['preferred_date'],
            $data['preferred_time'],
            trim((string) ($data['notes'] ?? '')),
            'pending',
        ]);

        return [
            'id' => (int) Database::pdo()->lastInsertId(),
            'request_code' => $code,
        ];
    }

    /**
     * Aprova somente se ainda estiver pendente (transição condicional):
     * retorna false se já foi aprovada/recusada ou não existe, para duas
     * aprovações simultâneas não gerarem dois agendamentos.
     */
    public static function markApproved(int $id, int $appointmentId): bool
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE appointment_requests SET status = 'approved', appointment_id = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$appointmentId, $id]);
        return $stmt->rowCount() > 0;
    }

    /** Recusa somente se ainda estiver pendente; false caso contrário. */
    public static function markRejected(int $id): bool
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE appointment_requests SET status = 'rejected', reviewed_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
