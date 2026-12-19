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
// Foto editorial por slug do procedimento (fallback rotativo p/ slugs novos)
$procPhotoBySlug = [
    'avaliacao-odontologica'=>'proc-avaliacao.jpg','limpeza'=>'proc-limpeza.jpg','restauracoes'=>'proc-carie.jpg',
    'extracao-dentaria'=>'proc-extracao.jpg','alinhadores'=>'proc-alinhadores.jpg','aparelho-fixo'=>'proc-aparelho.jpg',
    'lentes-dentais'=>'sorriso-detalhe.jpg','facetas'=>'proc-facetas.jpg','clareamento'=>'proc-clareamento.jpg',
    'implantes'=>'proc-implante.jpg','harmonizacao-facial'=>'antes-depois-depois.jpg','toxina-botulinica-botox'=>'proc-botox.jpg',
];
$procPhotos = ['gallery-01.jpg','gallery-05.jpg','og-share.jpg','sobre-ambiente.jpg','gallery-03.jpg','gallery-06.jpg'];
$usedFeaturedPhotos = [];
// Dimensões reais dos arquivos (sorriso-detalhe é quadrado, os proc-* são 3:2)
$procDims = ['sorriso-detalhe.jpg'=>[1600,1600]];
// Grade editorial de procedimentos: IDs reais do banco demo/seed
// (6 aparelho fixo, 2 limpeza, 10 clareamento, 9 facetas, 17 botox/HOF,
//  4 extrações, 3 restaurações/cárie, 11 implantes)
$photoGrid = [
    ['proc-aparelho.jpg', 6, 'Aparelho fixo estético', 'Detalhe ilustrativo de aparelho ortodôntico estético em sorriso alinhado'],
    ['proc-limpeza.jpg', 2, 'Limpeza ultrassônica', 'Imagem ilustrativa de profilaxia e polimento dental em suíte privativa'],
    ['proc-clareamento.jpg', 10, 'Clareamento Signature', 'Imagem ilustrativa de clareamento dental supervisionado'],
    ['proc-facetas.jpg', 9, 'Facetas cerâmicas', 'Detalhe ilustrativo de facetas cerâmicas artesanais em sorriso natural'],
    ['proc-botox.jpg', 17, 'Toxina botulínica (Botox)', 'Imagem ilustrativa de aplicação facial precisa de toxina botulínica'],
    ['proc-extracao.jpg', 4, 'Extrações minimamente invasivas', 'Imagem ilustrativa de cirurgia oral minimamente invasiva'],
    ['proc-carie.jpg', 3, 'Restaurações estéticas', 'Detalhe ilustrativo de restauração estética em resina imperceptível'],
    ['proc-implante.jpg', 11, 'Implantes guiados 3D', 'Imagem ilustrativa de planejamento digital de implante guiado'],
];
?>
<section class="hero">
  <div class="site-container hero-grid">
    <div>
      <span class="eyebrow">Odontologia &amp; estética facial</span>
      <h1 class="hero-title">Sorrisos e rostos com a assinatura da <em>naturalidade</em>.</h1>
      <p class="hero-lead">Odontologia de alta complexidade e estética facial em um ambiente privativo, com planejamento individual: sem pressa, sem excessos.</p>
      <div class="hero-cta-row">
        <a href="<?= url('/agendamento') ?>" class="btn btn-primary">Agendar avaliação</a>
        <a href="<?= url('/procedimentos') ?>" class="btn btn-outline">Conhecer procedimentos</a>
      </div>
      <div class="hero-proof">
        <div class="hero-proof-dots" aria-hidden="true">
          <img src="<?= asset('img/team-04.jpg') ?>" alt="" width="1000" height="1333" decoding="async"><img src="<?= asset('img/team-02.jpg') ?>" alt="" width="1000" height="1333" decoding="async"><img src="<?= asset('img/team-01.jpg') ?>" alt="" width="1000" height="1333" decoding="async">
        </div>
        <span><strong>5 especialistas</strong> · atendimento privativo, um paciente por vez</span>
      </div>
    </div>
    <div class="hero-visual">
      <div class="hero-visual-main"><img src="<?= asset('img/hero-rosto.jpg') ?>" alt="Dentista de jaleco sorrindo em consultório odontológico da Clínica Smile" width="1408" height="1760" fetchpriority="high" decoding="async"></div>
      <div class="hero-badge">Avaliação individual</div>
    </div>
  </div>
