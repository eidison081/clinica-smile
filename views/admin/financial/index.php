<div class="cash-explainer"><div><strong>1 · Valor total</strong><span>Quanto vale o procedimento contratado.</span></div><div><strong>2 · Sinal / já pago</strong><span>Quanto o paciente já pagou (entrada e parcelas).</span></div><div><strong>3 · Falta</strong><span>Saldo restante até quitar. Status: Pendente, Sinal pago ou Quitado.</span></div></div>
<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Valor total dos procedimentos</div>
        <div class="kpi-value tabular-nums"><?= money($summary['contracted']) ?></div>
        <div class="kpi-foot">Soma dos contratos ativos</div>
    </div>
    <div class="kpi-card" style="border-color:var(--border-gold);">
        <div class="kpi-label">Sinais e pagamentos recebidos</div>
        <div class="kpi-value is-success tabular-nums"><?= money($summary['received']) ?></div>
        <div class="kpi-foot">Dinheiro que já entrou no caixa</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Falta receber</div>
        <div class="kpi-value is-gold tabular-nums"><?= money($summary['receivable']) ?></div>
        <div class="kpi-foot">Total menos o que já foi pago</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Contas a Pagar (Em Aberto)</div>
        <div class="kpi-value is-danger tabular-nums"><?= money($summary['payable']) ?></div>
        <div class="kpi-foot">Despesas pendentes de quitação</div>
    </div>
</section>

