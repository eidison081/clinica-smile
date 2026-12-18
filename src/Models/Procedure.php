<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Procedure
{
    public static function all(array $filters = []): array
    {
        $sql = 'SELECT pr.*, c.name AS category_name, c.slug AS category_slug, s.name AS specialty_name
                FROM procedures pr
                INNER JOIN procedure_categories c ON c.id = pr.category_id
                INNER JOIN specialties s ON s.id = pr.specialty_id
                WHERE 1=1';
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= ' AND pr.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND pr.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (!empty($filters['category_slug'])) {
            $sql .= ' AND c.slug = ?';
            $params[] = $filters['category_slug'];
        }
        if (!empty($filters['q'])) {
            $sql .= ' AND (pr.name LIKE ? OR pr.short_description LIKE ? OR c.name LIKE ?)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }
        if (!empty($filters['featured'])) {
            $sql .= ' AND pr.featured = 1';
        }

        $sql .= ' ORDER BY c.sort_order ASC, pr.featured DESC, pr.name ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT pr.*, c.name AS category_name, s.name AS specialty_name
             FROM procedures pr
             INNER JOIN procedure_categories c ON c.id = pr.category_id
             INNER JOIN specialties s ON s.id = pr.specialty_id
             WHERE pr.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        $slug = self::uniqueSlug($data['name']);
        $stmt = Database::pdo()->prepare(
            'INSERT INTO procedures
             (category_id, specialty_id, name, slug, short_description, description, price, duration_minutes, status, featured)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['category_id'],
            (int) $data['specialty_id'],
            trim($data['name']),
            $slug,
            trim((string) ($data['short_description'] ?? '')),
            trim((string) ($data['description'] ?? '')),
            (float) $data['price'],
            (int) $data['duration_minutes'],
            $data['status'] ?? 'active',
            !empty($data['featured']) ? 1 : 0,
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE procedures
             SET category_id = ?, specialty_id = ?, name = ?, short_description = ?, description = ?,
                 price = ?, duration_minutes = ?, status = ?, featured = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        );
        $stmt->execute([
            (int) $data['category_id'],
            (int) $data['specialty_id'],
            trim($data['name']),
            trim((string) ($data['short_description'] ?? '')),
            trim((string) ($data['description'] ?? '')),
            (float) $data['price'],
            (int) $data['duration_minutes'],
            $data['status'] ?? 'active',
            !empty($data['featured']) ? 1 : 0,
            $id,
        ]);
    }

    public static function hasReferences(int $id): bool
    {
        $pdo = Database::pdo();
        $a = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE procedure_id = ?');
        $a->execute([$id]);
        $r = $pdo->prepare('SELECT COUNT(*) FROM appointment_requests WHERE procedure_id = ?');
        $r->execute([$id]);
        return ((int) $a->fetchColumn() > 0) || ((int) $r->fetchColumn() > 0);
    }

    public static function deleteOrDeactivate(int $id): string
    {
        $pdo = Database::pdo();
        if (self::hasReferences($id)) {
            $stmt = $pdo->prepare("UPDATE procedures SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$id]);
            return 'deactivated';
        }
        $stmt = $pdo->prepare('DELETE FROM procedures WHERE id = ?');
        $stmt->execute([$id]);
        return 'deleted';
    }

    private static function uniqueSlug(string $name): string
    {
        $base = slugify($name);
        $slug = $base;
        $i = 2;
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM procedures WHERE slug = ?');
        while (true) {
            $stmt->execute([$slug]);
            if ((int) $stmt->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $i++;
        }
    }
}