</section>

<section class="trust-bar" aria-label="Diferenciais da clínica">
  <div class="site-container trust-bar-inner">
    <div class="trust-item"><strong>Tomografia 3D</strong><span>Diagnóstico preciso antes de tratar</span></div>
    <div class="trust-item"><strong>Scanner intraoral</strong><span>Sem moldes desconfortáveis</span></div>
    <div class="trust-item"><strong>Suítes privativas</strong><span>Sigilo e calma em cada consulta</span></div>
    <div class="trust-item"><strong>21 protocolos</strong><span>Odontologia e estética facial integradas</span></div>
  </div>
</section>

<section class="section-ivory">
  <div class="site-container">
    <div class="section-header reveal">
      <div><span class="eyebrow">Três pilares</span><h2 class="section-title">Cuidado completo,<br>sem exagero.</h2></div>
      <p class="section-subtitle">Saúde, sorriso e rosto tratados como um conjunto — porque naturalidade não se compra em pacote, se planeja.</p>
    </div>
    <div class="pillar-grid">
      <article class="pillar reveal"><div class="pillar-num">01</div><h3>Odontologia</h3><p>Prevenção, implantes guiados e reabilitação com tecnologia digital e protocolos minimamente invasivos.</p></article>
      <article class="pillar reveal"><div class="pillar-num">02</div><h3>Estética do sorriso</h3><p>Lentes, facetas e clareamento desenhados para o seu rosto — luminosidade sem aspecto artificial.</p></article>
      <article class="pillar reveal"><div class="pillar-num">03</div><h3>Estética facial</h3><p>Harmonização discreta e responsável, sempre a serviço da expressão natural, nunca contra ela.</p></article>
    </div>
  </div>
</section>

<section class="section-linen">
  <div class="site-container split">
    <div class="split-img reveal"><img src="<?= asset('img/hero-clinica.jpg') ?>" alt="Consultório odontológico privativo da Clínica Smile, com cadeira e luz clínica" width="1600" height="900" loading="lazy" decoding="async"></div>
    <div class="reveal">
      <span class="eyebrow">A experiência Smile</span>
      <p class="quote">“Você entra com uma dúvida e sai com um plano — claro, honesto e no seu tempo.”</p>
      <p class="section-subtitle">Nada de salas de espera lotadas ou decisões apressadas. A primeira consulta é uma conversa: entendemos seu histórico, seus medos e o resultado que faz sentido para você.</p>
      <p><a href="<?= url('/sobre') ?>" class="btn btn-outline">Conhecer a clínica</a></p>
    </div>
  </div>
</section>

