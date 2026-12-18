<section class="section-dark" style="min-height:65vh;display:grid;place-items:center;text-align:center;">
    <div class="site-container" style="max-width:560px;">
        <span class="eyebrow">404</span>
        <h1 class="section-title">Página não localizada</h1>
        <p style="color:var(--ink-muted);margin:1rem 0 2rem;">O endereço solicitado não existe ou foi movido. Retorne à página inicial ou acesse o agendamento.</p>
        <div style="display:flex;gap:1rem;justify-content:center;flex-wrap:wrap;">
            <a href="<?= url('/') ?>" class="btn btn-primary">Ir para o Início</a>
            <a href="<?= url('/agendamento') ?>" class="btn btn-outline">Solicitar Agendamento</a>
        </div>
    </div>
</section>
