<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\AppointmentRequest;
use App\Models\Expense;
use App\Models\FinancialCategory;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\RevenueContract;
use App\Services\FinancialService;

final class FinancialController
{
    /** Data de filtro válida (Y-m-d real) ou o padrão do mês atual. */
    private static function filterDate(mixed $value, string $default): string
    {
        $value = (string) ($value ?? '');
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value ? $value : $default;
    }

    public function index(Request $request): Response
    {
        $startDate = self::filterDate($request->query('start_date', date('Y-m-01')), date('Y-m-01'));
        $endDate = self::filterDate($request->query('end_date', date('Y-m-t')), date('Y-m-t'));
        $statusFilter = (string) $request->query('status', '');
        $q = (string) $request->query('q', '');

        $contracts = RevenueContract::allWithTotals([
            'status' => $statusFilter ?: null,
            'q' => $q ?: null,
        ]);
        $expenses = Expense::all();
        $cashClosing = FinancialService::cashClosing($startDate, $endDate);
        $movements = FinancialService::movements(['start_date' => $startDate, 'end_date' => $endDate], 30);

        // Resumo somado em centavos, sem deriva de float.
        $totalContractedCents = 0;
        $totalReceivedCents = 0;
        $totalPendingCents = 0;
        foreach ($contracts as $c) {
            if ($c['status'] !== 'cancelled') {
                $totalContractedCents += FinancialService::toCents($c['contracted_amount']);
                $totalReceivedCents += FinancialService::toCents($c['total_received']);
                $totalPendingCents += FinancialService::toCents($c['pending_balance']);
            }
        }
        $totalContractedAll = FinancialService::fromCents($totalContractedCents);
        $totalReceivedAll = FinancialService::fromCents($totalReceivedCents);
        $totalPendingAll = FinancialService::fromCents($totalPendingCents);

        $totalPayableCents = 0;
        foreach ($expenses as $ex) {
            if ($ex['status'] === 'pending') {
                $totalPayableCents += FinancialService::toCents($ex['amount']);
            }
        }
        $totalPayable = FinancialService::fromCents($totalPayableCents);

        return Response::html(View::render('admin/financial/index', [
            'title' => 'Financeiro — Smile Management',
            'pageTitle' => 'Gestão Financeira',
            'pageSubtitle' => 'Contratos, recebimentos parciais, despesas e fechamento de caixa',
            'activeAdmin' => 'financial',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'statusFilter' => $statusFilter,
            'q' => $q,
            'contracts' => $contracts,
            'expenses' => $expenses,
            'cashClosing' => $cashClosing,
            'movements' => $movements,
            'summary' => [
                'contracted' => $totalContractedAll,
                'received' => $totalReceivedAll,
                'receivable' => $totalPendingAll,
                'payable' => $totalPayable,
            ],
            'patients' => Patient::allActive(),
            'procedures' => Procedure::all(['status' => 'active']),
            'revenueCategories' => FinancialCategory::byType('revenue'),
            'expenseCategories' => FinancialCategory::byType('expense'),
        ], 'admin'));
    }

    public function storeContract(Request $request): Response
    {
        $data = $request->all();
        $v = (new Validator())
            ->required('patient_id', $data['patient_id'] ?? '', 'Paciente')
            ->required('category_id', $data['category_id'] ?? '', 'Categoria')
            ->required('description', $data['description'] ?? '', 'Descrição')
            ->positiveNumber('contracted_amount', $data['contracted_amount'] ?? '', 'Valor contratado')
            ->positiveNumber('installments_count', $data['installments_count'] ?? '1', 'Parcelas')
            ->inArray('payment_method_planned', $data['payment_method_planned'] ?? 'pix', ['pix', 'cash', 'card', 'transfer'], 'Forma de pagamento')
            ->date('contract_date', $data['contract_date'] ?? date('Y-m-d'), 'Data do contrato');

        $installmentsCount = filter_var($data['installments_count'] ?? 1, FILTER_VALIDATE_INT);
        if ($installmentsCount === false || $installmentsCount < 1 || $installmentsCount > 24) {
            $v->addError('installments_count', 'Parcelas deve ser um número inteiro entre 1 e 24.');
        }
        if (isset($data['initial_payment']) && $data['initial_payment'] !== '') {
            if (!is_numeric($data['initial_payment']) || (float) $data['initial_payment'] < 0) {
                $v->addError('initial_payment', 'O pagamento inicial não pode ser negativo.');
            } elseif (FinancialService::toCents($data['initial_payment']) > FinancialService::toCents($data['contracted_amount'] ?? 0)) {
                $v->addError('initial_payment', 'O pagamento inicial não pode superar o valor contratado.');
            }
        }
        if (FinancialService::toCents($data['contracted_amount'] ?? 0) <= 0) {
            $v->addError('contracted_amount', 'Valor contratado deve ser de pelo menos R$ 0,01.');
        }

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/financeiro');
        }