<!-- Contratos & Pagamentos Parciais -->
<section class="panel">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Receitas &amp; Contas a Receber</h2>
            <p style="margin:0.2rem 0 0;font-size:0.82rem;color:var(--ink-muted);">Regra de ouro: valor contratado, total recebido e saldo pendente são calculados separadamente</p>
        </div>
        <div style="display:flex;gap:0.6rem;flex-wrap:wrap;">
            <form method="GET" action="<?= url('/admin/financeiro') ?>" class="toolbar-form">
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Paciente ou descrição..." class="input-sm">
                <select name="status" class="input-sm">
                    <option value="">Todos os status</option>
                    <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>>Pendente</option>
                    <option value="partial" <?= $statusFilter === 'partial' ? 'selected' : '' ?>>Sinal pago</option>
                    <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Quitado</option>
                </select>
                <button type="submit" class="btn btn-outline btn-sm">Filtrar</button>
            </form>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-new-contract">+ Nova Receita</button>
        </div>
    </div>

    <?php if (empty($contracts)): ?>
        <div class="empty-state">Nenhum contrato financeiro encontrado.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Paciente / Descrição</th>
                        <th>Valor total</th>
                        <th>Sinal / já pago</th>
                        <th>Falta</th>
                        <th>Parcelas</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contracts as $c):
                        $pct = $c['contracted_amount'] > 0 ? min(100, round(($c['total_received'] / $c['contracted_amount']) * 100)) : 0;
                    ?>
                        <tr>
                            <td class="tabular-nums"><?= format_date($c['contract_date']) ?></td>
                            <td>
                                <a href="<?= url('/admin/pacientes/' . (int) $c['patient_id']) ?>" style="color:var(--accent-champagne);font-weight:600;">
                                    <?= e($c['patient_name']) ?>
                                </a>
                                <div style="font-size:0.8rem;color:var(--ink-muted);"><?= e($c['description']) ?></div>
                                <div style="width:140px;height:4px;background:rgba(245,240,231,0.08);border-radius:999px;margin-top:0.35rem;overflow:hidden;">
                                    <div style="width:<?= $pct ?>%;height:100%;background:var(--accent-champagne);"></div>
                                </div>
                            </td>
                            <td class="tabular-nums"><?= money($c['contracted_amount']) ?></td>
                            <td class="tabular-nums" style="color:var(--status-success);font-weight:600;"><?= money($c['total_received']) ?></td>
                            <td class="tabular-nums" style="color:var(--accent-champagne);font-weight:600;"><?= money($c['pending_balance']) ?></td>
                            <td class="tabular-nums"><?= (int) $c['installments_count'] ?>x (<?= payment_method_label($c['payment_method_planned']) ?>)</td>
                            <td><span class="badge badge-<?= e($c['status']) ?>"><?= status_label($c['status']) ?></span></td>
                            <td>
                                <?php if ($c['pending_balance'] > 0.01 && $c['status'] !== 'cancelled'): ?>
                                    <button type="button" class="btn btn-primary btn-sm"
                                        data-pay-contract
                                        data-action="<?= url('/admin/financeiro/contratos/' . (int) $c['id'] . '/pagamentos') ?>"
                                        data-title="<?= e($c['patient_name'] . ' — ' . $c['description']) ?>"
                                        data-balance="<?= number_format((float) $c['pending_balance'], 2, '.', '') ?>"
                                        data-balance-label="<?= e(money($c['pending_balance'])) ?>">
                                        Receber
                                    </button>
                                <?php else: ?>
                                    <span style="font-size:0.78rem;color:var(--ink-muted);">Quitado</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="admin-grid-2">
    <!-- Despesas & Contas a Pagar -->
    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Despesas &amp; Contas a Pagar</h2>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-new-expense">+ Nova Despesa</button>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data / Venc.</th>
                        <th>Descrição</th>
                        <th>Forma</th>
                        <th>Valor</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expenses as $ex): ?>
                        <tr>
                            <td class="tabular-nums">
                                <?= format_date($ex['expense_date']) ?>
                                <?php if ($ex['status'] === 'pending'): ?>
                                    <div style="font-size:0.72rem;color:#EAC47E;">Vence <?= format_date($ex['due_date']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($ex['description']) ?></strong>
                                <div style="font-size:0.76rem;color:var(--ink-muted);"><?= e($ex['category_name']) ?></div>
                            </td>
                            <td><?= payment_method_label($ex['payment_method']) ?></td>
                            <td class="tabular-nums" style="color:var(--status-danger);"><?= money($ex['amount']) ?></td>
                            <td><span class="badge badge-<?= e($ex['status']) ?>"><?= status_label($ex['status']) ?></span></td>
                            <td>
                                <div style="display:flex;gap:0.35rem;">
                                    <?php if ($ex['status'] === 'pending'): ?>
                                        <form method="POST" action="<?= url('/admin/financeiro/despesas/' . (int) $ex['id'] . '/pagar') ?>">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm">Pagar</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" action="<?= url('/admin/financeiro/despesas/' . (int) $ex['id'] . '/excluir') ?>" data-confirm="Excluir este lançamento de despesa?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-danger btn-sm">&times;</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Fechamento de Caixa do Mês -->
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Fechamento de Caixa</h2>
                <p style="margin:0.2rem 0 0;font-size:0.78rem;color:var(--ink-muted);"><?= format_date($startDate) ?> a <?= format_date($endDate) ?></p>
            </div>
            <a href="<?= url('/admin/financeiro/relatorios') ?>" class="btn btn-ghost btn-sm">Relatórios &rarr;</a>
        </div>

        <div style="display:flex;flex-direction:column;gap:0.75rem;">
            <?php foreach (['pix', 'cash', 'card', 'transfer'] as $method):
                $inV = $cashClosing['inflows_by_method'][$method] ?? 0;
                $outV = $cashClosing['outflows_by_method'][$method] ?? 0;
            ?>
                <div style="display:flex;justify-content:space-between;align-items:center;padding:0.75rem 0.9rem;background:#121110;border:1px solid var(--border-subtle);border-radius:var(--radius-xs);">
                    <span><?= payment_method_label($method) ?></span>
                    <span class="tabular-nums" style="font-size:0.86rem;">
                        <span style="color:var(--status-success);">+<?= money($inV) ?></span>
                        <span style="color:var(--ink-muted);margin:0 0.35rem;">/</span>
                        <span style="color:var(--status-danger);">-<?= money($outV) ?></span>
                    </span>
                </div>
            <?php endforeach; ?>

            <div style="margin-top:0.5rem;padding:1rem;background:rgba(214,192,154,0.08);border:1px solid var(--border-gold);border-radius:var(--radius-sm);display:flex;justify-content:space-between;align-items:center;">
                <strong>Saldo Líquido do Caixa</strong>
                <strong class="tabular-nums" style="font-size:1.25rem;color:var(--accent-champagne);"><?= money($cashClosing['net_balance']) ?></strong>
            </div>
        </div>

        <h3 style="font-family:var(--font-display);font-size:1.2rem;margin:1.6rem 0 0.8rem;">Últimas Movimentações Efetivas</h3>
        <div style="display:flex;flex-direction:column;gap:0.55rem;">
            <?php foreach (array_slice($movements, 0, 7) as $mv): ?>
                <div style="display:flex;justify-content:space-between;gap:0.75rem;font-size:0.82rem;padding-bottom:0.5rem;border-bottom:1px solid rgba(245,240,231,0.05);">
                    <div>
                        <div><?= e($mv['description']) ?></div>
                        <div style="font-size:0.72rem;color:var(--ink-muted);"><?= format_date($mv['date']) ?> · <?= payment_method_label($mv['payment_method']) ?></div>
                    </div>
                    <strong class="tabular-nums" style="color:<?= $mv['type'] === 'inflow' ? 'var(--status-success)' : 'var(--status-danger)' ?>;white-space:nowrap;">
                        <?= $mv['type'] === 'inflow' ? '+' : '-' ?><?= money($mv['amount']) ?>
                    </strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<!-- Modal Nova Receita / Contrato -->
<div id="modal-new-contract" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Lançar Receita / Contrato</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/financeiro/contratos') ?>">
            <?= csrf_field() ?>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Paciente</label>
                    <select name="patient_id" class="field-control" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($patients as $pt): ?>
                            <option value="<?= (int) $pt['id'] ?>"><?= e($pt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field-group">
                    <label>Categoria</label>
                    <select name="category_id" class="field-control" required>
                        <?php foreach ($revenueCategories as $rc): ?>
                            <option value="<?= (int) $rc['id'] ?>"><?= e($rc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="field-group">
                <label>Procedimento (opcional)</label>
                <select name="procedure_id" class="field-control">
                    <option value="">Personalizado / Outro</option>
                    <?php foreach ($procedures as $pr): ?>
                        <option value="<?= (int) $pr['id'] ?>"><?= e($pr['name']) ?> (<?= money($pr['price']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field-group">
                <label>Descrição do Tratamento / Contrato</label>
                <input type="text" name="description" class="field-control" placeholder="Ex: Lentes Dentais — Arcada Superior" required>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Valor Contratado (R$)</label>
                    <input type="number" step="0.01" min="0.01" name="contracted_amount" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Pagamento Inicial Recebido Agora (R$)</label>
                    <input type="number" step="0.01" min="0" value="0" name="initial_payment" class="field-control">
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Parcelas</label>
                    <input type="number" min="1" max="24" value="1" name="installments_count" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Forma de Pagamento</label>
                    <select name="payment_method_planned" class="field-control" required>
                        <option value="pix">Pix</option>
                        <option value="card">Cartão</option>
                        <option value="transfer">Transferência</option>
                        <option value="cash">Dinheiro</option>
                    </select>
                </div>
            </div>
            <div class="field-group">
                <label>Data do Contrato</label>
                <input type="date" name="contract_date" value="<?= date('Y-m-d') ?>" class="field-control" required>
            </div>
            <button type="submit" class="btn btn-primary">Lançar Contrato</button>
        </form>
    </div>
</div>

<!-- Modal Registrar Pagamento Parcial / Integral -->
<div id="modal-payment" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Registrar Pagamento Recebido</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <p id="pay-contract-title" style="margin:0 0 0.35rem;font-weight:600;"></p>
        <p style="margin:0 0 1.2rem;color:var(--ink-muted);font-size:0.88rem;">
            Saldo pendente atual: <strong id="pay-contract-balance" style="color:var(--accent-champagne);"></strong>
        </p>
        <form id="payment-form" method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="idempotency_key" id="pay-idempotency-key" value="">
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Valor Efetivamente Recebido (R$)</label>
                    <input id="pay-amount" type="number" step="0.01" min="0.01" name="amount" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Data do Recebimento</label>
                    <input type="date" name="payment_date" value="<?= date('Y-m-d') ?>" class="field-control" required>
                </div>
            </div>
            <div class="field-group">
                <label>Forma de Pagamento</label>
                <select name="payment_method" class="field-control" required>
                    <option value="pix">Pix</option>
                    <option value="card">Cartão</option>
                    <option value="transfer">Transferência</option>
                    <option value="cash">Dinheiro</option>
                </select>
            </div>
            <div class="field-group">
                <label>Observação (opcional)</label>
                <input type="text" name="notes" class="field-control" placeholder="Ex: Pagamento parcial referente à etapa 2">
            </div>
            <button type="submit" class="btn btn-primary">Confirmar Recebimento</button>
        </form>
    </div>
</div>

<!-- Modal Nova Despesa -->
<div id="modal-new-expense" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Registrar Despesa / Conta a Pagar</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/financeiro/despesas') ?>">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Categoria</label>
                <select name="category_id" class="field-control" required>
                    <?php foreach ($expenseCategories as $ec): ?>
                        <option value="<?= (int) $ec['id'] ?>"><?= e($ec['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field-group">
                <label>Descrição</label>
                <input type="text" name="description" class="field-control" required>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Valor (R$)</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Forma de Pagamento</label>
                    <select name="payment_method" class="field-control" required>
                        <option value="pix">Pix</option>
                        <option value="transfer">Transferência</option>
                        <option value="card">Cartão</option>
                        <option value="cash">Dinheiro</option>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Data</label>
                    <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Vencimento</label>
                    <input type="date" name="due_date" value="<?= date('Y-m-d') ?>" class="field-control">
                </div>
            </div>
            <div class="field-group">
                <label>Situação</label>
                <select name="status" class="field-control">
                    <option value="paid">Paga (já saiu do caixa)</option>
                    <option value="pending">Pendente (Conta a Pagar)</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Salvar Despesa</button>
        </form>
    </div>
</div>
