<?php
use App\Core\Auth;
use App\Core\View;
$authUser = Auth::user();
$isEvaluator = ($authUser['role'] ?? '') === 'evaluator';
$demoOpenAccess = \App\Core\Auth::openAccess();
$activeAdmin = $activeAdmin ?? '';
$pendingRequestsCount = (int) ($pendingRequestsCount ?? 0);
if (!isset($unreadMessagesCount)) {
    try { $unreadMessagesCount = \App\Models\ContactMessage::countUnread(); }
    catch (\Throwable) { $unreadMessagesCount = 0; }
}
$unreadMessagesCount = (int) $unreadMessagesCount;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Smile Management — Clínica Smile') ?></title>
    <link rel="icon" href="<?= url('/favicon.ico?v=20261218') ?>" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32.png?v=20261218') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16.png?v=20261218') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png?v=20261218') ?>">
    <link rel="manifest" href="<?= url('/site.webmanifest?v=20261218') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,400;0,500;1,400&family=Manrope:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/admin-elevation.css') ?>">
</head>
<body class="admin-body">
    <a class="admin-skip-link" href="#conteudo-admin">Pular para o conteúdo do painel</a>
    <div class="demo-ribbon">
        <?= e(app_config('demo_notice')) ?>
    </div>

    <div class="admin-shell">
        <aside id="admin-sidebar" class="admin-sidebar">
            <div style="display:flex;align-items:center;justify-content:space-between;">
                <a href="<?= url('/admin') ?>">
                    <?= View::partial('logo', ['variant' => 'light', 'compact' => true]) ?>
                </a>
            </div>

            <nav class="admin-nav" aria-label="Menu administrativo">
                <div class="admin-nav-label">Operação</div>
                <a href="<?= url('/admin') ?>" class="<?= $activeAdmin === 'dashboard' ? 'is-active' : '' ?>">
                    <span>Dashboard</span>
                </a>
                <a href="<?= url('/admin/agenda') ?>" class="<?= $activeAdmin === 'schedule' ? 'is-active' : '' ?>">
                    <span>Agenda Inteligente</span>
                </a>
                <a href="<?= url('/admin/solicitacoes') ?>" class="<?= $activeAdmin === 'requests' ? 'is-active' : '' ?>">
                    <span>Solicitações do Site</span>
                    <?php if ($pendingRequestsCount > 0): ?>
                        <span class="nav-badge"><?= $pendingRequestsCount ?></span>
                    <?php endif; ?>
                </a>

                <a href="<?= url('/admin/mensagens') ?>" class="<?= $activeAdmin === 'messages' ? 'is-active' : '' ?>">
                    <span>Mensagens de Contato</span>
                    <?php if ($unreadMessagesCount > 0): ?>
                        <span class="nav-badge"><?= $unreadMessagesCount ?></span>
                    <?php endif; ?>
                </a>

                <div class="admin-nav-label">Clínica</div>
                <a href="<?= url('/admin/pacientes') ?>" class="<?= $activeAdmin === 'patients' ? 'is-active' : '' ?>">
                    <span>Pacientes</span>
                </a>
                <a href="<?= url('/admin/profissionais') ?>" class="<?= $activeAdmin === 'professionals' ? 'is-active' : '' ?>">
                    <span>Profissionais</span>
                </a>
                <a href="<?= url('/admin/procedimentos') ?>" class="<?= $activeAdmin === 'procedures' ? 'is-active' : '' ?>">
                    <span>Procedimentos</span>
                </a>

                <div class="admin-nav-label">Financeiro</div>
                <a href="<?= url('/admin/financeiro') ?>" class="<?= $activeAdmin === 'financial' ? 'is-active' : '' ?>">
                    <span>Fluxo &amp; Contratos</span>
                </a>
                <a href="<?= url('/admin/financeiro/relatorios') ?>" class="<?= $activeAdmin === 'reports' ? 'is-active' : '' ?>">
                    <span>Relatórios &amp; Caixa</span>
                </a>
            </nav>

            <div style="margin-top:auto;padding-top:1.2rem;border-top:1px solid var(--border-subtle);display:flex;flex-direction:column;gap:0.55rem;">
                <a href="<?= url('/') ?>" class="btn btn-outline btn-sm" style="width:100%;">Ver Site Público</a>
                <a href="<?= url('/agendamento') ?>" class="btn btn-ghost btn-sm" style="width:100%;">Testar Agendamento</a>
            </div>
        </aside>

        <div class="admin-main">
            <header class="admin-topbar">
                <div style="display:flex;align-items:center;gap:1rem;">
                    <button type="button" id="sidebar-toggle" class="sidebar-toggle" aria-label="Abrir menu">Menu</button>
                    <div class="admin-topbar-title">
                        <h1><?= e($pageTitle ?? 'Smile Management') ?></h1>
                        <?php if (!empty($pageSubtitle)): ?>
                            <p><?= e($pageSubtitle) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="admin-user">
                    <?php if (!$isEvaluator): ?><a href="<?= url('/admin/agenda') ?>" class="btn btn-primary btn-sm">Novo Agendamento</a><?php endif; ?>
                    <div class="admin-user-meta"><strong><?= e($authUser['name'] ?? '') ?></strong><span><?= $demoOpenAccess ? 'Acesso liberado para avaliação · sem senha' : ($isEvaluator ? 'Avaliador · somente leitura' : 'Gestor · acesso total') ?></span></div>
                    <form method="POST" action="<?= url('/admin/logout') ?>"><?= csrf_field() ?><button type="submit" class="btn btn-outline btn-sm">Sair</button></form>
                </div>
            </header>

            <main class="admin-content" id="conteudo-admin" tabindex="-1">
                <?= View::partial('flash') ?>
                <?php if ($demoOpenAccess): ?><div class="readonly-banner" role="status"><strong>Ambiente demonstrativo — acesso liberado para avaliação, dados fictícios.</strong> Painel aberto sem senha, com acesso total para analisar agenda, pacientes, finanças e caixa.</div><?php elseif ($isEvaluator): ?><div class="readonly-banner" role="status">Você está no perfil <strong>Avaliador</strong>: pode navegar por agenda, pacientes e fluxo de caixa, mas nenhuma alteração é permitida.</div><?php endif; ?>
                <?= $content ?>
            </main>
        </div>
    </div>

    <script src="<?= asset('js/admin.js') ?>"></script>
</body>
</html>
