<?php
$rep = $report;
$cc = $rep['cash_closing'];
$exportQuery = http_build_query([
    'start_date' => $rep['start_date'],
    'end_date' => $rep['end_date'],
    'category_id' => $categoryId,
    'payment_method' => $paymentMethod,
    'export' => 'csv',
]);
?>

<div class="panel" style="padding:1rem 1.4rem;">
    <form method="GET" action="<?= url('/admin/financeiro/relatorios') ?>" class="toolbar-form" style="justify-content:space-between;">
        <div style="display:flex;flex-wrap:wrap;gap:0.6rem;align-items:center;">
            <input type="date" name="start_date" value="<?= e($rep['start_date']) ?>" class="input-sm">
            <span style="color:var(--ink-muted);font-size:0.82rem;">até</span>
            <input type="date" name="end_date" value="<?= e($rep['end_date']) ?>" class="input-sm">
            <select name="payment_method" class="input-sm">
                <option value="">Todas as formas</option>
                <option value="pix" <?= $paymentMethod === 'pix' ? 'selected' : '' ?>>Pix</option>
                <option value="cash" <?= $paymentMethod === 'cash' ? 'selected' : '' ?>>Dinheiro</option>
                <option value="card" <?= $paymentMethod === 'card' ? 'selected' : '' ?>>Cartão</option>
                <option value="transfer" <?= $paymentMethod === 'transfer' ? 'selected' : '' ?>>Transferência</option>
            </select>
            <select name="category_id" class="input-sm">
                <option value="0">Todas categorias de despesa</option>
                <?php foreach ($expenseCategories as $ec): ?>
                    <option value="<?= (int) $ec['id'] ?>" <?= $categoryId === (int) $ec['id'] ? 'selected' : '' ?>><?= e($ec['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Gerar Relatório</button>
        </div>

        <div style="display:flex;gap:0.5rem;">
            <a href="<?= url('/admin/financeiro/relatorios') . '?' . e($exportQuery) ?>" class="btn btn-outline btn-sm">Exportar CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-ghost btn-sm">Imprimir</button>
        </div>
    </form>
</div>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Contratado no Período</div>
        <div class="kpi-value tabular-nums"><?= money($rep['total_contracted']) ?></div>
        <div class="kpi-foot">Volume de novos contratos</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Efetivamente Recebido</div>
        <div class="kpi-value is-success tabular-nums"><?= money($rep['total_received']) ?></div>
        <div class="kpi-foot">Entradas liquidadas no período</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Despesas Pagas</div>
        <div class="kpi-value is-danger tabular-nums"><?= money($rep['expenses_paid']) ?></div>
        <div class="kpi-foot">Pendentes no período: <?= money($rep['expenses_pending']) ?></div>
    </div>
    <div class="kpi-card" style="border-color:var(--border-gold);">
        <div class="kpi-label">Resultado Líquido de Caixa</div>
        <div class="kpi-value is-gold tabular-nums"><?= money($rep['net_cash_result']) ?></div>
        <div class="kpi-foot">Carteira a receber total: <?= money($rep['total_receivable_portfolio']) ?></div>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <h2 class="panel-title">Detalhamento por Forma de Pagamento</h2>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Forma de Pagamento</th>
                    <th>Entradas Recebidas</th>
                    <th>Saídas Pagas</th>
                    <th>Saldo Líquido</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (['pix', 'cash', 'card', 'transfer'] as $m):
                    $in = $cc['inflows_by_method'][$m] ?? 0;
                    $out = $cc['outflows_by_method'][$m] ?? 0;
                ?>
                    <tr>
                        <td><strong><?= payment_method_label($m) ?></strong></td>
                        <td class="tabular-nums" style="color:var(--status-success);"><?= money($in) ?></td>
                        <td class="tabular-nums" style="color:var(--status-danger);"><?= money($out) ?></td>
                        <td class="tabular-nums" style="color:var(--accent-champagne);font-weight:600;"><?= money($in - $out) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="admin-grid-2">
    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Recebimentos no Período (<?= count($rep['payments']) ?>)</h2>
        </div>
        <?php if (empty($rep['payments'])): ?>
            <div class="empty-state">Sem recebimentos neste período.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Paciente / Contrato</th>
                            <th>Forma</th>
                            <th>Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rep['payments'] as $p): ?>
                            <tr>
                                <td class="tabular-nums"><?= format_date($p['payment_date']) ?></td>
                                <td>
                                    <strong><?= e($p['patient_name']) ?></strong>
                                    <div style="font-size:0.76rem;color:var(--ink-muted);"><?= e($p['contract_description']) ?></div>
                                </td>
                                <td><?= payment_method_label($p['payment_method']) ?></td>
                                <td class="tabular-nums" style="color:var(--status-success);"><?= money($p['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Despesas no Período (<?= count($rep['expenses']) ?>)</h2>
        </div>
        <?php if (empty($rep['expenses'])): ?>
            <div class="empty-state">Sem despesas neste período.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Descrição</th>
                            <th>Status</th>
                            <th>Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rep['expenses'] as $ex): ?>
                            <tr>
                                <td class="tabular-nums"><?= format_date($ex['effective_date'] ?? $ex['expense_date']) ?></td>
                                <td>
                                    <strong><?= e($ex['description']) ?></strong>
                                    <div style="font-size:0.76rem;color:var(--ink-muted);"><?= e($ex['category_name']) ?> · <?= payment_method_label($ex['payment_method']) ?></div>
                                </td>
                                <td><span class="badge badge-<?= e($ex['status']) ?>"><?= status_label($ex['status']) ?></span></td>
                                <td class="tabular-nums" style="color:var(--status-danger);"><?= money($ex['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