<section class="section-ivory ba-section" aria-labelledby="ba-title">
  <div class="site-container">
    <div class="section-header reveal">
      <div><span class="eyebrow">Prova de confiança</span><h2 class="section-title" id="ba-title">Naturalidade que<br>se percebe no detalhe</h2></div>
      <p class="section-subtitle">Arraste o controle e compare. As imagens ao lado são demonstrativas: cada plano é desenhado para o seu rosto, sem promessa de resultado idêntico.</p>
    </div>
    <div class="ba-layout">
      <figure class="ba-slider reveal" data-ba-slider style="--ba-pos:50%">
        <img class="ba-img ba-img-after" src="<?= asset('img/antes-depois-depois.jpg') ?>" alt="Depois, imagem demonstrativa/ilustrativa: a mesma modelo com sorriso aberto, mostrando os dentes" width="960" height="1200" loading="lazy" decoding="async">
        <img class="ba-img ba-img-before" src="<?= asset('img/antes-depois-antes.jpg') ?>" alt="Antes, imagem demonstrativa/ilustrativa: a mesma modelo com sorriso contido, sem mostrar os dentes" width="960" height="1200" loading="lazy" decoding="async">
        <span class="ba-chip ba-chip-before" aria-hidden="true">Antes</span>
        <span class="ba-chip ba-chip-after" aria-hidden="true">Depois</span>
        <span class="ba-handle" aria-hidden="true"></span>
        <span class="ba-demo-badge">Imagem demonstrativa/ilustrativa</span>
        <label class="visually-hidden" for="ba-range">Comparar antes e depois (imagem demonstrativa)</label>
        <input class="ba-range" id="ba-range" type="range" min="0" max="100" step="1" value="50"
               aria-label="Comparar antes e depois, imagem demonstrativa: use as setas do teclado ou arraste para revelar"
               aria-describedby="ba-hint">
        <figcaption id="ba-hint">Imagem demonstrativa/ilustrativa — não representa paciente real nem garante resultado. Use as setas ← → ou arraste para comparar.</figcaption>
      </figure>
      <div class="ba-numbers reveal" aria-label="Números e diferenciais da clínica">
        <div class="ba-number"><strong>5</strong><span>especialistas dedicados, um paciente por vez</span></div>
        <div class="ba-number"><strong>21</strong><span>protocolos de odontologia e estética facial</span></div>
        <div class="ba-number"><strong>Avaliação individual</strong><span>diagnóstico e plano antes de qualquer procedimento</span></div>
        <div class="ba-number"><strong>Suítes privativas</strong><span>sigilo e calma em cada consulta</span></div>
        <a href="<?= url('/agendamento') ?>" class="btn btn-primary">Agendar avaliação</a>
      </div>
    </div>
  </div>
</section>

<section class="section-ivory">
  <div class="site-container">
    <div class="section-header reveal">
      <div><span class="eyebrow">Procedimentos em destaque</span><h2 class="section-title">Protocolos mais<br>procurados</h2></div>
      <a href="<?= url('/procedimentos') ?>" class="btn btn-outline">Ver catálogo completo</a>
    </div>
    <div class="proc-grid">
      <?php foreach (array_slice($featuredProcedures, 0, 6) as $i => $proc): ?>
      <article class="proc-card reveal">
        <?php
        $procFile = $procPhotoBySlug[$proc['slug'] ?? ''] ?? null;
        if ($procFile === null || isset($usedFeaturedPhotos[$procFile])) {
            $procFile = null;
            foreach ($procPhotos as $candidate) { if (!isset($usedFeaturedPhotos[$candidate])) { $procFile = $candidate; break; } }
            $procFile ??= 'gallery-01.jpg';
        }
        $usedFeaturedPhotos[$procFile] = true;
        [$pw, $ph] = $procDims[$procFile] ?? [1200, 800]; ?><div class="proc-card-img"><img src="<?= asset('img/' . $procFile) ?>" alt="Imagem ilustrativa de <?= e(str_lower($proc['name'])) ?>" width="<?= $pw ?>" height="<?= $ph ?>" loading="lazy" decoding="async"></div>
        <div class="proc-card-body">
          <span class="eyebrow"><?= e($proc['category_name'] ?? 'Protocolo Smile') ?></span>
          <h3><?= e($proc['name']) ?></h3>
          <p><?= e($proc['short_description'] ?? $proc['description'] ?? '') ?></p>
          <div class="proc-meta"><span><?= (int) $proc['duration_minutes'] ?> min · Investimento definido após avaliação</span><a href="<?= url('/agendamento?procedimento=' . (int) $proc['id']) ?>">Agendar →</a></div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-linen photo-grid-section" aria-labelledby="photo-grid-title">
  <div class="site-container">
    <div class="section-header reveal">
      <div><span class="eyebrow">Em imagens</span><h2 class="section-title" id="photo-grid-title">Procedimentos,<br>de perto</h2></div>
      <p class="section-subtitle">Um olhar editorial sobre os cuidados mais procurados — imagens ilustrativas. Toque em Agendar e o procedimento já vem pré-selecionado.</p>
    </div>
    <div class="cascade-grid" data-cascade>
      <?php foreach ($photoGrid as $i => [$file, $procId, $label, $alt]): ?>
      <article class="cascade-item" style="--i:<?= $i ?>">
        <div class="cascade-img"><img src="<?= asset('img/' . $file) ?>" alt="<?= e($alt) ?>" width="1200" height="800" loading="lazy" decoding="async"></div>
        <div class="cascade-body">
          <h3><?= e($label) ?></h3>
          <a href="<?= url('/agendamento?procedimento=' . $procId) ?>" aria-label="Agendar <?= e(str_lower($label)) ?>">Agendar →</a>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-linen">
  <div class="site-container">
    <div class="section-header reveal">
      <div><span class="eyebrow">Corpo clínico</span><h2 class="section-title">Quem cuida<br>de você</h2></div>
      <a href="<?= url('/equipe') ?>" class="btn btn-outline">Conhecer a equipe</a>
    </div>
    <div class="team-grid">
      <?php foreach ($professionals as $prof): ?>
      <article class="team-card reveal">
        <?php $teamFile = $teamPhotoFor($prof); [$tw, $th] = $teamDims[$teamFile] ?? [1000, 1333]; ?><div class="team-photo"><img src="<?= asset('img/' . $teamFile) ?>" alt="Retrato ilustrativo de <?= e($prof['name']) ?>, <?= e($prof['title']) ?>" width="<?= $tw ?>" height="<?= $th ?>" loading="lazy" decoding="async"></div>
        <div class="team-body"><span class="team-role"><?= e($prof['title']) ?></span><h3><?= e($prof['name']) ?></h3></div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section-ivory">
  <div class="site-container">
    <div class="section-header reveal"><div><span class="eyebrow">Depoimentos demonstrativos</span><h2 class="section-title">Quem já passou<br>por aqui</h2></div></div>
    <div class="pillar-grid">
      <article class="pillar reveal"><p class="quote" style="font-size:1.35rem">“Eu tinha vergonha de sorrir em foto. Hoje sorrio sem pensar.”</p><p><strong>Paciente de lentes</strong> · depoimento demonstrativo</p></article>
      <article class="pillar reveal"><p class="quote" style="font-size:1.35rem">“Explicaram cada etapa, sem empurrar nada. Confiei.”</p><p><strong>Paciente de implante</strong> · depoimento demonstrativo</p></article>
      <article class="pillar reveal"><p class="quote" style="font-size:1.35rem">“Resultado natural: ninguém percebe o procedimento, só o sorriso.”</p><p><strong>Paciente de harmonização</strong> · depoimento demonstrativo</p></article>
    </div>
  </div>
