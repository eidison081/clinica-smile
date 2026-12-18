<?php $teamPhotos=[1=>'team-05.jpg',2=>'team-01.jpg',3=>'team-04.jpg',4=>'team-02.jpg',5=>'team-03.jpg']; ?>
<section class="page-hero"><div class="site-container">
<span class="eyebrow">Corpo clínico</span><h1>Nossa equipe</h1>
<p>Especialistas demonstrativos dedicados à odontologia de precisão e ao atendimento multidisciplinar integrado.</p>
</div></section>
<section class="section-ivory"><div class="site-container">
<div class="team-grid team-page-grid">
<?php foreach ($professionals as $prof): ?>
<article class="team-card reveal">
<div class="team-photo"><img src="<?= asset('img/' . ($teamPhotos[(int)$prof['id']] ?? 'team-03.jpg')) ?>" alt="Retrato de <?= e($prof['name']) ?>" loading="lazy"></div>
<div class="team-body"><span class="team-role"><?= e($prof['title']) ?></span>
<h3><?= e($prof['name']) ?></h3>
<p><?= e($prof['bio']) ?></p>
<p style="font-size:.8rem"><?= e($prof['cro_code']) ?> · Expediente <?= e($prof['work_start']) ?> – <?= e($prof['work_end']) ?></p>
<a href="<?= url('/agendamento') ?>" style="color:var(--bronze-deep);font-weight:600">Agendar com a equipe →</a>
</div></article>
<?php endforeach; ?>
</div></div></section>
