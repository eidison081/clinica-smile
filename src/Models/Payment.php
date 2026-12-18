<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Payment
{
    public static function byContract(int $contractId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT pay.*, i.installment_number
             FROM payments pay
             LEFT JOIN installments i ON i.id = pay.installment_id
             WHERE pay.contract_id = ?
             ORDER BY pay.payment_date DESC, pay.id DESC'
        );
        $stmt->execute([$contractId]);
        return $stmt->fetchAll();
    }

    public static function recent(array $filters = [], int $limit = 50): array
    {
        $sql = 'SELECT pay.*, rc.description AS contract_description, p.name AS patient_name, fc.name AS category_name
                FROM payments pay
                INNER JOIN revenue_contracts rc ON rc.id = pay.contract_id
                INNER JOIN patients p ON p.id = rc.patient_id
                INNER JOIN financial_categories fc ON fc.id = rc.category_id
                WHERE 1=1';
        $params = [];

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $sql .= ' AND pay.payment_date BETWEEN ? AND ?';
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
        }
        if (!empty($filters['payment_method'])) {
            $sql .= ' AND pay.payment_method = ?';
            $params[] = $filters['payment_method'];
        }

        $sql .= ' ORDER BY pay.payment_date DESC, pay.id DESC LIMIT ' . (int) $limit;
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
