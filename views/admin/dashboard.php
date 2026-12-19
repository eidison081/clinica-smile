<?php
$ov = $overview;
// monthly_evolution vem do DashboardService: entradas = payments recebidos no mês;
// saídas = expenses com status 'paid' (paid_at, ou expense_date) no mês.
// Meses iniciais sem nenhum movimento são omitidos para o gráfico não abrir vazio;
// o mês corrente é mantido mesmo zerado.
$months = $ov['monthly_evolution'] ?? [];
while (count($months) > 1 && (float) $months[0]['received'] <= 0 && (float) $months[0]['expenses'] <= 0) {
    array_shift($months);
}
$chartInTotal = 0.0;
$chartOutTotal = 0.0;
$rawMax = 0.0;
foreach ($months as $m) {
    $chartInTotal += (float) $m['received'];
    $chartOutTotal += (float) $m['expenses'];
    $rawMax = max($rawMax, (float) $m['received'], (float) $m['expenses']);
}
// Teto "redondo" do eixo Y (ex.: maior valor 11.500 -> teto 12.000).
$maxVal = 1000.0;
if ($rawMax > 0) {
    $step = pow(10, floor(log10($rawMax))) / 5;
    $maxVal = ceil($rawMax / $step) * $step;
}
$compactMoney = static function (float $v): string {
    if (abs($v) >= 1000) {
        $mil = number_format($v / 1000, 1, ',', '.');
        return 'R$ ' . str_replace(',0', '', $mil) . ' mil';
    }
    return money($v);
};
$topProcs = $ov['top_procedures'] ?? [];
$maxProcCount = 1;
foreach ($topProcs as $tp) {
    $maxProcCount = max($maxProcCount, (int) $tp['total_count']);
}
?>

<section class="panel eval-path" aria-labelledby="eval-path-title">
    <div class="panel-header">
        <div>
            <h2 class="panel-title" id="eval-path-title">Percurso de avaliação</h2>
            <p class="panel-subtitle">Roteiro rápido pelos recursos reais do sistema, na ordem da jornada do cliente.</p>
        </div>
    </div>
    <ol class="eval-steps">
        <li><a href="<?= url('/') ?>"><span>1</span>Site público</a></li>
        <li><a href="<?= url('/agendamento') ?>"><span>2</span>Testar agendamento</a></li>
        <li><a href="<?= url('/admin/solicitacoes') ?>"><span>3</span>Solicitações recebidas</a></li>
        <li><a href="<?= url('/admin/agenda') ?>"><span>4</span>Agenda</a></li>
        <li><a href="<?= url('/admin/pacientes') ?>"><span>5</span>Pacientes</a></li>
        <li><a href="<?= url('/admin/financeiro') ?>"><span>6</span>Financeiro e caixa</a></li>
        <li><form method="POST" action="<?= url('/minha-consulta/demonstracao') ?>"><?= csrf_field() ?><button type="submit"><span>7</span>Minha Consulta · demonstração</button></form></li>
    </ol>
</section>

<div class="panel" style="padding:1rem 1.4rem;">
    <form method="GET" action="<?= url('/admin') ?>" class="toolbar-form" style="justify-content:space-between;">
        <div style="display:flex;flex-wrap:wrap;gap:0.5rem;">
            <a href="<?= url('/admin?period=month') ?>" class="btn btn-sm <?= $preset === 'month' ? 'btn-primary' : 'btn-ghost' ?>">Mês Atual</a>
            <a href="<?= url('/admin?period=30d') ?>" class="btn btn-sm <?= $preset === '30d' ? 'btn-primary' : 'btn-ghost' ?>">Janela ±30 dias</a>
            <a href="<?= url('/admin?period=year') ?>" class="btn btn-sm <?= $preset === 'year' ? 'btn-primary' : 'btn-ghost' ?>">Ano Atual</a>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:0.6rem;align-items:center;">
            <input type="hidden" name="period" value="custom">
            <input type="date" name="start_date" value="<?= e($ov['start_date']) ?>" class="input-sm" aria-label="Data inicial">
            <span style="color:var(--ink-muted);font-size:0.82rem;">até</span>
            <input type="date" name="end_date" value="<?= e($ov['end_date']) ?>" class="input-sm" aria-label="Data final">
            <button type="submit" class="btn btn-outline btn-sm">Aplicar Período</button>
        </div>
    </form>
