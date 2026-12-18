<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Professional
{
    public static function all(bool $onlyActive = false): array
    {
        $sql = 'SELECT p.*, s.name AS specialty_name, s.slug AS specialty_slug
                FROM professionals p
                INNER JOIN specialties s ON s.id = p.specialty_id';
        if ($onlyActive) {
            $sql .= " WHERE p.status = 'active'";
        }
        $sql .= ' ORDER BY p.name ASC';
        return Database::pdo()->query($sql)->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.*, s.name AS specialty_name
             FROM professionals p
             INNER JOIN specialties s ON s.id = p.specialty_id
             WHERE p.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO professionals
             (specialty_id, name, title, bio, cro_code, phone, email, work_days, work_start, work_end, lunch_start, lunch_end, accent_color, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['specialty_id'],
            trim($data['name']),
            trim($data['title']),
            trim((string) ($data['bio'] ?? '')),
            trim((string) ($data['cro_code'] ?? '')),
            trim($data['phone']),
            trim($data['email']),
            $data['work_days'] ?? '[1,2,3,4,5]',
            $data['work_start'] ?? '08:30',
            $data['work_end'] ?? '18:30',
            ($data['lunch_start'] ?? '') ?: null,
            ($data['lunch_end'] ?? '') ?: null,
            $data['accent_color'] ?? '#D6C09A',
            $data['status'] ?? 'active',
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE professionals
             SET specialty_id = ?, name = ?, title = ?, bio = ?, cro_code = ?, phone = ?, email = ?,
                 work_days = ?, work_start = ?, work_end = ?, lunch_start = ?, lunch_end = ?,
                 accent_color = ?, status = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        );
        $stmt->execute([
            (int) $data['specialty_id'],
            trim($data['name']),
            trim($data['title']),
            trim((string) ($data['bio'] ?? '')),
            trim((string) ($data['cro_code'] ?? '')),
            trim($data['phone']),
            trim($data['email']),
            $data['work_days'] ?? '[1,2,3,4,5]',
            $data['work_start'] ?? '08:30',
            $data['work_end'] ?? '18:30',
            ($data['lunch_start'] ?? '') ?: null,
            ($data['lunch_end'] ?? '') ?: null,
            $data['accent_color'] ?? '#D6C09A',
            $data['status'] ?? 'active',
            $id,
        ]);
    }

    public static function toggleStatus(int $id): string
    {
        $prof = self::find($id);
        if (!$prof) {
            return 'inactive';
        }
        $next = $prof['status'] === 'active' ? 'inactive' : 'active';
        $stmt = Database::pdo()->prepare('UPDATE professionals SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$next, $id]);
        return $next;
    }
}