</section>

<section class="section-linen">
  <div class="site-container">
    <div class="section-header reveal"><div><span class="eyebrow">Dúvidas frequentes</span><h2 class="section-title">Antes de agendar</h2></div></div>
    <div class="faq">
      <details><summary>A avaliação já inclui o plano de tratamento?</summary><p>Sim. Na primeira consulta fazemos o diagnóstico, ouvimos seus objetivos e apresentamos um plano individual, com etapas e investimento definidos com transparência.</p></details>
      <details><summary>Por que os valores não estão no site?</summary><p>Porque cada caso é único. O investimento depende do diagnóstico e do planejamento; publicar um preço genérico seria desonesto com você.</p></details>
      <details><summary>Posso parcelar o tratamento?</summary><p>Sim. Trabalhamos com sinal e parcelas planejadas, e você acompanha tudo com clareza desde o início.</p></details>
      <details><summary>O resultado fica natural?</summary><p>Essa é a nossa assinatura. Planejamos proporção, cor e forma para o seu rosto, sem excessos.</p></details>
    </div>
  </div>
</section>

<section class="cta-final">
  <img class="bg" src="<?= asset('img/cta-final.jpg') ?>" alt="" width="1600" height="900" loading="lazy" decoding="async">
  <div class="site-container">
    <span class="eyebrow eyebrow-light">Primeiro passo</span>
    <h2>Seu sorriso merece um plano, não uma promessa.</h2>
    <p>Agende sua avaliação e conheça, sem compromisso, o que é possível para o seu caso.</p>
    <a href="<?= url('/agendamento') ?>" class="btn btn-primary">Agendar avaliação</a>
  </div>
</section>
