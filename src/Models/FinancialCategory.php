<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class FinancialCategory
{
    public static function byType(string $type): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM financial_categories WHERE type = ? ORDER BY name ASC');
        $stmt->execute([$type]);
        return $stmt->fetchAll();
    }

    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM financial_categories ORDER BY type ASC, name ASC')->fetchAll();
    }
}