</div>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Faturamento Contratado</div>
        <div class="kpi-value tabular-nums"><?= money($ov['contracted_period']) ?></div>
        <div class="kpi-foot">Contratos firmados no período</div>
    </div>
    <div class="kpi-card" style="border-color:var(--border-gold);">
        <div class="kpi-label">Efetivamente Recebido</div>
        <div class="kpi-value is-gold tabular-nums"><?= money($ov['received_period']) ?></div>
        <div class="kpi-foot">A receber em carteira: <strong class="tabular-nums"><?= money($ov['accounts_receivable']) ?></strong></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Despesas Pagas</div>
        <div class="kpi-value is-danger tabular-nums"><?= money($ov['expenses_paid_period']) ?></div>
        <div class="kpi-foot">A pagar em aberto: <strong class="tabular-nums"><?= money($ov['accounts_payable']) ?></strong></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Resultado Operacional</div>
        <div class="kpi-value <?= $ov['operating_result'] >= 0 ? 'is-success' : 'is-danger' ?> tabular-nums">
            <?= money($ov['operating_result']) ?>
        </div>
        <div class="kpi-foot">Recebido efetivo menos despesas pagas</div>
    </div>
</section>

<section class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Agendamentos Hoje</div>
        <div class="kpi-value tabular-nums"><?= (int) $ov['appointments_today'] ?></div>
        <div class="kpi-foot"><?= format_date(date('Y-m-d')) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Confirmadas / Pendentes</div>
        <div class="kpi-value tabular-nums"><?= (int) $ov['confirmed_count'] ?> <span style="font-size:1.1rem;color:var(--ink-muted);">/ <?= (int) $ov['pending_count'] ?></span></div>
        <div class="kpi-foot"><?= (int) $ov['pending_requests_count'] ?> solicitações vindas do site</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Cancelamentos / Novos Pacientes</div>
        <div class="kpi-value tabular-nums"><?= (int) $ov['cancelled_count'] ?> <span style="font-size:1.1rem;color:var(--ink-muted);">/ <?= (int) $ov['new_patients'] ?></span></div>
        <div class="kpi-foot">No período selecionado</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Taxa de Comparecimento</div>
        <?php if (($ov['attendance_rate'] ?? null) === null): ?>
            <div class="kpi-value is-gold">Sem dados</div>
            <div class="kpi-foot">Sem atendimentos concluídos ou ausências no período</div>
        <?php else: ?>
            <div class="kpi-value is-gold tabular-nums"><?= number_format((float) $ov['attendance_rate'], 1, ',', '.') ?>%</div>
            <div class="kpi-foot"><?= (int) $ov['completed_count'] ?> atendimentos concluídos</div>
        <?php endif; ?>
    </div>
</section>

