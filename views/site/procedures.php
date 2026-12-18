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
                // Foto editorial por slug; repetições só entre categorias distantes,
                // nunca dentro do mesmo filtro. Fallback rotativo p/ slugs novos.
                $procPhotoBySlug = [
                    'avaliacao-odontologica'=>'proc-avaliacao.jpg','limpeza'=>'proc-limpeza.jpg','restauracoes'=>'proc-carie.jpg',
                    'extracao-dentaria'=>'proc-extracao.jpg','alinhadores'=>'proc-alinhadores.jpg','aparelho-fixo'=>'proc-aparelho.jpg',
                    'aparelho-movel'=>'proc-alinhadores.jpg','lentes-dentais'=>'sorriso-detalhe.jpg','facetas'=>'proc-facetas.jpg',
                    'clareamento'=>'proc-clareamento.jpg','implantes'=>'proc-implante.jpg','proteses'=>'proc-facetas.jpg',
                    'cirurgias-odontologicas'=>'proc-extracao.jpg','periodontia'=>'proc-limpeza.jpg','endodontia'=>'proc-carie.jpg',
                    'harmonizacao-facial'=>'proc-botox.jpg','toxina-botulinica-botox'=>'proc-botox.jpg',
                    'preenchimento-facial'=>'proc-botox.jpg','bioestimulador-de-colageno'=>'proc-botox.jpg',
                    'skinbooster'=>'proc-botox.jpg','fios-de-sustentacao'=>'proc-botox.jpg',
                ];
                $procPhotos=['proc-avaliacao.jpg','proc-limpeza.jpg','proc-clareamento.jpg','proc-facetas.jpg','proc-aparelho.jpg','proc-implante.jpg','proc-botox.jpg','proc-carie.jpg'];
                foreach ($procedures as $idx => $proc): ?>
                    <article class="procedure-card reveal">
                        <div class="procedure-card-image proc-card-img"><img src="<?= asset('img/' . ($procPhotoBySlug[$proc['slug'] ?? ''] ?? $procPhotos[$idx % count($procPhotos)])) ?>" alt="Imagem ilustrativa de <?= e(mb_strtolower($proc['name'])) ?>" width="1200" height="800" loading="lazy" decoding="async"></div>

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