<?php
$daysLabels = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
?>
<div class="panel">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Especialistas &amp; Horários</h2>
            <p style="margin:0.2rem 0 0;font-size:0.82rem;color:var(--ink-muted);">Perfis exibidos no site público e disponíveis na agenda</p>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-new-prof">+ Novo Profissional</button>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Profissional</th>
                    <th>Especialidade</th>
                    <th>Contato Fictício</th>
                    <th>Expediente &amp; Dias</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($professionals as $prof):
                    $wDays = json_decode((string) $prof['work_days'], true) ?: [];
                    $dayNames = array_map(fn ($d) => $daysLabels[$d] ?? '', $wDays);
                ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:0.65rem;">
                                <span style="width:10px;height:10px;border-radius:50%;background:<?= e($prof['accent_color']) ?>;"></span>
                                <div>
                                    <strong><?= e($prof['name']) ?></strong>
                                    <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($prof['title']) ?> · <?= e($prof['cro_code']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= e($prof['specialty_name']) ?></td>
                        <td>
                            <div><?= e($prof['phone']) ?></div>
                            <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($prof['email']) ?></div>
                        </td>
                        <td>
                            <div class="tabular-nums"><?= e($prof['work_start']) ?> – <?= e($prof['work_end']) ?></div>
                            <div style="font-size:0.76rem;color:var(--ink-muted);"><?= e(implode(', ', array_filter($dayNames))) ?></div>
                        </td>
                        <td><span class="badge badge-<?= e($prof['status']) ?>"><?= status_label($prof['status']) ?></span></td>
                        <td>
                            <div style="display:flex;gap:0.4rem;">
                                <button type="button" class="btn btn-outline btn-sm"
                                    data-edit-prof
                                    data-action="<?= url('/admin/profissionais/' . (int) $prof['id'] . '/editar') ?>"
                                    data-name="<?= e($prof['name']) ?>"
                                    data-title="<?= e($prof['title']) ?>"
                                    data-spec="<?= (int) $prof['specialty_id'] ?>"
                                    data-cro="<?= e($prof['cro_code']) ?>"
                                    data-phone="<?= e($prof['phone']) ?>"
                                    data-email="<?= e($prof['email']) ?>"
                                    data-wstart="<?= e($prof['work_start']) ?>"
                                    data-wend="<?= e($prof['work_end']) ?>"
                                    data-lstart="<?= e((string) $prof['lunch_start']) ?>"
                                    data-lend="<?= e((string) $prof['lunch_end']) ?>"
                                    data-color="<?= e($prof['accent_color']) ?>"
                                    data-bio="<?= e($prof['bio']) ?>"
                                    data-status="<?= e($prof['status']) ?>"
                                    data-wdays="<?= e($prof['work_days']) ?>">
                                    Editar
                                </button>
                                <form method="POST" action="<?= url('/admin/profissionais/' . (int) $prof['id'] . '/alternar-status') ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm">
                                        <?= $prof['status'] === 'active' ? 'Inativar' : 'Ativar' ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Novo Profissional -->
<div id="modal-new-prof" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Cadastrar Profissional</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="<?= url('/admin/profissionais') ?>">
            <?= csrf_field() ?>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Nome Completo</label>
                    <input type="text" name="name" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Especialidade</label>
                    <select name="specialty_id" class="field-control" required>
                        <?php foreach ($specialties as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Cargo / Título</label>
                    <input type="text" name="title" class="field-control" placeholder="Ex: Especialista em Ortodontia" required>
                </div>
                <div class="field-group">
                    <label>Registro Fictício</label>
                    <input type="text" name="cro_code" class="field-control" placeholder="CRO-SP 000000">
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Telefone</label>
                    <input type="text" name="phone" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>E-mail</label>
                    <input type="email" name="email" class="field-control" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Início Expediente</label>
                    <input type="time" name="work_start" value="08:30" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Fim Expediente</label>
                    <input type="time" name="work_end" value="18:30" class="field-control" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Início Intervalo</label>
                    <input type="time" name="lunch_start" value="12:30" class="field-control">
                </div>
                <div class="field-group">
                    <label>Fim Intervalo</label>
                    <input type="time" name="lunch_end" value="13:30" class="field-control">
                </div>
            </div>
            <div class="field-group">
                <label>Dias de Atendimento</label>
                <div style="display:flex;flex-wrap:wrap;gap:0.75rem;">
                    <?php foreach ($daysLabels as $num => $lbl): ?>
                        <label style="display:inline-flex;align-items:center;gap:0.3rem;text-transform:none;letter-spacing:0;color:var(--ink-ivory);">
                            <input type="checkbox" name="work_days[]" value="<?= $num ?>" <?= $num <= 5 ? 'checked' : '' ?>> <?= $lbl ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Cor na Agenda</label>
                    <input type="color" name="accent_color" value="#D6C09A" class="field-control" style="height:42px;padding:0.25rem;">
                </div>
                <div class="field-group">
                    <label>Situação</label>
                    <select name="status" class="field-control">
                        <option value="active">Ativo</option>
                        <option value="inactive">Inativo</option>
                    </select>
                </div>
            </div>
            <div class="field-group">
                <label>Biografia Resumida</label>
                <textarea name="bio" rows="2" class="field-control"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Cadastrar Profissional</button>
        </form>
    </div>
</div>

<!-- Modal Editar Profissional -->
<div id="modal-edit-prof" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal-card">
        <div class="modal-header">
            <h2 class="panel-title">Editar Profissional</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close>&times;</button>
        </div>
        <form id="edit-prof-form" method="POST" action="">
            <?= csrf_field() ?>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Nome Completo</label>
                    <input id="edit-prof-name" type="text" name="name" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Especialidade</label>
                    <select id="edit-prof-spec" name="specialty_id" class="field-control" required>
                        <?php foreach ($specialties as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Cargo / Título</label>
                    <input id="edit-prof-title" type="text" name="title" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Registro Fictício</label>
                    <input id="edit-prof-cro" type="text" name="cro_code" class="field-control">
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Telefone</label>
                    <input id="edit-prof-phone" type="text" name="phone" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>E-mail</label>
                    <input id="edit-prof-email" type="email" name="email" class="field-control" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Início Expediente</label>
                    <input id="edit-prof-wstart" type="time" name="work_start" class="field-control" required>
                </div>
                <div class="field-group">
                    <label>Fim Expediente</label>
                    <input id="edit-prof-wend" type="time" name="work_end" class="field-control" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Início Intervalo</label>
                    <input id="edit-prof-lstart" type="time" name="lunch_start" class="field-control">
                </div>
                <div class="field-group">
                    <label>Fim Intervalo</label>
                    <input id="edit-prof-lend" type="time" name="lunch_end" class="field-control">
                </div>
            </div>
            <div class="field-group">
                <label>Dias de Atendimento</label>
                <div style="display:flex;flex-wrap:wrap;gap:0.75rem;">
                    <?php foreach ($daysLabels as $num => $lbl): ?>
                        <label style="display:inline-flex;align-items:center;gap:0.3rem;text-transform:none;letter-spacing:0;color:var(--ink-ivory);">
                            <input type="checkbox" name="work_days[]" value="<?= $num ?>"> <?= $lbl ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="field-group">
                    <label>Cor na Agenda</label>
                    <input id="edit-prof-color" type="color" name="accent_color" class="field-control" style="height:42px;padding:0.25rem;">
                </div>
                <div class="field-group">
                    <label>Situação</label>
                    <select id="edit-prof-status" name="status" class="field-control">
                        <option value="active">Ativo</option>
                        <option value="inactive">Inativo</option>
                    </select>
                </div>
            </div>
            <div class="field-group">
                <label>Biografia Resumida</label>
                <textarea id="edit-prof-bio" name="bio" rows="2" class="field-control"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Salvar Alterações</button>
        </form>
    </div>
</div>
