<?php use App\Core\View; ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title ?? 'Acesso restrito — Clínica Smile') ?></title>
    <link rel="icon" href="<?= url('/favicon.ico?v=20261218') ?>" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32.png?v=20261218') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16.png?v=20261218') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png?v=20261218') ?>">
    <link rel="manifest" href="<?= url('/site.webmanifest?v=20261218') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,400;0,500;1,400;1,500&family=Manrope:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/site-tokens.css') ?>">
<link rel="stylesheet" href="<?= asset('css/site.css') ?>">
<link rel="stylesheet" href="<?= asset('css/elevation.css') ?>">
</head>
<body class="auth-body"><?= $content ?></body>
</html>
