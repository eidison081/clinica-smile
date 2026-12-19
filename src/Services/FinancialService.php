<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\RevenueContract;

/**
 * Regras financeiras da Clínica Smile.
 *
 * - Todo valor monetário é calculado em centavos (inteiro); float só
 *   aparece na borda (entrada da tela e gravação nas colunas DECIMAL/REAL).
 * - Pagamento só é registrado dentro de transação, com o contrato
 *   travado (FOR UPDATE no MySQL; BEGIN IMMEDIATE no SQLite) e o saldo
 *   relido dentro da transação: dois pagamentos simultâneos não passam
 *   do saldo pendente.
 * - Parcela informada precisa pertencer ao contrato do pagamento.
 * - Vencimentos mensais respeitam o fim do mês: contrato em 31/01 vence
 *   28/02 (ou 29/02), depois 31/03, 30/04 etc., sem transbordar o mês.
 * - Despesa paga entra no caixa pela data do pagamento
 *   (COALESCE(paid_at, expense_date)); despesa pendente, pela
 *   expense_date. É a mesma data efetiva usada em Expense::all(),
 *   fechamento, movimentações e relatório, para os totais baterem.
 */
final class FinancialService
{
    private const PAYMENT_METHODS = ['pix', 'cash', 'card', 'transfer'];

    public static function toCents(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }

    /**
     * Executa $fn em transação com trava de escrita.
     *
     * SQLite: BEGIN IMMEDIATE via Database::beginTransaction(true).
     * MySQL: transação PDO + SELECT ... FOR UPDATE nas linhas lidas
     * dentro de $fn. Se já houver transação do chamador, participa
     * dela sem abrir outra.
     */
    private static function withTransaction(callable $fn): mixed
    {
        // Helper compartilhado: BEGIN IMMEDIATE no SQLite, transação PDO
        // no MySQL (trava por linha via lockClause()). Se já houver
        // transação do chamador, participa dela sem confirmar/desfazer.
        $owned = Database::beginTransaction(true);
        try {
            $result = $fn();
            Database::commitTransaction($owned);
            return $result;
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }

    private static function lockClause(): string
    {
        return Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
    }

    private static function validDate(string $date): bool
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    /**
     * Soma $months meses mantendo o dia original, limitado ao último
     * dia do mês de destino (31/01 + 1 mês = 28/02; + 2 meses = 31/03).
     */
    private static function addMonthsClamped(\DateTimeImmutable $base, int $months): \DateTimeImmutable
    {
        $totalMonths = ((int) $base->format('Y') * 12) + ((int) $base->format('n') - 1) + $months;
        $year = intdiv($totalMonths, 12);
        $month = ($totalMonths % 12) + 1;
        $first = $base->setDate($year, $month, 1);
        $day = min((int) $base->format('j'), (int) $first->format('t'));
        return $first->setDate($year, $month, $day);
    }

    public static function createContract(array $data): int
    {
        $contractedCents = self::toCents($data['contracted_amount'] ?? 0);
        if ($contractedCents <= 0) {
            throw new \InvalidArgumentException('O valor contratado deve ser maior que zero.');
        }
        $count = (int) ($data['installments_count'] ?? 1);
        if ($count < 1 || $count > 24) {
            throw new \InvalidArgumentException('A quantidade de parcelas deve estar entre 1 e 24.');
        }
        $contractDate = (string) ($data['contract_date'] ?? '');
        if ($contractDate === '') {
            $contractDate = date('Y-m-d');
        }
        if (!self::validDate($contractDate)) {
            throw new \InvalidArgumentException('Data do contrato inválida.');
        }
        $description = trim((string) ($data['description'] ?? ''));
        if ($description === '') {
            throw new \InvalidArgumentException('A descrição do contrato é obrigatória.');
        }
        $method = (string) ($data['payment_method_planned'] ?? 'pix');
        if (!in_array($method, self::PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException('Forma de pagamento inválida.');
        }
        $initialCents = isset($data['initial_payment']) && $data['initial_payment'] !== ''
            ? self::toCents($data['initial_payment'])
            : 0;
        if ($initialCents < 0) {
            throw new \InvalidArgumentException('O pagamento inicial não pode ser negativo.');
        }
        if ($initialCents > $contractedCents) {
            throw new \InvalidArgumentException('O pagamento inicial não pode superar o valor contratado.');
        }

        return self::withTransaction(static function () use ($data, $contractedCents, $count, $contractDate, $description, $method, $initialCents): int {
            $pdo = Database::pdo();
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
                $description,
                self::fromCents($contractedCents),
                $method,
                $count,
                $contractDate,
                'open',
                trim((string) ($data['notes'] ?? '')),
            ]);

            $contractId = (int) $pdo->lastInsertId();

            // Parcelas em centavos: resto distribuído de 1 centavo nas
            // primeiras parcelas, soma sempre igual ao contratado.
            $baseCents = intdiv($contractedCents, $count);
            $remainder = $contractedCents - ($baseCents * $count);
            $baseDate = new \DateTimeImmutable($contractDate);
            $instStmt = $pdo->prepare(
                'INSERT INTO installments (contract_id, installment_number, due_date, amount_due, amount_paid, status)
                 VALUES (?, ?, ?, ?, 0, ?)'
            );
            for ($i = 1; $i <= $count; $i++) {
                $cents = $baseCents + ($i <= $remainder ? 1 : 0);
                $instStmt->execute([
                    $contractId,
                    $i,
                    self::addMonthsClamped($baseDate, $i - 1)->format('Y-m-d'),
                    self::fromCents($cents),
                    'pending',
                ]);
            }

            if ($initialCents > 0) {
                self::applyPaymentInternal(
                    $contractId,
                    $initialCents,
                    $contractDate,
                    $method,
                    null,
                    'Pagamento inicial no ato da contratação'
                );
            }

            return $contractId;
        });
    }

