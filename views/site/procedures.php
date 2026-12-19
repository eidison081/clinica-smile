<section class="page-hero">
    <div class="site-container">
        <span class="eyebrow">Cuidado em cada detalhe</span>
        <h1>Procedimentos</h1>
        <p>Protocolos de odontologia e estética facial planejados individualmente, com atenção à saúde, à função e à naturalidade.</p>
    </div>
</section>

<section class="section-ivory procedure-catalog">
    <div class="site-container">
        <div class="procedure-toolbar">
            <nav class="filter-pills" aria-label="Filtrar procedimentos">
                <a href="<?= url('/procedimentos') ?>" class="filter-pill <?= $selectedCat === '' ? 'is-active' : '' ?>">Todos</a>
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= url('/procedimentos?categoria=' . urlencode($cat['slug'])) ?>" class="filter-pill <?= $selectedCat === $cat['slug'] ? 'is-active' : '' ?>">
                        <?= e($cat['name']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <form method="GET" action="<?= url('/procedimentos') ?>" class="procedure-search">
                <?php if ($selectedCat): ?>
                    <input type="hidden" name="categoria" value="<?= e($selectedCat) ?>">
                <?php endif; ?>
                <label class="visually-hidden" for="procedure-search-input">Buscar procedimento</label>
                <input id="procedure-search-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar procedimento..." class="input-sm">
                <button type="submit" class="btn btn-outline btn-sm">Buscar</button>
            </form>
        </div>

        <?php if (empty($procedures)): ?>
            <div class="empty-state">
                <p>Nenhum procedimento encontrado para este filtro.</p>
                <a href="<?= url('/procedimentos') ?>" class="btn btn-outline btn-sm">Limpar filtros</a>
            </div>
        <?php else: ?>
            <div class="procedure-grid">
                <?php
                // Foto editorial única por slug: nenhum protocolo repete a
                // imagem de outro no catálogo. Repetições antigas (HOF sempre
                // com proc-botox, próteses=facetas etc.) foram substituídas
                // por imagens distintas já existentes no acervo do site.
                $procPhotoBySlug = [
                    'avaliacao-odontologica'=>'proc-avaliacao.jpg','limpeza'=>'proc-limpeza.jpg','restauracoes'=>'proc-carie.jpg',
                    'extracao-dentaria'=>'proc-extracao.jpg','alinhadores'=>'proc-alinhadores.jpg','aparelho-fixo'=>'proc-aparelho.jpg',
                    'aparelho-movel'=>'gallery-02.jpg','lentes-dentais'=>'sorriso-detalhe.jpg','facetas'=>'proc-facetas.jpg',
                    'clareamento'=>'proc-clareamento.jpg','implantes'=>'proc-implante.jpg','proteses'=>'gallery-04.jpg',
                    'cirurgias-odontologicas'=>'hero-clinica.jpg','periodontia'=>'gallery-06.jpg','endodontia'=>'gallery-03.jpg',
                    'harmonizacao-facial'=>'antes-depois-depois.jpg','toxina-botulinica-botox'=>'proc-botox.jpg',
                    'preenchimento-facial'=>'cta-final.jpg','bioestimulador-de-colageno'=>'antes-depois-antes.jpg',
                    'skinbooster'=>'hero-rosto.jpg','fios-de-sustentacao'=>'sobre-ambiente.jpg',
                ];
                // Reserva p/ protocolo novo/sem slug mapeado, sem repetir foto já usada.
                $procPhotoFallback = ['gallery-01.jpg','gallery-05.jpg','og-share.jpg','team-01.jpg','team-02.jpg','team-03.jpg','team-04.jpg','team-05.jpg'];
                $usedProcPhotos = [];
                foreach ($procedures as $idx => $proc): ?>
                    <article class="procedure-card reveal">
                        <?php
                        $procPhoto = $procPhotoBySlug[$proc['slug'] ?? ''] ?? null;
                        if ($procPhoto === null || isset($usedProcPhotos[$procPhoto])) {
                            $procPhoto = null;
                            foreach ($procPhotoFallback as $candidate) {
                                if (!isset($usedProcPhotos[$candidate])) { $procPhoto = $candidate; break; }
                            }
                            $procPhoto ??= 'gallery-01.jpg';
                        }
                        $usedProcPhotos[$procPhoto] = true;
                        ?>
                        <div class="procedure-card-image proc-card-img"><img src="<?= asset('img/' . $procPhoto) ?>" alt="Imagem ilustrativa de <?= e(str_lower($proc['name'])) ?>" width="1200" height="800" loading="lazy" decoding="async"></div>

                        <div class="procedure-card-content">
                            <span class="eyebrow"><?= e($proc['category_name']) ?></span>
                            <h2 class="card-title-serif"><?= e($proc['name']) ?></h2>
                            <p class="procedure-card-description"><?= e($proc['short_description']) ?></p>

                            <?php if (!empty($proc['description'])): ?>
                                <details class="procedure-details">
                                    <summary>Detalhes do procedimento</summary>
                                    <p><?= e($proc['description']) ?></p>
                                </details>
                            <?php endif; ?>

                            <div class="procedure-card-footer">
                                <div class="procedure-investment">
                                    <span>Investimento</span>
                                    <strong>Definido após avaliação</strong>
                                    <small><?= (int) $proc['duration_minutes'] ?> minutos estimados</small>
                                </div>
                                <a href="<?= url('/agendamento?procedimento=' . (int) $proc['id']) ?>" class="procedure-book-link">
                                    Agendar <span aria-hidden="true">→</span>
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <p class="procedure-disclaimer">
            Cada plano de cuidado é definido após avaliação individual. A indicação, a duração e o investimento podem variar conforme as necessidades clínicas de cada paciente.
        </p>
    </div>
</section>