<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ProcedureCategory
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM procedure_categories ORDER BY sort_order ASC, name ASC')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM procedure_categories WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
