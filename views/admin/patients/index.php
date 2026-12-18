<?php
use App\Core\View;
$items = $pagination['items'];
?>

<div class="panel">
    <div class="panel-header">
        <form method="GET" action="<?= url('/admin/pacientes') ?>" class="toolbar-form">
            <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Buscar por nome, e-mail ou telefone..." class="input-sm" style="min-width:250px;">
            <select name="status" class="input-sm">
                <option value="">Todos os status</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Ativos</option>
                <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Inativos</option>
            </select>
            <select name="financial" class="input-sm">
                <option value="">Situação financeira</option>
                <option value="pending" <?= $filters['financial'] === 'pending' ? 'selected' : '' ?>>Com saldo pendente</option>
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Filtrar</button>
            <?php if ($filters['q'] || $filters['status'] || $filters['financial']): ?>
                <a href="<?= url('/admin/pacientes') ?>" class="btn btn-ghost btn-sm">Limpar</a>
            <?php endif; ?>
        </form>

        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-new-patient">+ Novo Paciente</button>
    </div>

    <?php if (empty($items)): ?>
        <div class="empty-state">Nenhum paciente encontrado com os filtros aplicados.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Paciente</th>
                        <th>Nascimento</th>
                        <th>Contato</th>
                        <th>Consultas</th>
                        <th>Contratado / Recebido</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $pat):
                        $pending = max(0, (float) $pat['total_contracted'] - (float) $pat['total_paid']);
                    ?>
                        <tr>
                            <td>
                                <a href="<?= url('/admin/pacientes/' . (int) $pat['id']) ?>" style="font-weight:600;color:var(--accent-champagne);">
                                    <?= e($pat['name']) ?>
                                </a>
                            </td>
                            <td class="tabular-nums"><?= format_date($pat['birth_date']) ?></td>
                            <td>
                                <div><?= e($pat['phone']) ?></div>
                                <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($pat['email']) ?></div>
                            </td>
                            <td class="tabular-nums"><?= (int) $pat['appointments_count'] ?></td>
                            <td class="tabular-nums">
                                <div><?= money($pat['total_contracted']) ?> / <span style="color:var(--status-success);"><?= money($pat['total_paid']) ?></span></div>
                                <?php if ($pending > 0): ?>
                                    <div style="font-size:0.75rem;color:#EAC47E;">Saldo: <?= money($pending) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-<?= e($pat['status']) ?>"><?= status_label($pat['status']) ?></span></td>
                            <td>
                                <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
                                    <a href="<?= url('/admin/pacientes/' . (int) $pat['id']) ?>" class="btn btn-ghost btn-sm">Ficha</a>
                                    <button type="button" class="btn btn-outline btn-sm"
                                        data-edit-patient
                                        data-action="<?= url('/admin/pacientes/' . (int) $pat['id'] . '/editar') ?>"
                                        data-name="<?= e($pat['name']) ?>"
                                        data-birth="<?= e($pat['birth_date']) ?>"
                                        data-phone="<?= e($pat['phone']) ?>"
                                        data-email="<?= e($pat['email']) ?>"
                                        data-notes="<?= e($pat['notes']) ?>"
                                        data-status="<?= e($pat['status']) ?>">
                                        Editar
                                    </button>
                                    <form method="POST" action="<?= url('/admin/pacientes/' . (int) $pat['id'] . '/excluir') ?>" data-confirm="Confirma a exclusão controlada deste paciente? Se houver histórico vinculado, ele será inativado.">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-danger btn-sm">Excluir</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= View::partial('pagination', [
            'page' => $pagination['page'],
            'totalPages' => $pagination['totalPages'],
            'baseUrl' => '/admin/pacientes',
            'queryParams' => array_filter($filters),
        ]) ?>
    <?php endif; ?>
</div>

<!-- Modal Novo Paciente -->
<div id="modal-new-patient" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Cadastrar Paciente</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/pacientes') ?>">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Nome Completo</label>
                <input type="text" name="name" class="field-control" required>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Data de Nascimento</label>
                    <input type="date" name="birth_date" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Telefone</label>
                    <input type="text" name="phone" class="field-control" placeholder="(11) 99999-0000" required>
                </div>
            </div>
            <div class="field-group">
                <label>E-mail</label>
                <input type="email" name="email" class="field-control" required>
            </div>
            <div class="field-group">
                <label>Observações Administrativas (não sensíveis)</label>
                <textarea name="notes" rows="2" class="field-control" placeholder="Preferências de horário ou contato"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Salvar Paciente</button>
        </form>
    </div>
</div>

<!-- Modal Editar Paciente -->
<div id="modal-edit-patient" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Editar Paciente</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form id="edit-patient-form" method="POST" action="">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Nome Completo</label>
                <input id="edit-pat-name" type="text" name="name" class="field-control" required>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Data de Nascimento</label>
                    <input id="edit-pat-birth" type="date" name="birth_date" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Telefone</label>
                    <input id="edit-pat-phone" type="text" name="phone" class="field-control" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>E-mail</label>
                    <input id="edit-pat-email" type="email" name="email" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Situação</label>
                    <select id="edit-pat-status" name="status" class="field-control">
                        <option value="active">Ativo</option>
                        <option value="inactive">Inativo</option>
                    </select>
                </div>
            </div>
            <div class="field-group">
                <label>Observações</label>
                <textarea id="edit-pat-notes" name="notes" rows="2" class="field-control"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Atualizar Paciente</button>
        </form>
    </div>
</div>
