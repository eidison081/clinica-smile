<?php $specPhotos=['proc-avaliacao.jpg','proc-aparelho.jpg','proc-facetas.jpg','proc-implante.jpg','proc-botox.jpg']; ?>
<section class="page-hero"><div class="site-container page-hero-grid">
<div><span class="eyebrow">Áreas de atuação</span><h1>Especialidades</h1>
<p>Cinco núcleos integrados entre estética, função e longevidade clínica — incluindo estética facial e harmonização orofacial, sempre com responsabilidade e sem promessas de resultado.</p></div>
<div class="page-hero-img"><img src="<?= asset('img/proc-avaliacao.jpg') ?>" alt="Atendimento clínico de precisão"></div>
</div></section>
<section class="section-ivory"><div class="site-container">
<?php foreach ($specialties as $index => $spec): $list = $proceduresBySpec[(int)$spec['id']] ?? []; ?>
<article class="split reveal" style="margin-bottom:4rem;<?= $index % 2 ? 'direction:rtl' : '' ?>">
<div class="split-img"><img src="<?= asset('img/' . $specPhotos[$index % count($specPhotos)]) ?>" alt="" loading="lazy"></div>
<div style="direction:ltr"><div class="pillar-num"><?= str_pad((string)($index+1),2,'0',STR_PAD_LEFT) ?></div>
<h2 class="section-title" style="font-size:2.2rem"><?= e($spec['name']) ?></h2>
<p style="color:var(--bronze-deep);font-weight:600"><?= e($spec['subtitle']) ?></p>
<p class="section-subtitle"><?= e($spec['description']) ?></p>
<?php if (!empty($list)): ?><div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem">
<?php foreach ($list as $p): ?><a href="<?= url('/agendamento?procedimento=' . (int)$p['id']) ?>" class="filter-pill"><?= e($p['name']) ?></a><?php endforeach; ?>
</div><?php endif; ?></div></article>
<?php endforeach; ?>
</div></section>
