<?php
$success = flash('success');
$error = flash('error');
?>
<?php if ($success): ?>
    <div class="alert alert-success" role="status" data-auto-dismiss="5500">
        <span class="alert-dot"></span>
        <span><?= e($success) ?></span>
        <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Fechar aviso">&times;</button>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-dot"></span>
        <span><?= e($error) ?></span>
        <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Fechar aviso">&times;</button>
    </div>
<?php endif; ?>
