<?php
$variant = $variant ?? 'dark';
$compact = $compact ?? false;

$strokeColor = $variant === 'light' ? '#D2AE72' : '#7A5A2E';
$textColor = $variant === 'light' ? '#F7F3EE' : '#2B1618';
$subColor = $variant === 'light' ? '#CDBFB8' : '#5F5850';
?>
<span class="smile-brand smile-brand-public">
    <svg width="<?= $compact ? '34' : '42' ?>" height="<?= $compact ? '34' : '42' ?>" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <path d="M7 17C10 32 17 39 24 39C31 39 38 32 41 17" stroke="<?= e($strokeColor) ?>" stroke-width="1.4" stroke-linecap="round"/>
        <path d="M13 20C16 28 20 31 24 31C28 31 32 28 35 20" stroke="<?= e($strokeColor) ?>" stroke-width="1.4" stroke-linecap="round" opacity=".65"/>
    </svg>
    <span class="smile-brand-copy">
        <span class="smile-brand-name">CLÍNICA SMILE</span>
        <?php if (!$compact): ?>
            <span class="smile-brand-description">ODONTOLOGIA &amp; ESTÉTICA FACIAL</span>
        <?php endif; ?>
    </span>
</span>