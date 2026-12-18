<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Installment
{
    public static function byContract(int $contractId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM installments WHERE contract_id = ? ORDER BY installment_number ASC'
        );
        $stmt->execute([$contractId]);
        return $stmt->fetchAll();
    }
}
