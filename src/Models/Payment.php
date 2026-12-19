<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Payment
{
    private static function toCents(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function byContract(int $contractId): array
    {
        // O JOIN exige parcela do mesmo contrato: registro antigo com
        // installment_id de outro contrato não vaza número de parcela.
        $stmt = Database::pdo()->prepare(
            'SELECT pay.*, i.installment_number
             FROM payments pay
             LEFT JOIN installments i ON i.id = pay.installment_id AND i.contract_id = pay.contract_id
             WHERE pay.contract_id = ?
             ORDER BY pay.payment_date DESC, pay.id DESC'
        );
        $stmt->execute([$contractId]);
        return $stmt->fetchAll();
    }

    public static function recent(array $filters = [], int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        [$where, $params] = self::filterSql($filters);
        $sql = 'SELECT pay.*, rc.description AS contract_description, p.name AS patient_name, fc.name AS category_name
                FROM payments pay
                INNER JOIN revenue_contracts rc ON rc.id = pay.contract_id
                INNER JOIN patients p ON p.id = rc.patient_id
                INNER JOIN financial_categories fc ON fc.id = rc.category_id'
            . $where
            . ' ORDER BY pay.payment_date DESC, pay.id DESC LIMIT ' . $limit;
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Total recebido de um contrato, em centavos. */
    public static function sumCentsByContract(int $contractId): int
    {
        $stmt = Database::pdo()->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE contract_id = ?');
        $stmt->execute([$contractId]);
        return self::toCents($stmt->fetchColumn() ?: 0);
    }

    /** Total recebido no filtro (período/forma), em centavos, sem limite de listagem. */
    public static function totalCentsByFilters(array $filters = []): int
    {
        [$where, $params] = self::filterSql($filters);
        $stmt = Database::pdo()->prepare('SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay' . $where);
        $stmt->execute($params);
        return self::toCents($stmt->fetchColumn() ?: 0);
    }

    /**
     * Grava um pagamento. Se houver parcela, ela precisa pertencer ao
     * contrato — a FK sozinha só garante que a parcela existe.
     * Chamadores que conferem saldo devem chamar dentro de transação
     * com o contrato travado (ver FinancialService::recordPayment).
     */
    public static function create(
        int $contractId,
        ?int $installmentId,
        float $amount,
        string $paymentDate,
        string $paymentMethod,
        string $notes = '',
        ?string $idempotencyKey = null
    ): int {
        $amountCents = self::toCents($amount);
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('O valor do pagamento deve ser maior que zero.');
        }
        $pdo = Database::pdo();
        if ($installmentId !== null) {
            $stmt = $pdo->prepare('SELECT contract_id FROM installments WHERE id = ?');
            $stmt->execute([$installmentId]);
            $owner = $stmt->fetchColumn();
            if ($owner === false || (int) $owner !== $contractId) {
                throw new \InvalidArgumentException('A parcela informada não pertence a este contrato.');
            }
        }
        $stmt = $pdo->prepare(
            'INSERT INTO payments (contract_id, installment_id, amount, payment_date, payment_method, notes, idempotency_key)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $contractId,
            $installmentId,
            round($amountCents / 100, 2),
            $paymentDate,
            $paymentMethod,
            trim($notes),
            $idempotencyKey,
        ]);
        return (int) $pdo->lastInsertId();
    }

    /** @return array{0:string,1:array} */
    private static function filterSql(array $filters): array
    {
        $where = ' WHERE 1=1';
        $params = [];
        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $where .= ' AND pay.payment_date BETWEEN ? AND ?';
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
        }
        if (!empty($filters['payment_method'])) {
            $where .= ' AND pay.payment_method = ?';
            $params[] = $filters['payment_method'];
        }
        return [$where, $params];
    }
}
