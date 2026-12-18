<?php
use App\Core\View;
$activeNav = $activeNav ?? '';
$clinic = app_config('clinic');
$pageTitle = $title ?? 'Clínica Smile — Luxury Dental & Aesthetic Institute';
$metaDescription = $metaDescription ?? 'Clínica Smile — odontologia estética, implantodontia e harmonização orofacial de alto padrão nos Jardins, São Paulo. Avaliação individual e atendimento privativo.';
$ogImage = rtrim((string) app_config('url', ''), '/') . asset('img/og-share.jpg');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:site_name" content="Clínica Smile">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <meta property="og:image:alt" content="Clínica Smile — Luxury Dental &amp; Aesthetic Institute">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($metaDescription) ?>">
    <meta name="twitter:image" content="<?= e($ogImage) ?>">
    <meta name="theme-color" content="#2B1618">
    <link rel="icon" href="<?= url('/favicon.ico?v=20261218') ?>" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32.png?v=20261218') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16.png?v=20261218') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png?v=20261218') ?>">
    <link rel="manifest" href="<?= url('/site.webmanifest?v=20261218') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,400;0,500;1,400;1,500&family=Manrope:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/site-tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/site.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/elevation.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/chat.css') ?>">
</head>
<body>
    <a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
    <header class="site-header" id="site-header">
        <div class="site-container site-nav-bar">
            <a href="<?= url('/') ?>" aria-label="Clínica Smile — Página Inicial">
                <?= View::partial('logo-public', ['variant' => 'dark']) ?>
            </a>

            <nav id="site-nav-menu" class="site-nav" aria-label="Navegação principal">
                
                <a href="<?= url('/sobre') ?>" class="<?= $activeNav === 'about' ? 'is-active' : '' ?>"<?= $activeNav === 'about' ? ' aria-current="page"' : '' ?>>A Clínica</a>
                <a href="<?= url('/especialidades') ?>" class="<?= $activeNav === 'specialties' ? 'is-active' : '' ?>"<?= $activeNav === 'specialties' ? ' aria-current="page"' : '' ?>>Especialidades</a>
                <a href="<?= url('/procedimentos') ?>" class="<?= $activeNav === 'procedures' ? 'is-active' : '' ?>"<?= $activeNav === 'procedures' ? ' aria-current="page"' : '' ?>>Procedimentos</a>
                <a href="<?= url('/equipe') ?>" class="<?= $activeNav === 'team' ? 'is-active' : '' ?>"<?= $activeNav === 'team' ? ' aria-current="page"' : '' ?>>Equipe</a>
                <a href="<?= url('/galeria') ?>" class="<?= $activeNav === 'gallery' ? 'is-active' : '' ?>"<?= $activeNav === 'gallery' ? ' aria-current="page"' : '' ?>>Galeria</a>
                <a href="<?= url('/contato') ?>" class="<?= $activeNav === 'contact' ? 'is-active' : '' ?>"<?= $activeNav === 'contact' ? ' aria-current="page"' : '' ?>>Contato</a>
                <a href="<?= url('/minha-consulta') ?>" class="<?= $activeNav === 'minha-consulta' ? 'is-active' : '' ?>"<?= $activeNav === 'minha-consulta' ? ' aria-current="page"' : '' ?>>Minha Consulta</a>
            </nav>

            <div class="site-header-actions">
                <a href="<?= url('/agendamento') ?>" class="btn btn-primary btn-sm">Agendar avaliação</a>
                <button type="button" id="site-nav-toggle" class="nav-toggle" aria-label="Abrir menu" aria-controls="site-nav-menu" aria-expanded="false"><span class="nav-toggle-lines" aria-hidden="true"></span><span class="nav-toggle-label">Menu</span></button>
            </div>
        </div>
    </header>

    <main id="conteudo">
        <?= $content ?>
    </main>

    <footer class="site-footer">
        <div class="site-container">
            <div class="footer-grid">
                <div>
                    <?= View::partial('logo-public', ['variant' => 'light']) ?>
                    <p style="margin-top:1.25rem;max-width:34ch;font-size:0.9rem;line-height:1.7;">
                        Arquitetura do sorriso, precisão diagnóstica tridimensional e atendimento privativo sob uma atmosfera serena e atemporal.
                    </p>
                </div>

                <div>
                    <h3 class="footer-heading">Institucional</h3>
                    <ul class="footer-links">
                        <li><a href="<?= url('/sobre') ?>">Sobre a Clínica</a></li>
                        <li><a href="<?= url('/especialidades') ?>">Especialidades</a></li>
                        <li><a href="<?= url('/procedimentos') ?>">Catálogo de Procedimentos</a></li>
                        <li><a href="<?= url('/equipe') ?>">Corpo Clínico</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="footer-heading">Experiência</h3>
                    <ul class="footer-links">
                        <li><a href="<?= url('/galeria') ?>">Galeria &amp; Suítes</a></li>
                        <li><a href="<?= url('/agendamento') ?>">Solicitar Agendamento</a></li>
                        <li><a href="<?= url('/minha-consulta') ?>">Minha Consulta</a></li>
                        <li><a href="<?= url('/contato') ?>">Concierge</a></li>
                        <li><a href="<?= url('/admin') ?>" style="color:var(--accent-champagne);">Painel demonstrativo &rarr;</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="footer-heading">Concierge Jardins</h3>
                    <ul class="footer-links">
                        <li><?= e($clinic['address']) ?></li>
                        <li><?= e($clinic['phone']) ?> · <?= e($clinic['whatsapp']) ?></li>
                        <li><?= e($clinic['email']) ?></li>
                        <li style="font-size:0.82rem;opacity:0.8;"><?= e($clinic['hours']) ?></li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <span>&copy; <?= date('Y') ?> Clínica Smile — Luxury Dental &amp; Aesthetic Institute.</span>
                <span><?= e(app_config('demo_notice')) ?></span>
            </div>
        </div>
    </footer>

    <nav class="mobile-bar" aria-label="Ações rápidas">
        <a class="mb-primary" href="<?= url('/agendamento') ?>">Agendar avaliação</a>
        <a class="mb-secondary" href="<?= e(clinic_whatsapp_url('Olá, Clínica Smile! Gostaria de agendar uma avaliação.')) ?>" target="_blank" rel="noopener">WhatsApp</a>
    </nav>
    <?= View::partial('contact-widget', [
        'clinic' => $clinic,
        'chatContext' => $chatContext ?? null,
        'whatsappUrl' => $whatsappUrl ?? null,
    ]) ?>
    <script src="<?= asset('js/site.js') ?>"></script>
</body>
</html>
