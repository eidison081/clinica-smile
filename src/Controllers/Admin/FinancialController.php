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
    public function index(Request $request): Response
    {
        $startDate = (string) $request->query('start_date', date('Y-m-01'));
        $endDate = (string) $request->query('end_date', date('Y-m-t'));
        $statusFilter = (string) $request->query('status', '');
        $q = (string) $request->query('q', '');

        $contracts = RevenueContract::allWithTotals([
            'status' => $statusFilter ?: null,
            'q' => $q ?: null,
        ]);
        $expenses = Expense::all();
        $cashClosing = FinancialService::cashClosing($startDate, $endDate);
        $movements = FinancialService::movements(['start_date' => $startDate, 'end_date' => $endDate], 30);

        $totalContractedAll = 0.0;
        $totalReceivedAll = 0.0;
        $totalPendingAll = 0.0;
        foreach ($contracts as $c) {
            if ($c['status'] !== 'cancelled') {
                $totalContractedAll += (float) $c['contracted_amount'];
                $totalReceivedAll += (float) $c['total_received'];
                $totalPendingAll += (float) $c['pending_balance'];
            }
        }

        $totalPayable = 0.0;
        foreach ($expenses as $ex) {
            if ($ex['status'] === 'pending') {
                $totalPayable += (float) $ex['amount'];
            }
        }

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

        if (!empty($data['initial_payment']) && (float) $data['initial_payment'] > (float) ($data['contracted_amount'] ?? 0)) {
            $v->addError('initial_payment', 'O pagamento inicial não pode superar o valor contratado.');
        }

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/financeiro');
        }

        FinancialService::createContract($data);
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

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/financeiro');
        }

        $res = FinancialService::recordPayment(
            $contractId,
            (float) $data['amount'],
            (string) $data['payment_date'],
            (string) $data['payment_method'],
            !empty($data['installment_id']) ? (int) $data['installment_id'] : null,
            (string) ($data['notes'] ?? '')
        );

        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/financeiro');
        }

        Session::flash('success', 'Pagamento registrado! Saldo do contrato e caixa atualizados.');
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
            ->inArray('status', $data['status'] ?? 'paid', ['paid', 'pending'], 'Situação');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/financeiro');
        }

        Expense::create($data);
        Session::flash('success', 'Despesa registrada no módulo financeiro.');
        return Response::redirect('/admin/financeiro');
    }

    public function payExpense(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        Expense::markPaid($id, date('Y-m-d'));
        Session::flash('success', 'Conta a pagar marcada como paga.');
        return Response::redirect('/admin/financeiro');
    }

    public function destroyExpense(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        Expense::delete($id);
        Session::flash('success', 'Registro de despesa excluído.');
        return Response::redirect('/admin/financeiro');
    }

    public function reports(Request $request): Response
    {
        $startDate = (string) $request->query('start_date', date('Y-m-01'));
        $endDate = (string) $request->query('end_date', date('Y-m-t'));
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
                $lines[] = sprintf(
                    "Saida (%s);%s;%s;%s;%s;-%.2f",
                    status_label($e['status']),
                    $e['expense_date'],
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
