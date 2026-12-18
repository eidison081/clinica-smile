<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Expense
{
    public static function all(array $filters = []): array
    {
        $sql = 'SELECT e.*, fc.name AS category_name
                FROM expenses e
                INNER JOIN financial_categories fc ON fc.id = e.category_id
                WHERE 1=1';
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= ' AND e.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND e.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }
        if (!empty($filters['payment_method'])) {
            $sql .= ' AND e.payment_method = ?';
            $params[] = $filters['payment_method'];
        }
        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $sql .= ' AND e.expense_date BETWEEN ? AND ?';
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
        }

        $sql .= ' ORDER BY e.expense_date DESC, e.id DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function create(array $data): int
    {
        $status = $data['status'] ?? 'paid';
        $paidAt = $status === 'paid' ? ($data['paid_at'] ?? $data['expense_date']) : null;
        $stmt = Database::pdo()->prepare(
            'INSERT INTO expenses (category_id, description, expense_date, due_date, amount, payment_method, status, paid_at, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['category_id'],
            trim($data['description']),
            $data['expense_date'],
            $data['due_date'] ?: $data['expense_date'],
            (float) $data['amount'],
            $data['payment_method'],
            $status,
            $paidAt,
            trim((string) ($data['notes'] ?? '')),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function markPaid(int $id, ?string $paidDate = null): void
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE expenses SET status = 'paid', paid_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
        );
        $stmt->execute([$paidDate ?? date('Y-m-d'), $id]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM expenses WHERE id = ?');
        $stmt->execute([$id]);
    }
}
