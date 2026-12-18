<?php
/** @var array $details */
/** @var array $clinic */
/** @var string $docTitle */
/** @var string $docBody */
/** @var string $docDate */
/** @var string $docProfessional */
/** @var string $verificationCode */
?>
<link rel="stylesheet" href="<?= asset('css/minha-consulta.css') ?>">

<section class="mc-section">
    <div class="site-container">
        <p class="mc-doc-back"><a href="<?= url('/minha-consulta') ?>">← Voltar para Minha Consulta</a></p>
        <article class="mc-doc" aria-label="<?= e($docTitle) ?>">
            <header class="mc-doc-head">
                <div>
                    <span class="eyebrow">Clínica Smile · Área do cliente</span>
                    <h1><?= e($docTitle) ?></h1>
                    <p><?= e($clinic['address']) ?> · <?= e($clinic['phone']) ?></p>
                </div>
                <div class="mc-doc-seal" aria-hidden="true">✓</div>
            </header>
            <dl class="mc-doc-meta">
                <div><dt>Paciente</dt><dd><?= e($details['patient_name']) ?></dd></div>
                <div><dt>Procedimento</dt><dd><?= e($details['procedure_name']) ?></dd></div>
                <div><dt>Especialista</dt><dd><?= e($docProfessional) ?></dd></div>
                <div><dt>Data</dt><dd><?= format_date($docDate) ?></dd></div>
                <div><dt>Código de acompanhamento</dt><dd><?= e($details['code']) ?></dd></div>
                <div><dt>Código de verificação</dt><dd><strong><?= e($verificationCode) ?></strong></dd></div>
            </dl>
            <div class="mc-doc-body"><?= nl2br(e($docBody)) ?></div>
            <footer class="mc-doc-foot">
                <p>Documento gerado na área Minha Consulta. Confira a autenticidade pelo código de verificação <strong><?= e($verificationCode) ?></strong> junto à clínica.</p>
                <p class="mc-muted">Ambiente demonstrativo — dados fictícios, sem validade legal.</p>
            </footer>
        </article>
        <div class="mc-doc-actions">
            <button type="button" class="btn btn-primary" data-print-confirmation>Imprimir / salvar em PDF</button>
            <a class="btn mc-doc-return" href="<?= url('/minha-consulta') ?>">Voltar</a>
        </div>
    </div>
</section>
