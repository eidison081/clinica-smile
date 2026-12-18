<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class RevenueContract
{
    public static function allWithTotals(array $filters = []): array
    {
        $sql = 'SELECT rc.*, p.name AS patient_name, fc.name AS category_name, pr.name AS procedure_name,
                       COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.contract_id = rc.id), 0) AS total_received
                FROM revenue_contracts rc
                INNER JOIN patients p ON p.id = rc.patient_id
                INNER JOIN financial_categories fc ON fc.id = rc.category_id
                LEFT JOIN procedures pr ON pr.id = rc.procedure_id
                WHERE 1=1';
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= ' AND rc.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['patient_id'])) {
            $sql .= ' AND rc.patient_id = ?';
            $params[] = (int) $filters['patient_id'];
        }
        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $sql .= ' AND rc.contract_date BETWEEN ? AND ?';
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
        }
        if (!empty($filters['q'])) {
            $sql .= ' AND (p.name LIKE ? OR rc.description LIKE ?)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= ' ORDER BY rc.contract_date DESC, rc.id DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $contracted = (float) $row['contracted_amount'];
            $received = (float) $row['total_received'];
            $row['pending_balance'] = max(0.0, round($contracted - $received, 2));
        }

        return $rows;
    }

    public static function findWithDetails(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT rc.*, p.name AS patient_name, fc.name AS category_name,
                    COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.contract_id = rc.id), 0) AS total_received
             FROM revenue_contracts rc
             INNER JOIN patients p ON p.id = rc.patient_id
             INNER JOIN financial_categories fc ON fc.id = rc.category_id
             WHERE rc.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['pending_balance'] = max(0.0, round((float) $row['contracted_amount'] - (float) $row['total_received'], 2));
        $row['installments'] = Installment::byContract($id);
        $row['payments'] = Payment::byContract($id);
        return $row;
    }
}
