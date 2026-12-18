<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Patient
{
    public static function paginate(array $filters = [], int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::pdo();
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['q'])) {
            $where[] = '(p.name LIKE ? OR p.email LIKE ? OR p.phone LIKE ?)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        if (!empty($filters['status'])) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['financial']) && $filters['financial'] === 'pending') {
            $where[] = "EXISTS (
                SELECT 1 FROM revenue_contracts rc
                WHERE rc.patient_id = p.id AND rc.status IN ('open', 'partial')
            )";
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM patients p WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT p.*,
                (SELECT COUNT(*) FROM appointments a WHERE a.patient_id = p.id) AS appointments_count,
                (SELECT COALESCE(SUM(rc.contracted_amount), 0) FROM revenue_contracts rc WHERE rc.patient_id = p.id AND rc.status != 'cancelled') AS total_contracted,
                (SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay INNER JOIN revenue_contracts rc2 ON rc2.id = pay.contract_id WHERE rc2.patient_id = p.id AND rc2.status != 'cancelled') AS total_paid
                FROM patients p
                WHERE {$whereSql}
                ORDER BY p.created_at DESC, p.id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
        ];
    }

    public static function allActive(): array
    {
        return Database::pdo()->query("SELECT id, name, phone, email FROM patients WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM patients WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByEmailOrPhone(string $email, string $phone): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM patients WHERE LOWER(email) = LOWER(?) OR phone = ? LIMIT 1');
        $stmt->execute([trim($email), trim($phone)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO patients (name, birth_date, phone, email, notes, status) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($data['name']),
            $data['birth_date'],
            trim($data['phone']),
            trim($data['email']),
            trim((string) ($data['notes'] ?? '')),
            $data['status'] ?? 'active',
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE patients SET name = ?, birth_date = ?, phone = ?, email = ?, notes = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        );
        $stmt->execute([
            trim($data['name']),
            $data['birth_date'],
            trim($data['phone']),
            trim($data['email']),
            trim((string) ($data['notes'] ?? '')),
            $data['status'] ?? 'active',
            $id,
        ]);
    }

    public static function deleteControlled(int $id): string
    {
        $pdo = Database::pdo();
        $apptStmt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE patient_id = ?');
        $apptStmt->execute([$id]);
        $finStmt = $pdo->prepare('SELECT COUNT(*) FROM revenue_contracts WHERE patient_id = ?');
        $finStmt->execute([$id]);

        if ((int) $apptStmt->fetchColumn() > 0 || (int) $finStmt->fetchColumn() > 0) {
            $upd = $pdo->prepare("UPDATE patients SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $upd->execute([$id]);
            return 'deactivated';
        }

        $del = $pdo->prepare('DELETE FROM patients WHERE id = ?');
        $del->execute([$id]);
        return 'deleted';
    }
}