        try {
            FinancialService::createContract($data);
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            return Response::redirect('/admin/financeiro');
        } catch (\Throwable) {
            Session::flash('error', 'Não foi possível lançar o contrato. Confira paciente, categoria e vínculos informados.');
            return Response::redirect('/admin/financeiro');
        }
        Session::flash('success', 'Receita contratada lançada com parcelamento calculado.');
        return Response::redirect('/admin/financeiro');
    }

    public function storePayment(Request $request, array $params): Response
    {
        $contractId = (int) ($params['id'] ?? 0);
        $data = $request->all();

        $v = (new Validator())
            ->positiveNumber('amount', $data['amount'] ?? '', 'Valor recebido')
            ->required('payment_date', $data['payment_date'] ?? date('Y-m-d'), 'Data do pagamento')
            ->date('payment_date', $data['payment_date'] ?? date('Y-m-d'))
            ->inArray('payment_method', $data['payment_method'] ?? '', ['pix', 'cash', 'card', 'transfer'], 'Forma de pagamento');

        if (FinancialService::toCents($data['amount'] ?? 0) <= 0) {
            $v->addError('amount', 'Valor recebido deve ser de pelo menos R$ 0,01.');
        }
        $installmentId = null;
        if (!empty($data['installment_id'])) {
            $parsed = filter_var($data['installment_id'], FILTER_VALIDATE_INT);
            if ($parsed === false || $parsed <= 0) {
                $v->addError('installment_id', 'A parcela informada não pertence a este contrato.');
            } else {
                $installmentId = $parsed;
            }
        }

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/financeiro');
        }

        try {
            $res = FinancialService::recordPayment(
                $contractId,
                (float) $data['amount'],
                (string) $data['payment_date'],
                (string) $data['payment_method'],
                $installmentId,
                (string) ($data['notes'] ?? ''),
                isset($data['idempotency_key']) && (string) $data['idempotency_key'] !== ''
                    ? (string) $data['idempotency_key'] : null
            );
        } catch (\Throwable) {
            Session::flash('error', 'Não foi possível registrar o pagamento. Tente novamente.');
            return Response::redirect('/admin/financeiro');
        }

        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/financeiro');
        }

        Session::flash('success', !empty($res['duplicate'])
            ? 'Este pagamento já havia sido registrado; nenhum valor foi duplicado.'
            : 'Pagamento registrado! Saldo do contrato e caixa atualizados.');
        return Response::redirect('/admin/financeiro');
    }

    public function storeExpense(Request $request): Response
    {
        $data = $request->all();
        $v = (new Validator())
            ->required('category_id', $data['category_id'] ?? '', 'Categoria')
            ->required('description', $data['description'] ?? '', 'Descrição')
            ->required('expense_date', $data['expense_date'] ?? '', 'Data')
            ->date('expense_date', $data['expense_date'] ?? '')
            ->positiveNumber('amount', $data['amount'] ?? '', 'Valor')
            ->inArray('payment_method', $data['payment_method'] ?? '', ['pix', 'cash', 'card', 'transfer'], 'Forma de pagamento')
            ->inArray('status', $data['status'] ?? 'paid', ['paid', 'pending'], 'Situação')
            ->date('due_date', $data['due_date'] ?? '', 'Vencimento')
            ->date('paid_at', $data['paid_at'] ?? '', 'Data do pagamento');

        if (FinancialService::toCents($data['amount'] ?? 0) <= 0) {
            $v->addError('amount', 'Valor deve ser de pelo menos R$ 0,01.');
        }

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/financeiro');
        }

        try {
            Expense::create($data);
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            return Response::redirect('/admin/financeiro');
        } catch (\Throwable) {
            Session::flash('error', 'Não foi possível registrar a despesa. Confira a categoria informada.');
            return Response::redirect('/admin/financeiro');
        }
        Session::flash('success', 'Despesa registrada no módulo financeiro.');
        return Response::redirect('/admin/financeiro');
    }

    public function payExpense(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $expense = Expense::find($id);
        if (!$expense) {
            Session::flash('error', 'Despesa não encontrada. Ela pode já ter sido excluída.');
            return Response::redirect('/admin/financeiro');
        }
        if ($expense['status'] === 'paid') {
            Session::flash('error', 'Esta despesa já estava paga; a data de pagamento original foi mantida.');
            return Response::redirect('/admin/financeiro');
        }
        $paidAt = self::filterDate($request->input('paid_at', date('Y-m-d')), date('Y-m-d'));
        if (!Expense::markPaid($id, $paidAt)) {
            // Mudou entre a leitura e a gravação: relê para o erro certo.
            Session::flash('error', Expense::find($id)
                ? 'Esta despesa já estava paga; a data de pagamento original foi mantida.'
                : 'Despesa não encontrada. Ela pode já ter sido excluída.');
            return Response::redirect('/admin/financeiro');
        }
        Session::flash('success', 'Conta a pagar marcada como paga.');
        return Response::redirect('/admin/financeiro');
    }

    public function destroyExpense(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (!Expense::delete($id)) {
            Session::flash('error', 'Despesa não encontrada. Ela pode já ter sido excluída.');
            return Response::redirect('/admin/financeiro');
        }
        Session::flash('success', 'Registro de despesa excluído.');
        return Response::redirect('/admin/financeiro');
    }

    public function reports(Request $request): Response
    {
        $startDate = self::filterDate($request->query('start_date', date('Y-m-01')), date('Y-m-01'));
        $endDate = self::filterDate($request->query('end_date', date('Y-m-t')), date('Y-m-t'));
        $categoryId = (int) $request->query('category_id', 0);
        $paymentMethod = (string) $request->query('payment_method', '');

        $report = FinancialService::reportData(
            $startDate,
            $endDate,
            $categoryId > 0 ? $categoryId : null,
            $paymentMethod ?: null
        );

        if ($request->query('export') === 'csv') {
            $lines = ["Tipo;Data;Descrição;Categoria;Forma de Pagamento;Valor (R$)"];
            foreach ($report['payments'] as $p) {
                $lines[] = sprintf(
                    "Entrada;%s;%s;%s;%s;%.2f",
                    $p['payment_date'],
                    str_replace(';', ',', $p['contract_description'] . ' - ' . $p['patient_name']),
                    str_replace(';', ',', $p['category_name']),
                    payment_method_label($p['payment_method']),
                    (float) $p['amount']
                );
            }
            foreach ($report['expenses'] as $e) {
                // Mesma data efetiva do filtro/totais: paga por paid_at,
                // pendente por expense_date.
                $lines[] = sprintf(
                    "Saida (%s);%s;%s;%s;%s;-%.2f",
                    status_label($e['status']),
                    $e['effective_date'] ?? ($e['status'] === 'paid' ? ($e['paid_at'] ?: $e['expense_date']) : $e['expense_date']),
                    str_replace(';', ',', $e['description']),
                    str_replace(';', ',', $e['category_name']),
                    payment_method_label($e['payment_method']),
                    (float) $e['amount']
                );
            }
            return Response::csv("clinica-smile-relatorio-{$startDate}-a-{$endDate}.csv", implode("\n", $lines));
        }

        return Response::html(View::render('admin/financial/reports', [
            'title' => 'Relatórios Financeiros — Smile Management',
            'pageTitle' => 'Relatórios Financeiros',
            'pageSubtitle' => 'Fechamento analítico por período, forma de pagamento e fluxo de caixa',
            'activeAdmin' => 'reports',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'report' => $report,
            'categoryId' => $categoryId,
            'paymentMethod' => $paymentMethod,
            'expenseCategories' => FinancialCategory::byType('expense'),
        ], 'admin'));
    }
}
