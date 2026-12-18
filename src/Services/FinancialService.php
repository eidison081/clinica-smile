<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\RevenueContract;

final class FinancialService
{
    public static function createContract(array $data): int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $contracted = round((float) $data['contracted_amount'], 2);
            $count = max(1, min(24, (int) ($data['installments_count'] ?? 1)));
            $contractDate = $data['contract_date'] ?: date('Y-m-d');

            $stmt = $pdo->prepare(
                'INSERT INTO revenue_contracts
                 (patient_id, appointment_id, procedure_id, category_id, description, contracted_amount, payment_method_planned, installments_count, contract_date, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int) $data['patient_id'],
                !empty($data['appointment_id']) ? (int) $data['appointment_id'] : null,
                !empty($data['procedure_id']) ? (int) $data['procedure_id'] : null,
                (int) $data['category_id'],
                trim($data['description']),
                $contracted,
                $data['payment_method_planned'] ?? 'pix',
                $count,
                $contractDate,
                'open',
                trim((string) ($data['notes'] ?? '')),
            ]);

            $contractId = (int) $pdo->lastInsertId();

            $baseCents = (int) floor(($contracted * 100) / $count);
            $totalCents = (int) round($contracted * 100);
            $remainder = $totalCents - ($baseCents * $count);

            $baseDate = new \DateTimeImmutable($contractDate);
            $instStmt = $pdo->prepare(
                'INSERT INTO installments (contract_id, installment_number, due_date, amount_due, amount_paid, status)
                 VALUES (?, ?, ?, ?, 0, ?)'
            );

            for ($i = 1; $i <= $count; $i++) {
                $cents = $baseCents + ($i === 1 ? $remainder : 0);
                $dueDate = $i === 1 ? $baseDate : $baseDate->modify('+' . ($i - 1) . ' month');
                $instStmt->execute([
                    $contractId,
                    $i,
                    $dueDate->format('Y-m-d'),
                    round($cents / 100, 2),
                    'pending',
                ]);
            }

            $initialPayment = isset($data['initial_payment']) ? round((float) $data['initial_payment'], 2) : 0.0;
            if ($initialPayment > 0) {
                self::applyPaymentInternal(
                    $contractId,
                    min($initialPayment, $contracted),
                    $contractDate,
                    $data['payment_method_planned'] ?? 'pix',
                    null,
                    'Pagamento inicial no ato da contratação'
                );
            }

            $pdo->commit();
            return $contractId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function recordPayment(
        int $contractId,
        float $amount,
        string $paymentDate,
        string $paymentMethod,
        ?int $installmentId = null,
        string $notes = ''
    ): array {
        $contract = RevenueContract::findWithDetails($contractId);
        if (!$contract) {
            return ['ok' => false, 'error' => 'Contrato financeiro não encontrado.'];
        }
        if ($contract['status'] === 'cancelled') {
            return ['ok' => false, 'error' => 'Não é possível registrar pagamento em contrato cancelado.'];
        }

        $pending = (float) $contract['pending_balance'];
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'O valor do pagamento deve ser maior que zero.'];
        }
        if ($amount - $pending > 0.01) {
            return [
                'ok' => false,
                'error' => 'Valor informado (' . money($amount) . ') excede o saldo pendente (' . money($pending) . ').',
            ];
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $paymentId = self::applyPaymentInternal($contractId, $amount, $paymentDate, $paymentMethod, $installmentId, $notes);
            $pdo->commit();
            return ['ok' => true, 'payment_id' => $paymentId];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function applyPaymentInternal(
        int $contractId,
        float $amount,
        string $paymentDate,
        string $paymentMethod,
        ?int $installmentId,
        string $notes
    ): int {
        $pdo = Database::pdo();

        $instStmt = $pdo->prepare('SELECT * FROM installments WHERE contract_id = ? ORDER BY installment_number ASC');
        $instStmt->execute([$contractId]);
        $installments = $instStmt->fetchAll();

        $targetInstallmentId = $installmentId;
        if ($targetInstallmentId === null) {
            foreach ($installments as $inst) {
                if ($inst['status'] !== 'paid') {
                    $targetInstallmentId = (int) $inst['id'];
                    break;
                }
            }
        }

        $payStmt = $pdo->prepare(
            'INSERT INTO payments (contract_id, installment_id, amount, payment_date, payment_method, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $payStmt->execute([
            $contractId,
            $targetInstallmentId,
            $amount,
            $paymentDate,
            $paymentMethod,
            trim($notes),
        ]);
        $paymentId = (int) $pdo->lastInsertId();

        // Allocate payment across open installments sequentially (starting with selected if provided)
        $remaining = $amount;
        if ($targetInstallmentId !== null) {
            usort($installments, static function ($a, $b) use ($targetInstallmentId) {
                if ((int) $a['id'] === $targetInstallmentId) {
                    return -1;
                }
                if ((int) $b['id'] === $targetInstallmentId) {
                    return 1;
                }
                return (int) $a['installment_number'] <=> (int) $b['installment_number'];
            });
        }

        $updInst = $pdo->prepare(
            'UPDATE installments SET amount_paid = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        );
        foreach ($installments as $inst) {
            if ($remaining <= 0.001) {
                break;
            }
            $due = (float) $inst['amount_due'];
            $paid = (float) $inst['amount_paid'];
            $open = max(0.0, round($due - $paid, 2));
            if ($open <= 0.001) {
                continue;
            }
            $apply = min($remaining, $open);
            $newPaid = round($paid + $apply, 2);
            $newStatus = ($due - $newPaid) <= 0.01 ? 'paid' : 'partial';
            $updInst->execute([$newPaid, $newStatus, (int) $inst['id']]);
            $remaining = round($remaining - $apply, 2);
        }

        // Recalculate contract status
        $sumStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE contract_id = ?');
        $sumStmt->execute([$contractId]);
        $totalReceived = round((float) $sumStmt->fetchColumn(), 2);

        $cStmt = $pdo->prepare('SELECT contracted_amount FROM revenue_contracts WHERE id = ?');
        $cStmt->execute([$contractId]);
        $contracted = round((float) $cStmt->fetchColumn(), 2);

        $cStatus = 'open';
        if ($totalReceived >= $contracted - 0.01) {
            $cStatus = 'paid';
        } elseif ($totalReceived > 0) {
            $cStatus = 'partial';
        }

        $updContract = $pdo->prepare('UPDATE revenue_contracts SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $updContract->execute([$cStatus, $contractId]);

        return $paymentId;
    }

    public static function cashClosing(string $startDate, string $endDate): array
    {
        $pdo = Database::pdo();
        $methods = ['pix', 'cash', 'card', 'transfer'];
        $inflowsByMethod = array_fill_keys($methods, 0.0);
        $outflowsByMethod = array_fill_keys($methods, 0.0);

        $inStmt = $pdo->prepare(
            'SELECT payment_method, COALESCE(SUM(amount), 0) AS total
             FROM payments
             WHERE payment_date BETWEEN ? AND ?
             GROUP BY payment_method'
        );
        $inStmt->execute([$startDate, $endDate]);
        foreach ($inStmt->fetchAll() as $row) {
            $inflowsByMethod[$row['payment_method']] = (float) $row['total'];
        }

        $outStmt = $pdo->prepare(
            "SELECT payment_method, COALESCE(SUM(amount), 0) AS total
             FROM expenses
             WHERE status = 'paid' AND COALESCE(paid_at, expense_date) BETWEEN ? AND ?
             GROUP BY payment_method"
        );
        $outStmt->execute([$startDate, $endDate]);
        foreach ($outStmt->fetchAll() as $row) {
            $outflowsByMethod[$row['payment_method']] = (float) $row['total'];
        }

        $totalIn = array_sum($inflowsByMethod);
        $totalOut = array_sum($outflowsByMethod);

        return [
            'inflows_by_method' => $inflowsByMethod,
            'outflows_by_method' => $outflowsByMethod,
            'total_in' => round($totalIn, 2),
            'total_out' => round($totalOut, 2),
            'net_balance' => round($totalIn - $totalOut, 2),
        ];
    }

    public static function movements(array $filters = [], int $limit = 100): array
    {
        $payments = Payment::recent($filters, $limit);
        $expenses = Expense::all(array_merge($filters, ['status' => 'paid']));

        $items = [];
        foreach ($payments as $p) {
            $items[] = [
                'date' => $p['payment_date'],
                'type' => 'inflow',
                'category' => $p['category_name'],
                'description' => $p['contract_description'] . ' — ' . $p['patient_name'],
                'payment_method' => $p['payment_method'],
                'amount' => (float) $p['amount'],
                'notes' => $p['notes'],
            ];
        }
        foreach ($expenses as $ex) {
            $items[] = [
                'date' => $ex['paid_at'] ?: $ex['expense_date'],
                'type' => 'outflow',
                'category' => $ex['category_name'],
                'description' => $ex['description'],
                'payment_method' => $ex['payment_method'],
                'amount' => (float) $ex['amount'],
                'notes' => $ex['notes'],
            ];
        }

        usort($items, static fn ($a, $b) => strcmp($b['date'], $a['date']));
        return array_slice($items, 0, $limit);
    }

    public static function reportData(string $startDate, string $endDate, ?int $categoryId = null, ?string $paymentMethod = null): array
    {
        $pdo = Database::pdo();

        $contracts = RevenueContract::allWithTotals([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        $payments = Payment::recent([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'payment_method' => $paymentMethod,
        ], 500);

        $expenses = Expense::all([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'category_id' => $categoryId,
            'payment_method' => $paymentMethod,
        ]);

        $totalContracted = 0.0;
        foreach ($contracts as $c) {
            if ($c['status'] !== 'cancelled') {
                $totalContracted += (float) $c['contracted_amount'];
            }
        }

        $totalReceived = 0.0;
        foreach ($payments as $p) {
            $totalReceived += (float) $p['amount'];
        }

        $expensesPaid = 0.0;
        $expensesPending = 0.0;
        foreach ($expenses as $e) {
            if ($e['status'] === 'paid') {
                $expensesPaid += (float) $e['amount'];
            } else {
                $expensesPending += (float) $e['amount'];
            }
        }

        // Global pending receivables
        $receivablesRow = $pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status != 'cancelled' THEN contracted_amount ELSE 0 END), 0) AS total_c,
                COALESCE((SELECT SUM(pay.amount) FROM payments pay INNER JOIN revenue_contracts rc2 ON rc2.id = pay.contract_id WHERE rc2.status != 'cancelled'), 0) AS total_p
             FROM revenue_contracts"
        )->fetch();
        $totalReceivable = max(0.0, round((float) $receivablesRow['total_c'] - (float) $receivablesRow['total_p'], 2));

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_contracted' => round($totalContracted, 2),
            'total_received' => round($totalReceived, 2),
            'expenses_paid' => round($expensesPaid, 2),
            'expenses_pending' => round($expensesPending, 2),
            'net_cash_result' => round($totalReceived - $expensesPaid, 2),
            'total_receivable_portfolio' => $totalReceivable,
            'cash_closing' => self::cashClosing($startDate, $endDate),
            'contracts' => $contracts,
            'payments' => $payments,
            'expenses' => $expenses,
        ];
    }
}
