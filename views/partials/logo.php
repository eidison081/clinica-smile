<?php
$variant = $variant ?? 'light'; // 'light' on dark bg, 'dark' on ivory bg
$compact = $compact ?? false;
$strokeColor = $variant === 'dark' ? '#090909' : '#D6C09A';
$textColor = $variant === 'dark' ? '#090909' : '#F5F0E7';
$subColor = $variant === 'dark' ? '#5C564D' : '#A8A298';
?>
<span class="smile-brand" style="display:inline-flex;align-items:center;gap:<?= $compact ? '0.65rem' : '0.9rem' ?>;">
    <svg width="<?= $compact ? '34' : '42' ?>" height="<?= $compact ? '34' : '42' ?>" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <circle cx="24" cy="24" r="22" stroke="<?= e($strokeColor) ?>" stroke-opacity="0.32" stroke-width="1"/>
        <path d="M11 23C14.5 31.5 33.5 31.5 37 23" stroke="<?= e($strokeColor) ?>" stroke-width="1.75" stroke-linecap="round"/>
        <path d="M15.5 20.5C18.5 25.5 29.5 25.5 32.5 20.5" stroke="#B89A62" stroke-width="1.1" stroke-linecap="round" stroke-opacity="0.85"/>
        <path d="M24 10L25.6 14.4L30 16L25.6 17.6L24 22L22.4 17.6L18 16L22.4 14.4L24 10Z" stroke="<?= e($strokeColor) ?>" stroke-width="1.2" stroke-linejoin="round"/>
        <circle cx="24" cy="36" r="1.4" fill="#B89A62"/>
    </svg>
    <span style="display:flex;flex-direction:column;line-height:1.08;">
        <span style="font-family:var(--font-display);font-size:<?= $compact ? '1.12rem' : '1.35rem' ?>;font-weight:500;letter-spacing:0.14em;color:<?= e($textColor) ?>;text-transform:uppercase;">
            Clínica Smile
        </span>
        <?php if (!$compact): ?>
            <span style="font-family:var(--font-sans);font-size:0.6rem;letter-spacing:0.26em;color:<?= e($subColor) ?>;text-transform:uppercase;margin-top:0.22rem;">
                Dental &amp; Aesthetic Institute
            </span>
        <?php endif; ?>
    </span>
</span>
