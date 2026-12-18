<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Specialty
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM specialties ORDER BY sort_order ASC, name ASC')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM specialties WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
