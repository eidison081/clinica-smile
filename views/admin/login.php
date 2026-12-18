<?php use App\Core\View; ?>
<main class="auth-shell">
  <section class="auth-visual" aria-hidden="true">
    <img src="<?= asset('img/hero-clinica.jpg') ?>" alt="">
    <div class="auth-visual-copy">
      <span class="eyebrow eyebrow-light">Smile Management</span>
      <p>Agenda, pacientes e fluxo de caixa em um só lugar, com a mesma calma da clínica.</p>
    </div>
  </section>
  <section class="auth-panel">
    <a href="<?= url('/') ?>" aria-label="Clínica Smile — página inicial"><?= View::partial('logo-public', ['variant' => 'dark']) ?></a>
    <span class="eyebrow">Acesso restrito</span>
    <h1>Bem-vindo de volta.</h1>
    <p class="auth-lead">Entre para acompanhar agendamentos, sinais recebidos, saldos e o caixa da clínica.</p>
    <?= View::partial('flash') ?>
    <form method="POST" action="<?= url('/admin/login') ?>" class="auth-form">
      <?= csrf_field() ?>
      <div class="field-group">
        <label for="admin-email">E-mail</label>
        <input id="admin-email" type="email" name="email" class="field-control" autocomplete="username" required autofocus>
      </div>
      <div class="field-group">
        <label for="admin-password">Senha</label>
        <input id="admin-password" type="password" name="password" class="field-control" autocomplete="current-password" required>
      </div>
      <button type="submit" class="btn btn-primary auth-submit">Entrar no painel</button>
    </form>
    <p class="auth-note"><?= e(app_config('demo_notice')) ?> Use as credenciais demonstrativas do README de entrega.</p>
    <a class="auth-back" href="<?= url('/') ?>">← Voltar ao site</a>
  </section>
</main>
