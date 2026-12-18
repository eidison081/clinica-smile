<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Despesa (conta a pagar / saída de caixa).
 *
 * Data efetiva, usada em filtro, ordenação, movimentações e relatório:
 * despesa paga conta na data do pagamento (paid_at, com expense_date
 * como reserva de registros antigos sem paid_at); despesa pendente
 * conta na expense_date. Assim o total de despesas pagas do relatório
 * bate com as saídas do fechamento de caixa no mesmo período.
 */
final class Expense
{
    private const EFFECTIVE_DATE = "CASE WHEN e.status = 'paid' THEN COALESCE(e.paid_at, e.expense_date) ELSE e.expense_date END";

    private static function validDate(string $date): bool
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    public static function all(array $filters = [], ?int $limit = null): array
    {
        $sql = 'SELECT e.*, fc.name AS category_name, ' . self::EFFECTIVE_DATE . ' AS effective_date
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
            $sql .= ' AND ' . self::EFFECTIVE_DATE . ' BETWEEN ? AND ?';
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
        }

        $sql .= ' ORDER BY effective_date DESC, e.id DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, min(500, $limit));
        }
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT e.*, fc.name AS category_name, ' . self::EFFECTIVE_DATE . ' AS effective_date
             FROM expenses e
             INNER JOIN financial_categories fc ON fc.id = e.category_id
             WHERE e.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(array $data): int
    {
        $status = (string) ($data['status'] ?? 'paid');
        if (!in_array($status, ['paid', 'pending'], true)) {
            throw new \InvalidArgumentException('Situação da despesa inválida.');
        }
        $expenseDate = (string) ($data['expense_date'] ?? '');
        if (!self::validDate($expenseDate)) {
            throw new \InvalidArgumentException('Data da despesa inválida.');
        }
        $dueDate = !empty($data['due_date']) ? (string) $data['due_date'] : $expenseDate;
        if (!self::validDate($dueDate)) {
            throw new \InvalidArgumentException('Data de vencimento da despesa inválida.');
        }
        // Paga: paid_at é a data do pagamento (padrão: expense_date).
        // Pendente: paid_at sempre nulo, mesmo se vier preenchido.
        $paidAt = null;
        if ($status === 'paid') {
            $paidAt = !empty($data['paid_at']) ? (string) $data['paid_at'] : $expenseDate;
            if (!self::validDate($paidAt)) {
                throw new \InvalidArgumentException('Data de pagamento da despesa inválida.');
            }
        }
        $amountCents = (int) round(((float) ($data['amount'] ?? 0)) * 100);
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('O valor da despesa deve ser maior que zero.');
        }
        $description = trim((string) ($data['description'] ?? ''));
        if ($description === '') {
            throw new \InvalidArgumentException('A descrição da despesa é obrigatória.');
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO expenses (category_id, description, expense_date, due_date, amount, payment_method, status, paid_at, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $data['category_id'],
            $description,
            $expenseDate,
            $dueDate,
            round($amountCents / 100, 2),
            (string) $data['payment_method'],
            $status,
            $paidAt,
            trim((string) ($data['notes'] ?? '')),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Marca uma despesa pendente como paga. Retorna false se a despesa
     * não existe ou já estava paga (paid_at original é preservado,
     * para a despesa não mudar de período no relatório).
     */
    public static function markPaid(int $id, ?string $paidDate = null): bool
    {
        $paidDate ??= date('Y-m-d');
        if (!self::validDate($paidDate)) {
            throw new \InvalidArgumentException('Data de pagamento da despesa inválida.');
        }
        $stmt = Database::pdo()->prepare(
            "UPDATE expenses SET status = 'paid', paid_at = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$paidDate, $id]);
        return $stmt->rowCount() > 0;
    }

    /** Retorna false se a despesa não existe. */
    public static function delete(int $id): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM expenses WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
