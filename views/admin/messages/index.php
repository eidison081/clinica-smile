<?php
use App\Models\ContactMessage;

$filters = [
    '' => 'Todas',
    'new' => 'Novas',
    'read' => 'Lidas',
    'replied' => 'Respondidas',
    'archived' => 'Arquivadas',
];
$badgeClass = [
    'new' => 'badge-pending',
    'read' => 'badge-confirmed',
    'replied' => 'badge-completed',
    'archived' => 'badge-cancelled',
];
?>
<div class="panel">
    <div class="panel-header">
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <?php foreach ($filters as $value => $label): ?>
                <?php $qty = $value === '' ? (int) ($counts['total'] ?? 0) : (int) ($counts[$value] ?? 0); ?>
                <a href="<?= url('/admin/mensagens' . ($value !== '' ? '?status=' . $value : '')) ?>"
                   class="btn btn-sm <?= $statusFilter === $value ? 'btn-primary' : 'btn-ghost' ?>">
                    <?= e($label) ?> (<?= $qty ?>)
                </a>
            <?php endforeach; ?>
        </div>
        <a href="<?= url('/contato') ?>" class="btn btn-outline btn-sm">Ver Formulário Público</a>
    </div>

    <?php if (empty($messages)): ?>
        <div class="empty-state">
            Nenhuma mensagem <?= $statusFilter !== '' ? 'com status “' . e(ContactMessage::statusLabel($statusFilter)) . '”' : '' ?> encontrada.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Recebida em</th>
                        <th>Remetente</th>
                        <th>Mensagem</th>
                        <th>Status</th>
                        <th>Triagem</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($messages as $msg): ?>
                        <tr>
                            <td class="tabular-nums" style="white-space:nowrap;">
                                <?= format_date(substr((string) $msg['created_at'], 0, 10)) ?>
                                <div style="font-size:0.76rem;color:var(--ink-muted);"><?= e(substr((string) $msg['created_at'], 11, 5)) ?></div>
                            </td>
                            <td>
                                <strong><?= e($msg['name']) ?></strong>
                                <div style="font-size:0.78rem;color:var(--ink-muted);">
                                    <a href="mailto:<?= e($msg['email']) ?>"><?= e($msg['email']) ?></a>
                                    <?php if (!empty($msg['phone'])): ?> · <?= e($msg['phone']) ?><?php endif; ?>
                                </div>
                            </td>
                            <td style="max-width:420px;"><?= nl2br(e($msg['message'])) ?></td>
                            <td>
                                <span class="badge <?= e($badgeClass[$msg['status']] ?? 'badge-pending') ?>">
                                    <?= e(ContactMessage::statusLabel($msg['status'])) ?>
                                </span>
                                <?php if ($msg['status'] === 'replied' && !empty($msg['replied_at'])): ?>
                                    <div style="font-size:0.76rem;color:var(--ink-muted);">em <?= format_date(substr((string) $msg['replied_at'], 0, 10)) ?></div>
                                <?php elseif ($msg['status'] === 'read' && !empty($msg['read_at'])): ?>
                                    <div style="font-size:0.76rem;color:var(--ink-muted);">em <?= format_date(substr((string) $msg['read_at'], 0, 10)) ?></div>
                                <?php elseif ($msg['status'] === 'archived' && !empty($msg['archived_at'])): ?>
                                    <div style="font-size:0.76rem;color:var(--ink-muted);">em <?= format_date(substr((string) $msg['archived_at'], 0, 10)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:0.45rem;align-items:center;">
                                    <?php if ($msg['status'] === 'new'): ?>
                                        <form method="POST" action="<?= url('/admin/mensagens/' . (int) $msg['id'] . '/lida') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                                            <button type="submit" class="btn btn-outline btn-sm">Marcar lida</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (in_array($msg['status'], ['new', 'read'], true)): ?>
                                        <a href="mailto:<?= e($msg['email']) ?>?subject=<?= rawurlencode('Re: seu contato com a Clínica Smile') ?>"
                                           class="btn btn-ghost btn-sm">Responder por e-mail</a>
                                        <form method="POST" action="<?= url('/admin/mensagens/' . (int) $msg['id'] . '/respondida') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Marcar respondida</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($msg['status'] !== 'archived'): ?>
                                        <form method="POST" action="<?= url('/admin/mensagens/' . (int) $msg['id'] . '/arquivada') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Arquivar</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="<?= url('/admin/mensagens/' . (int) $msg['id'] . '/status') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="nova">
                                            <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                                            <button type="submit" class="btn btn-outline btn-sm">Reabrir</button>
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
</div>
