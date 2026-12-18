<?php
$baseParams = ['view' => $viewMode, 'date' => $date, 'professional_id' => $profFilter];
$makeScheduleUrl = static function (array $overrides) use ($baseParams): string {
    return url('/admin/agenda') . '?' . http_build_query(array_filter(array_merge($baseParams, $overrides), fn ($v) => $v !== '' && $v !== 0));
};
$todayStr = date('Y-m-d');
// Evaluator é somente leitura (bloqueio de POST no backend); aqui só escondemos as ações.
$isEvaluator = \App\Core\Auth::isEvaluator();
$navPrevLabel = ['day' => 'Dia anterior', 'week' => 'Semana anterior', 'month' => 'Mês anterior'][$viewMode];
$navNextLabel = ['day' => 'Próximo dia', 'week' => 'Próxima semana', 'month' => 'Próximo mês'][$viewMode];
$apptsByDate = [];
foreach ($appointments as $ap) {
    $apptsByDate[$ap['appointment_date']][] = $ap;
}
$blocksByDate = [];
foreach ($blocks as $b) {
    $blocksByDate[$b['block_date']][] = $b;
}
?>

<div class="panel" style="padding:1rem 1.4rem;">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:1rem;">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;">
            <div class="schedule-tabs">
                <a href="<?= e($makeScheduleUrl(['view' => 'day'])) ?>" class="<?= $viewMode === 'day' ? 'is-active' : '' ?>">Dia</a>
                <a href="<?= e($makeScheduleUrl(['view' => 'week'])) ?>" class="<?= $viewMode === 'week' ? 'is-active' : '' ?>">Semana</a>
                <a href="<?= e($makeScheduleUrl(['view' => 'month'])) ?>" class="<?= $viewMode === 'month' ? 'is-active' : '' ?>">Mês</a>
            </div>
            <a href="<?= e($makeScheduleUrl(['date' => $prevDate])) ?>" class="btn btn-ghost btn-sm" aria-label="<?= e($navPrevLabel) ?>" title="<?= e($navPrevLabel) ?>">&larr;</a>
            <a href="<?= e($makeScheduleUrl(['date' => $todayStr])) ?>" class="btn btn-outline btn-sm">Hoje</a>
            <a href="<?= e($makeScheduleUrl(['date' => $nextDate])) ?>" class="btn btn-ghost btn-sm" aria-label="<?= e($navNextLabel) ?>" title="<?= e($navNextLabel) ?>">&rarr;</a>
            <strong style="font-family:var(--font-display);font-size:1.25rem;color:var(--accent-champagne);">
                <?= format_date($startDate) ?><?= $startDate !== $endDate ? ' — ' . format_date($endDate) : '' ?>
            </strong>
        </div>

        <form method="GET" action="<?= url('/admin/agenda') ?>" style="display:flex;flex-wrap:wrap;gap:0.6rem;align-items:center;">
            <input type="hidden" name="view" value="<?= e($viewMode) ?>">
            <input type="date" name="date" value="<?= e($date) ?>" class="input-sm">
            <select name="professional_id" class="input-sm">
                <option value="0">Todos os profissionais</option>
                <?php foreach ($professionals as $prof): ?>
                    <option value="<?= (int) $prof['id'] ?>" <?= $profFilter === (int) $prof['id'] ? 'selected' : '' ?>>
                        <?= e($prof['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Filtrar</button>
            <?php if (!$isEvaluator): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-new-appt">+ Agendar</button>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-open="modal-new-block">Bloquear Horário</button>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($viewMode === 'day'): ?>
    <div class="admin-grid-2">
        <section class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Atendimentos em <?= format_date($date) ?></h2>
            </div>
            <?php $dayList = $apptsByDate[$date] ?? []; ?>
            <?php if (empty($dayList)): ?>
                <div class="empty-state">Nenhum agendamento para este dia.</div>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:0.85rem;">
                    <?php foreach ($dayList as $ap): ?>
                        <div class="appt-chip" style="border-left-color:<?= e($ap['professional_color']) ?>;padding:1rem;">
                            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:0.6rem;align-items:center;">
                                <div>
                                    <strong class="tabular-nums" style="color:var(--accent-champagne);font-size:0.98rem;">
                                        <?= e($ap['start_time']) ?> – <?= e($ap['end_time']) ?>
                                    </strong>
                                    <span style="margin-left:0.6rem;font-weight:600;font-size:0.96rem;"><?= e($ap['patient_name']) ?></span>
                                    <div style="color:var(--ink-muted);margin-top:0.2rem;">
                                        <?= e($ap['procedure_name']) ?> · <?= e($ap['professional_name']) ?>
                                    </div>
                                    <?php if (!empty($ap['notes'])): ?>
                                        <div style="font-size:0.78rem;color:var(--ink-muted);margin-top:0.25rem;"><?= e($ap['notes']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <span class="badge badge-<?= e($ap['status']) ?>"><?= status_label($ap['status']) ?></span>
                            </div>

                            <?php if (!$isEvaluator): ?>
                            <div style="display:flex;flex-wrap:wrap;gap:0.4rem;margin-top:0.85rem;">
                                <?php if ($ap['status'] === 'pending'): ?>
                                    <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="confirmed">
                                        <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Confirmar</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (in_array($ap['status'], ['pending', 'confirmed'], true)): ?>
                                    <?php if ($ap['status'] === 'confirmed'): ?>
                                    <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="completed">
                                        <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Concluir</button>
                                    </form>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-ghost btn-sm"
                                        data-reschedule
                                        data-action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/reagendar') ?>"
                                        data-date="<?= e($ap['appointment_date']) ?>"
                                        data-time="<?= e($ap['start_time']) ?>"
                                        data-prof="<?= (int) $ap['professional_id'] ?>"
                                        data-label="<?= e($ap['patient_name'] . ' — ' . $ap['procedure_name']) ?>">
                                        Reagendar
                                    </button>
                                    <?php if ($ap['status'] === 'confirmed'): ?>
                                    <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="no_show">
                                        <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Ausência</button>
                                    </form>
                                    <?php endif; ?>
                                    <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>" data-confirm="Cancelar este agendamento?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="cancelled">
                                        <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Cancelar</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (in_array($ap['status'], ['completed', 'cancelled', 'no_show'], true)): ?>
                                    <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>" data-confirm="Reativar este agendamento? A disponibilidade será revalidada.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="confirmed">
                                        <input type="hidden" name="reactivate" value="1">
                                        <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Reativar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Horários Livres (Janelas de 60 min)</h2>
            </div>
            <div style="display:flex;flex-direction:column;gap:1.1rem;">
                <?php foreach ($daySlots as $entry): ?>
                    <div class="day-slots-card">
                        <div style="font-weight:600;color:var(--accent-champagne);margin-bottom:0.5rem;">
                            <?= e($entry['professional']['name']) ?>
                        </div>
                        <?php if (empty($entry['slots'])): ?>
                            <span style="font-size:0.8rem;color:var(--ink-muted);">Sem janelas livres nesta data.</span>
                        <?php else: ?>
                            <div style="display:flex;flex-wrap:wrap;gap:0.35rem;">
                                <?php foreach ($entry['slots'] as $sl): ?>
                                    <span class="badge badge-confirmed tabular-nums"><?= e($sl) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

<?php elseif ($viewMode === 'week'): ?>
    <?php
    // Grade de segunda a sábado. Navegação: ?view=week&date=AAAA-MM-DD
    // (setas do topo somam/subtraem 7 dias; filtro de profissional é preservado).
    $toMinutes = static function (string $t): int {
        [$h, $m] = array_pad(array_map('intval', explode(':', $t)), 2, 0);
        return $h * 60 + $m;
    };
    $weekDays = [];
    $cursor = new DateTimeImmutable($startDate); // segunda-feira
    for ($i = 0; $i < 6; $i++) {
        $weekDays[] = $cursor->modify("+{$i} days");
    }
    $sundayStr = $cursor->modify('+6 days')->format('Y-m-d');
    $sundayCount = count($apptsByDate[$sundayStr] ?? []) + count($blocksByDate[$sundayStr] ?? []);
    // Janela de horários: 8h–19h por padrão, expandida se houver algo fora dela.
    $minMin = 8 * 60;
    $maxMin = 19 * 60;
    foreach ($weekDays as $d) {
        $ds = $d->format('Y-m-d');
        foreach (array_merge($apptsByDate[$ds] ?? [], $blocksByDate[$ds] ?? []) as $it) {
            $minMin = min($minMin, $toMinutes($it['start_time']));
            $maxMin = max($maxMin, $toMinutes($it['end_time']));
        }
    }
    $startHour = max(0, (int) floor($minMin / 60));
    $endHour = min(24, (int) ceil($maxMin / 60));
    $hourH = 54; // px por hora
    $dayPt = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado'];
    ?>
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Semana de <?= format_date($startDate) ?> a <?= format_date($weekDays[5]->format('Y-m-d')) ?></h2>
                <p class="panel-subtitle">Segunda a sábado, das <?= $startHour ?>h às <?= $endHour ?>h. Clique em um atendimento para abrir o dia e gerenciar.</p>
            </div>
            <div class="week-nav">
                <a href="<?= e($makeScheduleUrl(['date' => $prevDate])) ?>" class="btn btn-outline btn-sm">&larr; Semana anterior</a>
                <a href="<?= e($makeScheduleUrl(['date' => $todayStr])) ?>" class="btn btn-ghost btn-sm">Esta semana</a>
                <a href="<?= e($makeScheduleUrl(['date' => $nextDate])) ?>" class="btn btn-outline btn-sm">Próxima semana &rarr;</a>
            </div>
        </div>

        <div class="week-scroll" tabindex="0" aria-label="Grade semanal de agendamentos, segunda a sábado">
            <div class="week-timegrid" style="--week-hour-h:<?= $hourH ?>px;--week-hours:<?= $endHour - $startHour ?>;">
                <div class="week-corner" aria-hidden="true"></div>
                <?php foreach ($weekDays as $d):
                    $ds = $d->format('Y-m-d');
                    $count = count($apptsByDate[$ds] ?? []);
                ?>
                    <div class="week-day-head <?= $ds === $todayStr ? 'is-today' : '' ?>">
                        <a href="<?= e($makeScheduleUrl(['view' => 'day', 'date' => $ds])) ?>">
                            <?= $dayPt[(int) $d->format('N')] ?> <span class="tabular-nums"><?= $d->format('d/m') ?></span>
                        </a>
                        <span class="week-day-count"><?= $ds === $todayStr ? 'Hoje · ' : '' ?><?= $count ?> <?= $count === 1 ? 'atendimento' : 'atendimentos' ?></span>
                    </div>
                <?php endforeach; ?>

                <div class="week-hours" aria-hidden="true">
                    <?php for ($h = $startHour; $h < $endHour; $h++): ?>
                        <div class="week-hour-label tabular-nums"><?= sprintf('%02dh', $h) ?></div>
                    <?php endfor; ?>
                </div>

                <?php foreach ($weekDays as $d):
                    $ds = $d->format('Y-m-d');
                    $list = $apptsByDate[$ds] ?? [];
                    usort($list, fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
                    // Faixas (lanes) para atendimentos simultâneos não se cobrirem.
                    $laneEnds = [];
                    $placed = [];
                    foreach ($list as $ap) {
                        $sMin = $toMinutes($ap['start_time']);
                        $eMin = max($sMin + 15, $toMinutes($ap['end_time']));
                        $lane = null;
                        foreach ($laneEnds as $li => $endAt) {
                            if ($endAt <= $sMin) { $lane = $li; break; }
                        }
                        if ($lane === null) { $lane = count($laneEnds); }
                        $laneEnds[$lane] = $eMin;
                        $placed[] = ['ap' => $ap, 'lane' => $lane, 's' => $sMin, 'e' => $eMin];
                    }
                    $lanes = max(1, count($laneEnds));
                ?>
                    <div class="week-day <?= $ds === $todayStr ? 'is-today' : '' ?>">
                        <?php foreach ($blocksByDate[$ds] ?? [] as $blk):
                            $bs = $toMinutes($blk['start_time']);
                            $be = max($bs + 15, $toMinutes($blk['end_time']));
                        ?>
                            <div class="week-block"
                                 style="top:<?= round(($bs - $startHour * 60) / 60 * $hourH, 1) ?>px;height:<?= round(($be - $bs) / 60 * $hourH - 2, 1) ?>px;"
                                 title="Bloqueio <?= e($blk['start_time']) ?>–<?= e($blk['end_time']) ?>: <?= e($blk['reason']) ?>">
                                <strong class="tabular-nums"><?= e($blk['start_time']) ?>–<?= e($blk['end_time']) ?></strong>
                                <span>Bloqueio · <?= e($blk['reason']) ?></span>
                            </div>
                        <?php endforeach; ?>

                        <?php foreach ($placed as $pl):
                            $ap = $pl['ap'];
                            $top = ($pl['s'] - $startHour * 60) / 60 * $hourH;
                            $height = max(34, ($pl['e'] - $pl['s']) / 60 * $hourH - 3);
                            $leftPct = $pl['lane'] * 100 / $lanes;
                            $widthPct = 100 / $lanes;
                        ?>
                            <article class="week-event <?= $ap['status'] === 'cancelled' ? 'is-cancelled' : '' ?> <?= $height < 62 ? 'is-short' : '' ?>"
                                     style="top:<?= round($top, 1) ?>px;height:<?= round($height, 1) ?>px;left:calc(<?= round($leftPct, 2) ?>% + 3px);width:calc(<?= round($widthPct, 2) ?>% - 6px);border-left-color:<?= e($ap['professional_color']) ?>;">
                                <a class="week-event-open" href="<?= e($makeScheduleUrl(['view' => 'day', 'date' => $ds])) ?>"
                                   aria-label="Abrir <?= format_date($ds) ?>: <?= e($ap['start_time']) ?>, <?= e($ap['patient_name']) ?>, <?= e($ap['procedure_name']) ?> com <?= e($ap['professional_name']) ?>, <?= status_label($ap['status']) ?>"></a>
                                <div class="week-event-time tabular-nums"><?= e($ap['start_time']) ?>–<?= e($ap['end_time']) ?>
                                    <span class="badge badge-<?= e($ap['status']) ?> week-event-badge"><?= status_label($ap['status']) ?></span>
                                </div>
                                <div class="week-event-patient"><?= e($ap['patient_name']) ?></div>
                                <div class="week-event-meta"><?= e($ap['procedure_name']) ?></div>
                                <div class="week-event-meta is-prof"><?= e($ap['professional_name']) ?></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($sundayCount > 0): ?>
            <p class="chart-note">Há <?= $sundayCount ?> registro(s) no domingo <?= format_date($sundayStr) ?>, fora da grade seg–sáb:
                <a href="<?= e($makeScheduleUrl(['view' => 'day', 'date' => $sundayStr])) ?>">abrir o domingo</a> ou veja na lista abaixo.</p>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Atendimentos da Semana</h2>
            <span class="readonly-note"><?= count($appointments) ?> no período<?= $isEvaluator ? ' · somente leitura' : '' ?></span>
        </div>
        <?php if (empty($appointments)): ?>
            <div class="empty-state">Nenhum agendamento nesta semana.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Data</th><th>Horário</th><th>Paciente</th><th>Procedimento</th><th>Profissional</th><th>Status</th><th>Ações</th></tr></thead>
                    <tbody>
                    <?php foreach ($appointments as $ap): ?>
                        <tr>
                            <td class="tabular-nums"><?= format_date($ap['appointment_date']) ?></td>
                            <td class="tabular-nums"><?= e($ap['start_time']) ?> – <?= e($ap['end_time']) ?></td>
                            <td><?= e($ap['patient_name']) ?></td>
                            <td><?= e($ap['procedure_name']) ?></td>
                            <td><span class="prof-dot" style="background:<?= e($ap['professional_color']) ?>;"></span><?= e($ap['professional_name']) ?></td>
                            <td><span class="badge badge-<?= e($ap['status']) ?>"><?= status_label($ap['status']) ?></span></td>
                            <td>
                                <div class="week-actions">
                                    <a href="<?= e($makeScheduleUrl(['view' => 'day', 'date' => $ap['appointment_date']])) ?>" class="btn btn-ghost btn-sm">Abrir dia</a>
                                    <?php if (!$isEvaluator && $ap['status'] === 'pending'): ?>
                                        <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="confirmed">
                                            <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Confirmar</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!$isEvaluator && in_array($ap['status'], ['pending', 'confirmed'], true)): ?>
                                        <button type="button" class="btn btn-outline btn-sm"
                                            data-reschedule
                                            data-action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/reagendar') ?>"
                                            data-date="<?= e($ap['appointment_date']) ?>"
                                            data-time="<?= e($ap['start_time']) ?>"
                                            data-prof="<?= (int) $ap['professional_id'] ?>"
                                            data-label="<?= e($ap['patient_name'] . ' — ' . $ap['procedure_name']) ?>">Reagendar</button>
                                        <form method="POST" action="<?= url('/admin/agenda/agendamentos/' . (int) $ap['id'] . '/status') ?>" data-confirm="Cancelar este agendamento?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="cancelled">
                                            <input type="hidden" name="redirect_to" value="<?= e($makeScheduleUrl([])) ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Cancelar</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php else: // month view ?>
    <section class="panel">
        <div class="month-grid" style="margin-bottom:0.4rem;">
            <?php foreach (['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as $h): ?>
                <div style="font-size:0.72rem;text-transform:uppercase;letter-spacing:0.14em;color:var(--ink-muted);text-align:center;padding:0.35rem 0;"><?= $h ?></div>
            <?php endforeach; ?>
        </div>
        <div class="month-grid">
            <?php
            $firstDay = new DateTimeImmutable($startDate);
            $offset = ((int) $firstDay->format('N')) - 1;
            $gridStart = $firstDay->modify("-{$offset} days");
            for ($c = 0; $c < 35; $c++):
                $cellDt = $gridStart->modify("+{$c} days");
                $cellStr = $cellDt->format('Y-m-d');
                $inMonth = $cellDt->format('m') === $firstDay->format('m');
                $cList = $apptsByDate[$cellStr] ?? [];
            ?>
                <div class="month-cell <?= !$inMonth ? 'is-muted' : '' ?> <?= $cellStr === $todayStr ? 'is-today' : '' ?>">
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <a href="<?= e($makeScheduleUrl(['view' => 'day', 'date' => $cellStr])) ?>" style="font-weight:600;color:<?= $cellStr === $todayStr ? 'var(--accent-champagne)' : 'var(--ink-ivory)' ?>;">
                            <?= $cellDt->format('d') ?>
                        </a>
                        <?php if (!empty($cList)): ?>
                            <span style="font-size:0.68rem;color:var(--accent-champagne);"><?= count($cList) ?> cons.</span>
                        <?php endif; ?>
                    </div>
                    <?php foreach (array_slice($cList, 0, 2) as $ap): ?>
                        <div style="margin-top:0.28rem;padding:0.18rem 0.35rem;border-radius:3px;background:rgba(214,192,154,0.12);font-size:0.68rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            <?= e($ap['start_time']) ?> <?= e($ap['patient_name']) ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if (count($cList) > 2): ?>
                        <div style="font-size:0.66rem;color:var(--ink-muted);margin-top:0.2rem;">+<?= count($cList) - 2 ?> mais</div>
                    <?php endif; ?>
                </div>
            <?php endfor; ?>
        </div>
    </section>
<?php endif; ?>

<!-- Lista de Bloqueios e Ações Rápidas da Semana/Mês -->
<section class="panel">
    <div class="panel-header">
        <h2 class="panel-title">Bloqueios de Horário no Período</h2>
        <?php if (!$isEvaluator): ?><button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-new-block">+ Novo Bloqueio</button><?php endif; ?>
    </div>
    <?php if (empty($blocks)): ?>
        <div class="empty-state">Nenhum bloqueio registrado no período exibido.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Horário</th>
                        <th>Profissional</th>
                        <th>Motivo</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($blocks as $blk): ?>
                        <tr>
                            <td class="tabular-nums"><?= format_date($blk['block_date']) ?></td>
                            <td class="tabular-nums"><?= e($blk['start_time']) ?> – <?= e($blk['end_time']) ?></td>
                            <td><?= e($blk['professional_name'] ?: 'Toda a Clínica') ?></td>
                            <td><?= e($blk['reason']) ?></td>
                            <td>
                                <?php if (!$isEvaluator): ?>
                                <form method="POST" action="<?= url('/admin/agenda/bloqueios/' . (int) $blk['id'] . '/excluir') ?>" data-confirm="Remover este bloqueio de agenda?">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-danger btn-sm">Remover</button>
                                </form>
                                <?php else: ?><span class="readonly-note">Somente leitura</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (!$isEvaluator): ?>
<!-- Modal Novo Agendamento -->
<div id="modal-new-appt" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Novo Agendamento</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/agenda/agendamentos') ?>">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Paciente</label>
                <select name="patient_id" class="field-control" required>
                    <option value="">Selecione...</option>
                    <?php foreach ($patients as $pt): ?>
                        <option value="<?= (int) $pt['id'] ?>"><?= e($pt['name']) ?> (<?= e($pt['phone']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Profissional</label>
                    <select name="professional_id" class="field-control" required>
                        <?php foreach ($professionals as $prof): ?>
                            <option value="<?= (int) $prof['id'] ?>"><?= e($prof['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field-group">
                    <label>Procedimento</label>
                    <select name="procedure_id" class="field-control" required>
                        <?php foreach ($procedures as $pr): ?>
                            <option value="<?= (int) $pr['id'] ?>"><?= e($pr['name']) ?> (<?= (int) $pr['duration_minutes'] ?> min)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Data</label>
                    <input type="date" name="appointment_date" value="<?= e($date) ?>" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Horário Inicial</label>
                    <input type="time" name="start_time" value="09:00" class="field-control" required>
                </div>
            </div>
            <div class="field-group">
                <label>Observações Administrativas</label>
                <textarea name="notes" rows="2" class="field-control"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Confirmar Agendamento</button>
        </form>
    </div>
</div>

<!-- Modal Novo Bloqueio -->
<div id="modal-new-block" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Bloquear Horário na Agenda</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/agenda/bloqueios') ?>">
            <?= csrf_field() ?>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Profissional (ou toda clínica)</label>
                    <select name="professional_id" class="field-control">
                        <option value="">Toda a Clínica</option>
                        <?php foreach ($professionals as $prof): ?>
                            <option value="<?= (int) $prof['id'] ?>"><?= e($prof['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field-group">
                    <label>Data</label>
                    <input type="date" name="block_date" value="<?= e($date) ?>" class="field-control" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Hora Início</label>
                    <input type="time" name="start_time" value="14:00" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Hora Término</label>
                    <input type="time" name="end_time" value="15:30" class="field-control" required>
                </div>
            </div>
            <div class="field-group">
                <label>Motivo do Bloqueio</label>
                <input type="text" name="reason" class="field-control" placeholder="Ex: Reunião clínica, manutenção, congresso" required>
            </div>
            <button type="submit" class="btn btn-primary">Salvar Bloqueio</button>
        </form>
    </div>
</div>

<!-- Modal Reagendar -->
<div id="modal-reschedule" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Reagendar Atendimento</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <p id="reschedule-info" style="color:var(--accent-champagne);margin-top:0;"></p>
        <form id="reschedule-form" method="POST" action="">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Profissional</label>
                <select id="reschedule-prof" name="professional_id" class="field-control" required>
                    <?php foreach ($professionals as $prof): ?>
                        <option value="<?= (int) $prof['id'] ?>"><?= e($prof['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Nova Data</label>
                    <input id="reschedule-date" type="date" name="appointment_date" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Novo Horário</label>
                    <input id="reschedule-time" type="time" name="start_time" class="field-control" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Salvar Novo Horário</button>
        </form>
    </div>
</div>
<?php endif; ?>
