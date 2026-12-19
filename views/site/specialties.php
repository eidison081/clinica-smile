<?php
// Uma foto por especialidade (por slug, não por posição) e hero distinto:
// nenhuma imagem se repete nesta página.
$specPhotoBySlug = [
    'odontologia-geral' => ['proc-avaliacao.jpg', 'Avaliação odontológica de precisão em suíte privativa'],
    'ortodontia' => ['proc-aparelho.jpg', 'Aparelho ortodôntico estético em sorriso alinhado'],
    'estetica-dental' => ['proc-facetas.jpg', 'Facetas cerâmicas artesanais em sorriso natural'],
    'implantodontia' => ['proc-implante.jpg', 'Planejamento digital de implante guiado'],
    'especialidades-avancadas' => ['proc-botox.jpg', 'Aplicação facial precisa em harmonização orofacial'],
];
$specPhotoFallback = ['proc-limpeza.jpg','proc-clareamento.jpg','proc-alinhadores.jpg','proc-extracao.jpg','gallery-06.jpg'];
$usedSpecPhotos = ['gallery-01.jpg' => true]; // hero abaixo
?>
<section class="page-hero"><div class="site-container page-hero-grid">
<div><span class="eyebrow">Áreas de atuação</span><h1>Especialidades</h1>
<p>Cinco núcleos integrados entre estética, função e longevidade clínica — incluindo estética facial e harmonização orofacial, sempre com responsabilidade e sem promessas de resultado.</p></div>
<div class="page-hero-img"><img src="<?= asset('img/gallery-01.jpg') ?>" alt="Recepção da Clínica Smile"></div>
</div></section>
<section class="section-ivory"><div class="site-container">
<?php foreach ($specialties as $index => $spec): $list = $proceduresBySpec[(int)$spec['id']] ?? [];
[$specPhoto, $specAlt] = $specPhotoBySlug[$spec['slug'] ?? ''] ?? [$specPhotoFallback[$index % count($specPhotoFallback)], 'Atendimento na Clínica Smile'];
if (isset($usedSpecPhotos[$specPhoto])) {
    foreach ($specPhotoFallback as $candidate) { if (!isset($usedSpecPhotos[$candidate])) { $specPhoto = $candidate; break; } }
}
$usedSpecPhotos[$specPhoto] = true; ?>
<article class="split reveal" style="margin-bottom:4rem;<?= $index % 2 ? 'direction:rtl' : '' ?>">
<div class="split-img"><img src="<?= asset('img/' . $specPhoto) ?>" alt="<?= e($specAlt) ?>" loading="lazy"></div>
<div style="direction:ltr"><div class="pillar-num"><?= str_pad((string)($index+1),2,'0',STR_PAD_LEFT) ?></div>
<h2 class="section-title" style="font-size:2.2rem"><?= e($spec['name']) ?></h2>
<p style="color:var(--bronze-deep);font-weight:600"><?= e($spec['subtitle']) ?></p>
<p class="section-subtitle"><?= e($spec['description']) ?></p>
<?php if (!empty($list)): ?><div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem">
<?php foreach ($list as $p): ?><a href="<?= url('/agendamento?procedimento=' . (int)$p['id']) ?>" class="filter-pill"><?= e($p['name']) ?></a><?php endforeach; ?>
</div><?php endif; ?></div></article>
<?php endforeach; ?>
</div></section>
