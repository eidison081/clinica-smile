<section class="section-dark" style="min-height:65vh;display:grid;place-items:center;text-align:center;">
    <div class="site-container" style="max-width:560px;">
        <span class="eyebrow">Instabilidade</span>
        <h1 class="section-title">Algo inesperado ocorreu</h1>
        <p style="color:var(--ink-muted);margin:1rem 0 2rem;"><?= e($message ?? 'Tente novamente em alguns instantes.') ?></p>
        <a href="<?= url('/') ?>" class="btn btn-primary">Retornar ao Início</a>
    </div>
</section>
