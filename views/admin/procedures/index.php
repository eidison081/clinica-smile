<div class="panel">
    <div class="panel-header">
        <form method="GET" action="<?= url('/admin/procedimentos') ?>" class="toolbar-form">
            <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Buscar procedimento..." class="input-sm" style="min-width:220px;">
            <select name="category_id" class="input-sm">
                <option value="">Todas as categorias</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= (string) $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="input-sm">
                <option value="">Todos os status</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Ativos (no site)</option>
                <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Inativos</option>
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Filtrar</button>
        </form>

        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-new-procedure">+ Novo Procedimento</button>
    </div>

    <?php if (empty($procedures)): ?>
        <div class="empty-state">Nenhum procedimento encontrado.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Procedimento</th>
                        <th>Categoria</th>
                        <th>Duração</th>
                        <th>Preço Referência</th>
                        <th>Disponibilidade</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($procedures as $pr): ?>
                        <tr>
                            <td>
                                <strong><?= e($pr['name']) ?></strong>
                                <?php if ($pr['featured']): ?>
                                    <span class="badge badge-completed" style="margin-left:0.4rem;">Destaque</span>
                                <?php endif; ?>
                                <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($pr['short_description']) ?></div>
                            </td>
                            <td><?= e($pr['category_name']) ?></td>
                            <td class="tabular-nums"><?= (int) $pr['duration_minutes'] ?> min</td>
                            <td class="tabular-nums" style="color:var(--accent-champagne);font-weight:600;"><?= money($pr['price']) ?></td>
                            <td><span class="badge badge-<?= e($pr['status']) ?>"><?= status_label($pr['status']) ?></span></td>
                            <td>
                                <div style="display:flex;gap:0.4rem;">
                                    <button type="button" class="btn btn-outline btn-sm"
                                        data-edit-procedure
                                        data-action="<?= url('/admin/procedimentos/' . (int) $pr['id'] . '/editar') ?>"
                                        data-name="<?= e($pr['name']) ?>"
                                        data-cat="<?= (int) $pr['category_id'] ?>"
                                        data-spec="<?= (int) $pr['specialty_id'] ?>"
                                        data-price="<?= e($pr['price']) ?>"
                                        data-dur="<?= (int) $pr['duration_minutes'] ?>"
                                        data-short="<?= e($pr['short_description']) ?>"
                                        data-desc="<?= e($pr['description']) ?>"
                                        data-status="<?= e($pr['status']) ?>"
                                        data-featured="<?= (int) $pr['featured'] ?>">
                                        Editar
                                    </button>
                                    <form method="POST" action="<?= url('/admin/procedimentos/' . (int) $pr['id'] . '/excluir') ?>" data-confirm="Deseja excluir ou desativar este procedimento?">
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
    <?php endif; ?>
</div>

<!-- Modal Novo Procedimento -->
<div id="modal-new-procedure" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Novo Procedimento</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/procedimentos') ?>">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Nome do Procedimento</label>
                <input type="text" name="name" class="field-control" required>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Categoria</label>
                    <select name="category_id" class="field-control" required>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field-group">
                    <label>Especialidade Responsável</label>
                    <select name="specialty_id" class="field-control" required>
                        <?php foreach ($specialties as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Preço Referência (R$)</label>
                    <input type="number" step="0.01" min="0" name="price" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Duração Estimada (min)</label>
                    <input type="number" step="15" min="15" name="duration_minutes" value="60" class="field-control" required>
                </div>
            </div>
            <div class="field-group">
                <label>Resumo Comercial</label>
                <input type="text" name="short_description" class="field-control" maxlength="250">
            </div>
            <div class="field-group">
                <label>Descrição Detalhada</label>
                <textarea name="description" rows="3" class="field-control"></textarea>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Situação</label>
                    <select name="status" class="field-control">
                        <option value="active">Ativo (Visível no Site)</option>
                        <option value="inactive">Inativo</option>
                    </select>
                </div>
                <div class="field-group" style="justify-content:center;">
                    <label style="display:flex;align-items:center;gap:0.5rem;margin-top:1.2rem;text-transform:none;letter-spacing:0;color:var(--ink-ivory);">
                        <input type="checkbox" name="featured" value="1"> Destacar na página inicial
                    </label>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Cadastrar Procedimento</button>
        </form>
    </div>
</div>

<!-- Modal Editar Procedimento -->
<div id="modal-edit-procedure" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Editar Procedimento</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form id="edit-procedure-form" method="POST" action="">
            <?= csrf_field() ?>
            <div class="field-group">
                <label>Nome do Procedimento</label>
                <input id="edit-proc-name" type="text" name="name" class="field-control" required>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Categoria</label>
                    <select id="edit-proc-cat" name="category_id" class="field-control" required>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field-group">
                    <label>Especialidade Responsável</label>
                    <select id="edit-proc-spec" name="specialty_id" class="field-control" required>
                        <?php foreach ($specialties as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Preço Referência (R$)</label>
                    <input id="edit-proc-price" type="number" step="0.01" min="0" name="price" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Duração Estimada (min)</label>
                    <input id="edit-proc-dur" type="number" step="15" min="15" name="duration_minutes" class="field-control" required>
                </div>
            </div>
            <div class="field-group">
                <label>Resumo Comercial</label>
                <input id="edit-proc-short" type="text" name="short_description" class="field-control" maxlength="250">
            </div>
            <div class="field-group">
                <label>Descrição Detalhada</label>
                <textarea id="edit-proc-desc" name="description" rows="3" class="field-control"></textarea>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Situação</label>
                    <select id="edit-proc-status" name="status" class="field-control">
                        <option value="active">Ativo (Visível no Site)</option>
                        <option value="inactive">Inativo</option>
                    </select>
                </div>
                <div class="field-group" style="justify-content:center;">
                    <label style="display:flex;align-items:center;gap:0.5rem;margin-top:1.2rem;text-transform:none;letter-spacing:0;color:var(--ink-ivory);">
                        <input id="edit-proc-featured" type="checkbox" name="featured" value="1"> Destacar na página inicial
                    </label>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Salvar Alterações</button>
        </form>
    </div>
</div>
