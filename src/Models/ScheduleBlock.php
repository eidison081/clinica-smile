<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ScheduleBlock
{
    public static function byRange(string $startDate, string $endDate, ?int $professionalId = null): array
    {
        $sql = 'SELECT sb.*, p.name AS professional_name
                FROM schedule_blocks sb
                LEFT JOIN professionals p ON p.id = sb.professional_id
                WHERE sb.block_date BETWEEN ? AND ?';
        $params = [$startDate, $endDate];
        if ($professionalId !== null && $professionalId > 0) {
            $sql .= ' AND (sb.professional_id = ? OR sb.professional_id IS NULL)';
            $params[] = $professionalId;
        }
        $sql .= ' ORDER BY sb.block_date ASC, sb.start_time ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function forDateAndProfessional(string $date, int $professionalId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM schedule_blocks
             WHERE block_date = ? AND (professional_id = ? OR professional_id IS NULL)
             ORDER BY start_time ASC'
        );
        $stmt->execute([$date, $professionalId]);
        return $stmt->fetchAll();
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO schedule_blocks (professional_id, block_date, start_time, end_time, reason) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            !empty($data['professional_id']) ? (int) $data['professional_id'] : null,
            $data['block_date'],
            $data['start_time'],
            $data['end_time'],
            trim($data['reason']),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM schedule_blocks WHERE id = ?');
        $stmt->execute([$id]);
    }
}
