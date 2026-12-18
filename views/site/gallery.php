<?php $photos=[
['gallery-01.jpg','Recepção da clínica'],['gallery-02.jpg','Paciente e dentista na suíte'],
['gallery-03.jpg','Suíte de atendimento odontológico'],['proc-avaliacao.jpg','Avaliação e diagnóstico'],
['gallery-04.jpg','Cuidado em cada detalhe'],['sobre-ambiente.jpg','Consultório privativo'],
['proc-aparelho.jpg','Aparelho ortodôntico'],['proc-alinhadores.jpg','Alinhadores transparentes'],
['gallery-06.jpg','Consulta com especialista'],['cta-final.jpg','Sua próxima consulta']]; ?>
<section class="page-hero"><div class="site-container">
<span class="eyebrow">Galeria</span><h1>Um espaço pensado<br>para respirar.</h1>
<p>Imagens demonstrativas do ambiente e da experiência Smile. Toque em uma foto para ampliar.</p>
</div></section>
<section class="section-ivory"><div class="site-container">
<div class="gallery-grid">
<?php foreach ($photos as [$file,$caption]): ?>
<button type="button" class="gallery-item reveal" data-lightbox-item data-full="<?= asset('img/' . $file) ?>" data-caption="<?= e($caption) ?>" aria-label="Ampliar: <?= e($caption) ?>">
<img src="<?= asset('img/' . $file) ?>" alt="<?= e($caption) ?>" loading="lazy"><span class="gallery-cap"><?= e($caption) ?></span>
</button>
<?php endforeach; ?>
</div></div></section>
<div class="lightbox" data-lightbox role="dialog" aria-modal="true" aria-label="Foto ampliada" aria-hidden="true">
<figure style="margin:0"><img src="" alt=""><figcaption></figcaption></figure>
<button type="button" class="lightbox-close" aria-label="Fechar">×</button>
<button type="button" class="lightbox-prev" aria-label="Foto anterior">‹</button>
<button type="button" class="lightbox-next" aria-label="Próxima foto">›</button>
</div>
