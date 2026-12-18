<?php
// Foto por slug estável (parte local do e-mail do seed), conferida visualmente
// quanto ao gênero da pessoa retratada — não depende do ID no banco:
// team-01 mulher, team-02 homem, team-03 homem, team-04 mulher, team-05 mulher.
$teamPhotosBySlug = [
    'helena.vasconcelos' => 'team-04.jpg',
    'henrique.alencastro' => 'team-03.jpg',
    'camila.montenegro' => 'team-01.jpg',
    'rafael.nogueira' => 'team-02.jpg',
    'beatriz.monteiro' => 'team-05.jpg',
];
$teamDims = ['team-01.jpg'=>[1000,1333],'team-02.jpg'=>[1000,1333],'team-03.jpg'=>[1000,1333],'team-04.jpg'=>[1000,1333],'team-05.jpg'=>[1344,1792]];
$teamPhotoFor = static function (array $prof) use ($teamPhotosBySlug): string {
    $slug = strtolower(strtok((string) ($prof['email'] ?? ''), '@') ?: '');
    if (isset($teamPhotosBySlug[$slug])) {
        return $teamPhotosBySlug[$slug];
    }
    // Profissional fora do seed: fallback coerente com o tratamento (Dra./Dr.).
    return preg_match('/^Dr\./u', (string) ($prof['name'] ?? '')) ? 'team-03.jpg' : 'team-01.jpg';
};
?>
<section class="page-hero"><div class="site-container">
<span class="eyebrow">Corpo clínico</span><h1>Nossa equipe</h1>
<p>Especialistas demonstrativos dedicados à odontologia de precisão e ao atendimento multidisciplinar integrado.</p>
</div></section>
<section class="section-ivory"><div class="site-container">
<div class="team-grid team-page-grid">
<?php foreach ($professionals as $prof): ?>
<?php $teamFile = $teamPhotoFor($prof); [$tw, $th] = $teamDims[$teamFile] ?? [1000, 1333]; ?>
<article class="team-card reveal">
<div class="team-photo"><img src="<?= asset('img/' . $teamFile) ?>" alt="Retrato ilustrativo de <?= e($prof['name']) ?>, <?= e($prof['title']) ?>" width="<?= $tw ?>" height="<?= $th ?>" loading="lazy" decoding="async"></div>
<div class="team-body"><span class="team-role"><?= e($prof['title']) ?></span>
<h2><?= e($prof['name']) ?></h2>
<p><?= e($prof['bio']) ?></p>
<p class="team-meta"><?= e($prof['cro_code']) ?> · Expediente <?= e($prof['work_start']) ?> – <?= e($prof['work_end']) ?></p>
<a class="team-cta" href="<?= url('/agendamento') ?>" aria-label="Agendar avaliação com <?= e($prof['name']) ?>">Agendar com a equipe →</a>
</div></article>
<?php endforeach; ?>
</div></div></section>
