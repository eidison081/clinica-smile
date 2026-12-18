<div class="panel">
    <div class="panel-header">
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <a href="<?= url('/admin/solicitacoes') ?>" class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-ghost' ?>">Todas</a>
            <a href="<?= url('/admin/solicitacoes?status=pending') ?>" class="btn btn-sm <?= $statusFilter === 'pending' ? 'btn-primary' : 'btn-ghost' ?>">Pendentes</a>
            <a href="<?= url('/admin/solicitacoes?status=approved') ?>" class="btn btn-sm <?= $statusFilter === 'approved' ? 'btn-primary' : 'btn-ghost' ?>">Aprovadas</a>
            <a href="<?= url('/admin/solicitacoes?status=rejected') ?>" class="btn btn-sm <?= $statusFilter === 'rejected' ? 'btn-primary' : 'btn-ghost' ?>">Recusadas</a>
        </div>
        <a href="<?= url('/agendamento') ?>" class="btn btn-outline btn-sm">Simular Pedido no Site</a>
    </div>

    <?php if (empty($requests)): ?>
        <div class="empty-state">Nenhuma solicitação encontrada para este filtro.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Protocolo</th>
                        <th>Solicitante</th>
                        <th>Procedimento</th>
                        <th>Data &amp; Hora Pretendida</th>
                        <th>Status</th>
                        <th>Aprovação &amp; Agenda</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $req): ?>
                        <tr>
                            <td class="tabular-nums" style="color:var(--accent-champagne);font-weight:600;"><?= e($req['request_code']) ?></td>
                            <td>
                                <strong><?= e($req['patient_name']) ?></strong>
                                <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($req['patient_phone']) ?> · <?= e($req['patient_email']) ?></div>
                                <?php if (!empty($req['notes'])): ?>
                                    <div style="font-size:0.76rem;color:#9E988E;margin-top:0.2rem;">“<?= e($req['notes']) ?>”</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($req['procedure_name']) ?>
                                <div style="font-size:0.76rem;color:var(--ink-muted);"><?= (int) $req['duration_minutes'] ?> min · <?= money($req['procedure_price']) ?></div>
                            </td>
                            <td class="tabular-nums">
                                <?= format_date($req['preferred_date']) ?> às <strong><?= e($req['preferred_time']) ?></strong>
                                <?php if (!empty($req['preferred_professional_name'])): ?>
                                    <div style="font-size:0.76rem;color:var(--ink-muted);">Pref.: <?= e($req['preferred_professional_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-<?= e($req['status']) ?>"><?= status_label($req['status']) ?></span></td>
                            <td>
                                <?php if ($req['status'] === 'pending'): ?>
                                    <div style="display:flex;flex-wrap:wrap;gap:0.45rem;align-items:center;">
                                        <form method="POST" action="<?= url('/admin/solicitacoes/' . (int) $req['id'] . '/aprovar') ?>" style="display:flex;flex-wrap:wrap;gap:0.4rem;align-items:center;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="preferred_date" value="<?= e($req['preferred_date']) ?>">
                                            <input type="hidden" name="preferred_time" value="<?= e($req['preferred_time']) ?>">
                                            <select name="professional_id" class="input-sm" required>
                                                <?php foreach ($professionals as $prof): ?>
                                                    <option value="<?= (int) $prof['id'] ?>" <?= (int) ($req['preferred_professional_id'] ?? 0) === (int) $prof['id'] ? 'selected' : '' ?>>
                                                        <?= e($prof['name']) ?><?= (int) $prof['specialty_id'] === (int) ($req['specialty_id'] ?? 0) ? ' · especialidade do procedimento' : '' ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-primary btn-sm">Aprovar</button>
                                        </form>
                                        <form method="POST" action="<?= url('/admin/solicitacoes/' . (int) $req['id'] . '/recusar') ?>" data-confirm="Recusar esta solicitação?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-danger btn-sm">Recusar</button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span style="font-size:0.78rem;color:var(--ink-muted);">
                                        <?= $req['status'] === 'approved' ? 'Convertida em agendamento #' . (int) $req['appointment_id'] : 'Arquivada' ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