    public static function recordPayment(
        int $contractId,
        float $amount,
        string $paymentDate,
        string $paymentMethod,
        ?int $installmentId = null,
        string $notes = '',
        ?string $idempotencyKey = null
    ): array {
        $amountCents = self::toCents($amount);
        if ($amountCents <= 0) {
            return ['ok' => false, 'error' => 'O valor do pagamento deve ser maior que zero.'];
        }
        if (!self::validDate($paymentDate)) {
            return ['ok' => false, 'error' => 'Data do pagamento inválida.'];
        }
        if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            return ['ok' => false, 'error' => 'Forma de pagamento inválida.'];
        }
        if ($installmentId !== null && $installmentId <= 0) {
            return ['ok' => false, 'error' => 'A parcela informada não pertence a este contrato.'];
        }
        if ($idempotencyKey !== null && !preg_match('/^[A-Za-z0-9-]{16,64}$/', $idempotencyKey)) {
            return ['ok' => false, 'error' => 'Chave de idempotência do pagamento inválida. Recarregue a página e tente novamente.'];
        }

        // Saldo conferido dentro da transação, com o contrato travado:
        // nada é validado com leitura feita antes da trava.
        return self::withTransaction(static function () use ($contractId, $amountCents, $paymentDate, $paymentMethod, $installmentId, $notes, $idempotencyKey): array {
            $pdo = Database::pdo();
            $stmt = $pdo->prepare('SELECT id, contracted_amount, status FROM revenue_contracts WHERE id = ?' . self::lockClause());
            $stmt->execute([$contractId]);
            $contract = $stmt->fetch();
            if (!$contract) {
                return ['ok' => false, 'error' => 'Contrato financeiro não encontrado.'];
            }
            if ($contract['status'] === 'cancelled') {
                return ['ok' => false, 'error' => 'Não é possível registrar pagamento em contrato cancelado.'];
            }

            // Reenvio do mesmo formulário: devolve o pagamento já gravado
            // sem lançar de novo (índice único é a trava final).
            if ($idempotencyKey !== null) {
                $dupStmt = $pdo->prepare('SELECT id, contract_id FROM payments WHERE idempotency_key = ?' . self::lockClause());
                $dupStmt->execute([$idempotencyKey]);
                $existing = $dupStmt->fetch();
                if ($existing) {
                    if ((int) $existing['contract_id'] !== $contractId) {
                        return ['ok' => false, 'error' => 'Este formulário já foi enviado para outro contrato. Recarregue a página e tente novamente.'];
                    }
                    return ['ok' => true, 'payment_id' => (int) $existing['id'], 'duplicate' => true];
                }
            }

            if ($installmentId !== null) {
                $instStmt = $pdo->prepare('SELECT id FROM installments WHERE id = ? AND contract_id = ?' . self::lockClause());
                $instStmt->execute([$installmentId, $contractId]);
                if (!$instStmt->fetch()) {
                    return ['ok' => false, 'error' => 'A parcela informada não pertence a este contrato.'];
                }
            }

            $pendingCents = self::toCents($contract['contracted_amount'])
                - Payment::sumCentsByContract($contractId);
            if ($amountCents > $pendingCents) {
                return [
                    'ok' => false,
                    'error' => 'Valor informado (' . money(self::fromCents($amountCents))
                        . ') excede o saldo pendente (' . money(self::fromCents(max(0, $pendingCents))) . ').',
                ];
            }

            $paymentId = self::applyPaymentInternal($contractId, $amountCents, $paymentDate, $paymentMethod, $installmentId, $notes, $idempotencyKey);
            return ['ok' => true, 'payment_id' => $paymentId];
        });
    }

    /**
     * Grava o pagamento e distribui o valor entre as parcelas abertas.
     * Deve ser chamado dentro de withTransaction(), com o contrato já
     * travado/validado pelo chamador.
     */
    private static function applyPaymentInternal(
        int $contractId,
        int $amountCents,
        string $paymentDate,
        string $paymentMethod,
        ?int $installmentId,
        string $notes,
        ?string $idempotencyKey = null
    ): int {
        $pdo = Database::pdo();

        $cStmt = $pdo->prepare('SELECT contracted_amount, status FROM revenue_contracts WHERE id = ?' . self::lockClause());
        $cStmt->execute([$contractId]);
        $contract = $cStmt->fetch();
        if (!$contract) {
            throw new \InvalidArgumentException('Contrato financeiro não encontrado.');
        }
        if ($contract['status'] === 'cancelled') {
            throw new \InvalidArgumentException('Não é possível registrar pagamento em contrato cancelado.');
        }
        $contractedCents = self::toCents($contract['contracted_amount']);

        $instStmt = $pdo->prepare('SELECT * FROM installments WHERE contract_id = ? ORDER BY installment_number ASC' . self::lockClause());
        $instStmt->execute([$contractId]);
        $installments = $instStmt->fetchAll();

        if ($installmentId !== null) {
            $belongs = false;
            foreach ($installments as $inst) {
                if ((int) $inst['id'] === $installmentId) {
                    $belongs = true;
                    break;
                }
            }
            if (!$belongs) {
                throw new \InvalidArgumentException('A parcela informada não pertence a este contrato.');
            }
        }

        $targetInstallmentId = $installmentId;
        if ($targetInstallmentId === null) {
            foreach ($installments as $inst) {
                if (self::toCents($inst['amount_due']) - self::toCents($inst['amount_paid']) > 0) {
                    $targetInstallmentId = (int) $inst['id'];
                    break;
                }
            }
        }

        $paymentId = Payment::create(
            $contractId,
            $targetInstallmentId,
            self::fromCents($amountCents),
            $paymentDate,
            $paymentMethod,
            $notes,
            $idempotencyKey
        );

        // Distribui em centavos, começando pela parcela escolhida (se
        // houver) e seguindo a ordem das demais parcelas abertas.
        $ordered = $installments;
        if ($targetInstallmentId !== null) {
            usort($ordered, static function ($a, $b) use ($targetInstallmentId) {
                if ((int) $a['id'] === $targetInstallmentId) {
                    return -1;
                }
                if ((int) $b['id'] === $targetInstallmentId) {
                    return 1;
                }
                return (int) $a['installment_number'] <=> (int) $b['installment_number'];
            });
        }

        $remainingCents = $amountCents;
        $updInst = $pdo->prepare(
            'UPDATE installments SET amount_paid = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND contract_id = ?'
        );
        foreach ($ordered as $inst) {
            if ($remainingCents <= 0) {
                break;
            }
            $dueCents = self::toCents($inst['amount_due']);
            $paidCents = self::toCents($inst['amount_paid']);
            $openCents = $dueCents - $paidCents;
            if ($openCents <= 0) {
                continue;
            }
            $applyCents = min($remainingCents, $openCents);
            $newPaidCents = $paidCents + $applyCents;
            $updInst->execute([
                self::fromCents($newPaidCents),
                $newPaidCents >= $dueCents ? 'paid' : 'partial',
                (int) $inst['id'],
                $contractId,
            ]);
            $remainingCents -= $applyCents;
        }

        // Status do contrato pelo total efetivamente recebido, em centavos.
        $receivedCents = Payment::sumCentsByContract($contractId);
        $cStatus = 'open';
        if ($receivedCents >= $contractedCents) {
            $cStatus = 'paid';
        } elseif ($receivedCents > 0) {
            $cStatus = 'partial';
        }
        $pdo->prepare('UPDATE revenue_contracts SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$cStatus, $contractId]);

        return $paymentId;
    }

    public static function cashClosing(string $startDate, string $endDate, ?string $paymentMethod = null, ?int $expenseCategoryId = null): array
    {
        $pdo = Database::pdo();
        $inflowCents = array_fill_keys(self::PAYMENT_METHODS, 0);
        $outflowCents = array_fill_keys(self::PAYMENT_METHODS, 0);

        $inSql = 'SELECT payment_method, COALESCE(SUM(amount), 0) AS total
                  FROM payments
                  WHERE payment_date BETWEEN ? AND ?';
        $inParams = [$startDate, $endDate];
        if ($paymentMethod !== null && $paymentMethod !== '') {
            $inSql .= ' AND payment_method = ?';
            $inParams[] = $paymentMethod;
        }
        $inSql .= ' GROUP BY payment_method';
        $inStmt = $pdo->prepare($inSql);
        $inStmt->execute($inParams);
        foreach ($inStmt->fetchAll() as $row) {
            $inflowCents[$row['payment_method']] = self::toCents($row['total']);
        }

        // Saída paga conta na data do pagamento (paid_at), com
        // expense_date apenas como reserva de registros antigos.
        $outSql = "SELECT payment_method, COALESCE(SUM(amount), 0) AS total
                   FROM expenses
                   WHERE status = 'paid' AND COALESCE(paid_at, expense_date) BETWEEN ? AND ?";
        $outParams = [$startDate, $endDate];
        if ($paymentMethod !== null && $paymentMethod !== '') {
            $outSql .= ' AND payment_method = ?';
            $outParams[] = $paymentMethod;
        }
        if ($expenseCategoryId !== null && $expenseCategoryId > 0) {
            $outSql .= ' AND category_id = ?';
            $outParams[] = $expenseCategoryId;
        }
        $outSql .= ' GROUP BY payment_method';
        $outStmt = $pdo->prepare($outSql);
        $outStmt->execute($outParams);
        foreach ($outStmt->fetchAll() as $row) {
            $outflowCents[$row['payment_method']] = self::toCents($row['total']);
        }

        $totalInCents = array_sum($inflowCents);
        $totalOutCents = array_sum($outflowCents);

        return [
            'inflows_by_method' => array_map(static fn (int $c): float => self::fromCents($c), $inflowCents),
            'outflows_by_method' => array_map(static fn (int $c): float => self::fromCents($c), $outflowCents),
            'total_in' => self::fromCents($totalInCents),
            'total_out' => self::fromCents($totalOutCents),
            'net_balance' => self::fromCents($totalInCents - $totalOutCents),
            'total_in_cents' => $totalInCents,
            'total_out_cents' => $totalOutCents,
            'net_balance_cents' => $totalInCents - $totalOutCents,
        ];
    }

    public static function movements(array $filters = [], int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $payments = Payment::recent($filters, $limit);
        // Expense::all filtra pela data efetiva (paid_at da despesa paga),
        // a mesma data exibida aqui e usada no fechamento de caixa.
        $expenses = Expense::all(array_merge($filters, ['status' => 'paid']), $limit);

        $items = [];
        foreach ($payments as $p) {
            $items[] = [
                'date' => $p['payment_date'],
                'type' => 'inflow',
                'category' => $p['category_name'],
                'description' => $p['contract_description'] . ' — ' . $p['patient_name'],
                'payment_method' => $p['payment_method'],
                'amount' => self::fromCents(self::toCents($p['amount'])),
                'notes' => $p['notes'],
            ];
        }
        foreach ($expenses as $ex) {
            $items[] = [
                'date' => $ex['effective_date'] ?? ($ex['paid_at'] ?: $ex['expense_date']),
                'type' => 'outflow',
                'category' => $ex['category_name'],
                'description' => $ex['description'],
                'payment_method' => $ex['payment_method'],
                'amount' => self::fromCents(self::toCents($ex['amount'])),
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

        // Despesas do período pela data efetiva: paga entra por paid_at,
        // pendente por expense_date (ver Expense::all). Assim
        // expenses_paid bate com as saídas do fechamento de caixa.
        $expenses = Expense::all([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'category_id' => $categoryId,
            'payment_method' => $paymentMethod,
        ]);

        $totalContractedCents = 0;
        foreach ($contracts as $c) {
            if ($c['status'] !== 'cancelled') {
                $totalContractedCents += self::toCents($c['contracted_amount']);
            }
        }

        // Total recebido somado no banco, sem o limite da listagem.
        $totalReceivedCents = Payment::totalCentsByFilters([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'payment_method' => $paymentMethod,
        ]);

        $expensesPaidCents = 0;
        $expensesPendingCents = 0;
        foreach ($expenses as $e) {
            if ($e['status'] === 'paid') {
                $expensesPaidCents += self::toCents($e['amount']);
            } else {
                $expensesPendingCents += self::toCents($e['amount']);
            }
        }

        // Carteira a receber global, em centavos.
        $receivablesRow = $pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status != 'cancelled' THEN contracted_amount ELSE 0 END), 0) AS total_c,
                COALESCE((SELECT SUM(pay.amount) FROM payments pay INNER JOIN revenue_contracts rc2 ON rc2.id = pay.contract_id WHERE rc2.status != 'cancelled'), 0) AS total_p
             FROM revenue_contracts"
        )->fetch();
        $totalReceivableCents = max(0, self::toCents($receivablesRow['total_c']) - self::toCents($receivablesRow['total_p']));

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_contracted' => self::fromCents($totalContractedCents),
            'total_received' => self::fromCents($totalReceivedCents),
            'expenses_paid' => self::fromCents($expensesPaidCents),
            'expenses_pending' => self::fromCents($expensesPendingCents),
            'net_cash_result' => self::fromCents($totalReceivedCents - $expensesPaidCents),
            'total_receivable_portfolio' => self::fromCents($totalReceivableCents),
            // Fechamento com os mesmos filtros do relatório, para o
            // detalhamento por forma de pagamento bater com os KPIs.
            'cash_closing' => self::cashClosing($startDate, $endDate, $paymentMethod, $categoryId),
            'contracts' => $contracts,
            'payments' => $payments,
            'expenses' => $expenses,
        ];
    }
}
