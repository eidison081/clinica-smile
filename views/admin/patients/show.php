<div style="margin-bottom:1.25rem;">
    <a href="<?= url('/admin/pacientes') ?>" class="btn btn-ghost btn-sm">&larr; Voltar para Pacientes</a>
</div>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Contato &amp; Nascimento</div>
        <div style="font-size:0.95rem;"><?= e($patient['phone']) ?></div>
        <div style="font-size:0.84rem;color:var(--ink-muted);"><?= e($patient['email']) ?></div>
        <div class="kpi-foot">Nasc.: <?= format_date($patient['birth_date']) ?> · <span class="badge badge-<?= e($patient['status']) ?>"><?= status_label($patient['status']) ?></span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Valor Contratado</div>
        <div class="kpi-value tabular-nums"><?= money($totalContracted) ?></div>
        <div class="kpi-foot"><?= count($contracts) ?> contrato(s) registrado(s)</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Recebido</div>
        <div class="kpi-value is-success tabular-nums"><?= money($totalReceived) ?></div>
        <div class="kpi-foot">Efetivamente pago até hoje</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Saldo Pendente</div>
        <div class="kpi-value is-gold tabular-nums"><?= money($pendingBalance) ?></div>
        <div class="kpi-foot">A receber deste paciente</div>
    </div>
</section>

<?php if (!empty($patient['notes'])): ?>
<div class="panel" style="padding:1.1rem 1.4rem;">
    <strong style="font-size:0.75rem;letter-spacing:0.12em;text-transform:uppercase;color:var(--accent-champagne);">Observações Administrativas:</strong>
    <span style="margin-left:0.6rem;color:var(--ink-muted);"><?= e($patient['notes']) ?></span>
</div>
<?php endif; ?>

<section class="panel">
    <div class="panel-header">
        <h2 class="panel-title">Histórico de Agendamentos</h2>
        <a href="<?= url('/admin/agenda') ?>" class="btn btn-outline btn-sm">Ir para Agenda</a>
    </div>
    <?php if (empty($appointments)): ?>
        <div class="empty-state">Nenhum agendamento registrado para este paciente.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Horário</th>
                        <th>Procedimento</th>
                        <th>Profissional</th>
                        <th>Origem</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($appointments as $ap): ?>
                        <tr>
                            <td class="tabular-nums"><?= format_date($ap['appointment_date']) ?></td>
                            <td class="tabular-nums"><?= e($ap['start_time']) ?> – <?= e($ap['end_time']) ?></td>
                            <td><?= e($ap['procedure_name']) ?></td>
                            <td><?= e($ap['professional_name']) ?></td>
                            <td><?= $ap['source'] === 'website' ? 'Site' : 'Painel' ?></td>
                            <td><span class="badge badge-<?= e($ap['status']) ?>"><?= status_label($ap['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-header">
        <h2 class="panel-title">Histórico Financeiro</h2>
        <a href="<?= url('/admin/financeiro') ?>" class="btn btn-outline btn-sm">Gerenciar no Financeiro</a>
    </div>
    <?php if (empty($contracts)): ?>
        <div class="empty-state">Nenhum contrato financeiro vinculado.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Descrição</th>
                        <th>Contratado</th>
                        <th>Recebido</th>
                        <th>Saldo Pendente</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contracts as $c): ?>
                        <tr>
                            <td class="tabular-nums"><?= format_date($c['contract_date']) ?></td>
                            <td><?= e($c['description']) ?></td>
                            <td class="tabular-nums"><?= money($c['contracted_amount']) ?></td>
                            <td class="tabular-nums" style="color:var(--status-success);"><?= money($c['total_received']) ?></td>
                            <td class="tabular-nums" style="color:var(--accent-champagne);"><?= money($c['pending_balance']) ?></td>
                            <td><span class="badge badge-<?= e($c['status']) ?>"><?= status_label($c['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
