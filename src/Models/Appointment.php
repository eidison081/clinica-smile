<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Appointment
{
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, p.name AS patient_name, p.phone AS patient_phone, p.email AS patient_email,
                    prof.name AS professional_name, prof.accent_color AS professional_color,
                    pr.name AS procedure_name, pr.price AS procedure_price
             FROM appointments a
             INNER JOIN patients p ON p.id = a.patient_id
             INNER JOIN professionals prof ON prof.id = a.professional_id
             INNER JOIN procedures pr ON pr.id = a.procedure_id
             WHERE a.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function byRange(string $startDate, string $endDate, ?int $professionalId = null, ?string $status = null): array
    {
        $sql = 'SELECT a.*, p.name AS patient_name, p.phone AS patient_phone,
                       prof.name AS professional_name, prof.accent_color AS professional_color,
                       pr.name AS procedure_name, pr.price AS procedure_price
                FROM appointments a
                INNER JOIN patients p ON p.id = a.patient_id
                INNER JOIN professionals prof ON prof.id = a.professional_id
                INNER JOIN procedures pr ON pr.id = a.procedure_id
                WHERE a.appointment_date BETWEEN ? AND ?';
        $params = [$startDate, $endDate];

        if ($professionalId !== null && $professionalId > 0) {
            $sql .= ' AND a.professional_id = ?';
            $params[] = $professionalId;
        }
        if ($status !== null && $status !== '') {
            $sql .= ' AND a.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY a.appointment_date ASC, a.start_time ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function byPatient(int $patientId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, prof.name AS professional_name, pr.name AS procedure_name, pr.price AS procedure_price
             FROM appointments a
             INNER JOIN professionals prof ON prof.id = a.professional_id
             INNER JOIN procedures pr ON pr.id = a.procedure_id
             WHERE a.patient_id = ?
             ORDER BY a.appointment_date DESC, a.start_time DESC'
        );
        $stmt->execute([$patientId]);
        return $stmt->fetchAll();
    }

    public static function activeOnDateForProfessional(int $professionalId, string $date, ?int $excludeAppointmentId = null): array
    {
        $sql = "SELECT id, start_time, end_time, status
                FROM appointments
                WHERE professional_id = ? AND appointment_date = ? AND status NOT IN ('cancelled', 'no_show')";
        $params = [$professionalId, $date];
        if ($excludeAppointmentId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeAppointmentId;
        }
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO appointments
             (patient_id, professional_id, procedure_id, appointment_date, start_time, end_time, duration_minutes, status, source, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['patient_id'],
            (int) $data['professional_id'],
            (int) $data['procedure_id'],
            $data['appointment_date'],
            $data['start_time'],
            $data['end_time'],
            (int) $data['duration_minutes'],
            $data['status'] ?? 'confirmed',
            $data['source'] ?? 'admin',
            trim((string) ($data['notes'] ?? '')),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function reschedule(int $id, string $date, string $startTime, string $endTime, int $durationMinutes, ?int $professionalId = null): bool
    {
        if ($professionalId !== null) {
            $stmt = Database::pdo()->prepare(
                'UPDATE appointments
                 SET appointment_date = ?, start_time = ?, end_time = ?, duration_minutes = ?, professional_id = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $stmt->execute([$date, $startTime, $endTime, $durationMinutes, $professionalId, $id]);
            return $stmt->rowCount() > 0 || self::find($id) !== null;
        } else {
            $stmt = Database::pdo()->prepare(
                'UPDATE appointments
                 SET appointment_date = ?, start_time = ?, end_time = ?, duration_minutes = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $stmt->execute([$date, $startTime, $endTime, $durationMinutes, $id]);
            return $stmt->rowCount() > 0 || self::find($id) !== null;
        }
    }

    public static function updateStatus(int $id, string $status): void
    {
        $stmt = Database::pdo()->prepare('UPDATE appointments SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$status, $id]);
    }
}
