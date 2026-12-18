<?php
$success = flash('success');
$error = flash('error');
// Link opcional do aviso (ex.: cadastro de paciente já existente).
// Só caminho interno de paciente é aceito, nunca URL externa.
$flashLink = static function (string $key): ?string {
    $link = flash($key);
    return is_string($link) && preg_match('#^/admin/pacientes/\d+$#', $link) === 1 ? $link : null;
};
$successLink = $flashLink('success_link');
$errorLink = $flashLink('error_link');
?>
<?php if ($success): ?>
    <div class="alert alert-success" role="status"<?= $successLink ? '' : ' data-auto-dismiss="5500"' ?>>
        <span class="alert-dot"></span>
        <span><?= e($success) ?><?php if ($successLink): ?> <a href="<?= e(url($successLink)) ?>">Abrir cadastro existente</a><?php endif; ?></span>
        <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Fechar aviso">&times;</button>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-dot"></span>
        <span><?= e($error) ?><?php if ($errorLink): ?> <a href="<?= e(url($errorLink)) ?>">Abrir cadastro existente</a><?php endif; ?></span>
        <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Fechar aviso">&times;</button>
    </div>
<?php endif; ?>