<div class="admin-grid-2">
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Entradas × Saídas por Mês</h2>
                <p class="panel-subtitle">Caixa realizado: pagamentos recebidos × despesas pagas, mês a mês.</p>
            </div>
            <div class="chart-legend" aria-hidden="true">
                <span><span class="chart-swatch is-in"></span>Entradas · <strong class="tabular-nums"><?= money($chartInTotal) ?></strong></span>
                <span><span class="chart-swatch is-out"></span>Saídas · <strong class="tabular-nums"><?= money($chartOutTotal) ?></strong></span>
            </div>
        </div>

        <?php if ($chartInTotal <= 0 && $chartOutTotal <= 0): ?>
            <div class="empty-state">Sem entradas ou saídas registradas nos últimos meses.</div>
        <?php else: ?>
            <?php
            // Geometria do SVG (viewBox 680×300): área de plotagem x 78–664, base y=250.
            $plotX = 78.0; $plotW = 586.0; $baseY = 250.0; $plotH = 196.0;
            $n = max(1, count($months));
            $slot = $plotW / $n;
            $barW = min(40.0, $slot * 0.30);
            $barGap = 7.0;
            $descParts = [];
            foreach ($months as $m) {
                $descParts[] = $m['label'] . ': entradas ' . money($m['received']) . ', saídas ' . money($m['expenses']);
            }
            ?>
            <div class="chart-scroll">
            <svg class="chart-svg" viewBox="0 0 680 300" role="img" aria-labelledby="chart-title chart-desc">
                <title id="chart-title">Entradas e saídas por mês</title>
                <desc id="chart-desc">Gráfico de barras. <?= e(implode('; ', $descParts)) ?>. Totais do período: entradas <?= money($chartInTotal) ?>, saídas <?= money($chartOutTotal) ?>.</desc>
                <?php for ($g = 0; $g <= 4; $g++):
                    $y = $baseY - ($plotH * $g / 4);
                    $labelVal = $maxVal * $g / 4;
                ?>
                    <line x1="<?= $plotX ?>" y1="<?= round($y, 1) ?>" x2="<?= $plotX + $plotW ?>" y2="<?= round($y, 1) ?>" class="chart-gridline"/>
                    <text x="<?= $plotX - 10 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end" class="chart-axis tabular-nums"><?= e($compactMoney($labelVal)) ?></text>
                <?php endfor; ?>
                <line x1="<?= $plotX ?>" y1="<?= $baseY ?>" x2="<?= $plotX + $plotW ?>" y2="<?= $baseY ?>" class="chart-baseline"/>

                <?php foreach ($months as $idx => $m):
                    $groupX = $plotX + ($idx * $slot) + (($slot - (2 * $barW + $barGap)) / 2);
                    $hIn = ((float) $m['received'] / $maxVal) * $plotH;
                    $hOut = ((float) $m['expenses'] / $maxVal) * $plotH;
                    $saldo = (float) $m['received'] - (float) $m['expenses'];
                ?>
                    <rect x="<?= round($groupX, 1) ?>" y="<?= round($baseY - $hIn, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($hIn, 1) ?>" rx="3" class="chart-bar is-in">
                        <title><?= e($m['label']) ?> — Entradas: <?= money($m['received']) ?></title>
                    </rect>
                    <rect x="<?= round($groupX + $barW + $barGap, 1) ?>" y="<?= round($baseY - $hOut, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($hOut, 1) ?>" rx="3" class="chart-bar is-out">
                        <title><?= e($m['label']) ?> — Saídas: <?= money($m['expenses']) ?></title>
                    </rect>
                    <text x="<?= round($groupX + $barW / 2, 1) ?>" y="<?= round($baseY - $hIn - 7, 1) ?>" text-anchor="middle" class="chart-value tabular-nums"><?= e($compactMoney((float) $m['received'])) ?></text>
                    <text x="<?= round($groupX + $barW + $barGap + $barW / 2, 1) ?>" y="<?= round($baseY - $hOut - 7, 1) ?>" text-anchor="middle" class="chart-value tabular-nums"><?= e($compactMoney((float) $m['expenses'])) ?></text>
                    <text x="<?= round($groupX + $barW + $barGap / 2, 1) ?>" y="<?= $baseY + 22 ?>" text-anchor="middle" class="chart-month"><?= e($m['label']) ?></text>
                    <text x="<?= round($groupX + $barW + $barGap / 2, 1) ?>" y="<?= $baseY + 40 ?>" text-anchor="middle" class="chart-saldo tabular-nums"><?= $saldo >= 0 ? '+' : '−' ?> <?= e($compactMoney(abs($saldo))) ?></text>
                <?php endforeach; ?>
            </svg>
            </div>
            <p class="chart-note">Valor abaixo de cada mês é o saldo (entradas − saídas). Fonte: pagamentos recebidos e despesas pagas registrados no sistema.</p>

            <table class="sr-only">
                <caption>Entradas, saídas e saldo por mês</caption>
                <thead><tr><th scope="col">Mês</th><th scope="col">Entradas</th><th scope="col">Saídas</th><th scope="col">Saldo</th></tr></thead>
                <tbody>
                <?php foreach ($months as $m): ?>
                    <tr>
                        <th scope="row"><?= e($m['label']) ?></th>
                        <td><?= money($m['received']) ?></td>
                        <td><?= money($m['expenses']) ?></td>
                        <td><?= money((float) $m['received'] - (float) $m['expenses']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Procedimentos Mais Realizados</h2>
        </div>
        <?php if (empty($topProcs)): ?>
            <div class="empty-state">Sem atendimentos registrados neste período.</div>
        <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:1rem;">
                <?php foreach ($topProcs as $tp):
                    $pct = round(((int) $tp['total_count'] / $maxProcCount) * 100);
                ?>
                    <div>
                        <div style="display:flex;justify-content:space-between;font-size:0.86rem;margin-bottom:0.35rem;">
                            <span><?= e($tp['name']) ?></span>
                            <span class="tabular-nums" style="color:var(--accent-champagne);"><?= (int) $tp['total_count'] ?>x</span>
                        </div>
                        <div class="proc-track">
                            <div class="proc-fill" style="width:<?= $pct ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <div class="panel-header">
        <h2 class="panel-title">Próximos Atendimentos</h2>
        <a href="<?= url('/admin/agenda') ?>" class="btn btn-outline btn-sm">Abrir Agenda Completa</a>
    </div>

    <?php if (empty($ov['upcoming_appointments'])): ?>
        <div class="empty-state">Nenhum atendimento futuro confirmado ou pendente.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Horário</th>
                        <th>Paciente</th>
                        <th>Procedimento</th>
                        <th>Profissional</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ov['upcoming_appointments'] as $ap): ?>
                        <tr>
                            <td class="tabular-nums"><?= format_date($ap['appointment_date']) ?></td>
                            <td class="tabular-nums"><?= e($ap['start_time']) ?> – <?= e($ap['end_time']) ?></td>
                            <td>
                                <a href="<?= url('/admin/pacientes/' . (int) $ap['patient_id']) ?>" style="color:var(--accent-champagne);">
                                    <?= e($ap['patient_name']) ?>
                                </a>
                            </td>
                            <td><?= e($ap['procedure_name']) ?></td>
                            <td>
                                <span style="display:inline-flex;align-items:center;gap:0.45rem;">
                                    <span style="width:8px;height:8px;border-radius:50%;background:<?= e($ap['professional_color']) ?>;"></span>
                                    <?= e($ap['professional_name']) ?>
                                </span>
                            </td>
                            <td><span class="badge badge-<?= e($ap['status']) ?>"><?= status_label($ap['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
