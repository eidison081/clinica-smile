<?php
/** Blocos +45% da área do cliente. @var array $details @var string $whatsappUrl */
$stepStatus = ['done' => 'Realizada', 'current' => 'Etapa atual', 'pending' => 'Pendente'];
?>
<nav class="mc-nav" aria-label="Seções da sua área">
    <a href="#plano">Plano de tratamento</a>
    <a href="#financeiro">Financeiro</a>
    <a href="#documentos">Documentos</a>
    <a href="#historico">Histórico</a>
    <a href="#remarcar">Remarcar</a>
    <a href="#preparacao">Preparação</a>
    <a href="#pos">Pós-procedimento</a>
    <a href="#simulador">Simulador</a>
    <a href="#avaliacao">Avaliação</a>
</nav>

<article class="mc-card mc-block" id="plano">
    <div class="mc-block-head">
        <div>
            <h3>Plano de tratamento por etapas</h3>
            <p class="mc-muted">Aprove cada etapa para registrar seu aceite. Próximo retorno de manutenção sugerido: <strong><?= format_date($details['next_return_date']) ?></strong>.</p>
        </div>
    </div>
    <ol class="mc-steps">
        <?php foreach ($details['treatment_steps'] as $i => $step): ?>
            <li class="mc-step is-<?= e($step['status']) ?>">
                <span class="mc-step-num" aria-hidden="true"><?= $step['status'] === 'done' ? '✓' : ($i + 1) ?></span>
                <div class="mc-step-main">
                    <p class="mc-step-title"><strong><?= e($step['title']) ?></strong>
                        <span class="mc-tag"><?= e($stepStatus[$step['status']] ?? $step['status']) ?></span></p>
                    <p><?= e($step['description']) ?></p>
                    <p class="mc-muted"><?= format_date($step['scheduled_date']) ?><?= $step['scheduled_time'] ? ' às ' . e($step['scheduled_time']) : '' ?> · com <?= e($step['professional_name']) ?></p>
                    <?php if (!empty($step['approved_at'])): ?>
                        <p class="mc-approved">✓ Aprovada por você em <?= format_date(substr((string) $step['approved_at'], 0, 10)) ?></p>
                    <?php else: ?>
                        <form method="POST" action="<?= url('/minha-consulta/etapas/' . (int) $step['id'] . '/aprovar') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn mc-small-btn">Aprovar esta etapa</button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>

    <h4 class="mc-subtitle">Linha do tempo do tratamento</h4>
    <ol class="mc-journey" aria-label="Avaliação, planejamento, execução e revisão">
        <?php foreach ($details['treatment_timeline'] as $phase): ?>
            <li class="is-<?= e($phase['status']) ?>">
                <span class="mc-journey-dot" aria-hidden="true"><?= $phase['status'] === 'done' ? '✓' : '' ?></span>
                <strong><?= e($phase['phase']) ?></strong>
                <span><?= e($phase['title']) ?></span>
                <span class="mc-muted"><?= format_date($phase['date']) ?> às <?= e($phase['time']) ?> · <?= e($phase['professional']) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
</article>

<article class="mc-card mc-block" id="documentos">
    <h3>Meus documentos</h3>
    <p class="mc-muted">Receituário, atestado, orientações e garantia — cada um com código de verificação e versão para imprimir.</p>
    <ul class="mc-docs">
        <?php foreach ($details['documents'] as $doc): ?>
            <li>
                <div>
                    <strong><?= e($doc['title']) ?></strong>
                    <span class="mc-muted"><?= format_date($doc['issued_date']) ?> · verificação <?= e($doc['verification_code']) ?></span>
                </div>
                <a class="btn mc-small-btn" href="<?= url('/minha-consulta/documentos/' . (int) $doc['id']) ?>">Abrir / imprimir</a>
            </li>
        <?php endforeach; ?>
    </ul>
</article>

<article class="mc-card mc-block" id="historico">
    <h3>Histórico de consultas</h3>
    <p class="mc-muted">Tudo o que já foi feito e registrado na sua jornada. Retorno de manutenção sugerido: <strong><?= format_date($details['next_return_date']) ?></strong>.</p>
    <?php if (!empty($details['history'])): ?>
        <ul class="mc-history">
            <?php foreach ($details['history'] as $item): ?>
                <li>
                    <span class="mc-history-date"><?= format_date($item['date']) ?><?= $item['time'] ? '<br>' . e($item['time']) : '' ?></span>
                    <span class="mc-history-main"><strong><?= e($item['title']) ?></strong>
                        <?php if ($item['detail']): ?><span class="mc-muted"><?= e($item['detail']) ?></span><?php endif; ?>
                    </span>
                    <span class="mc-tag"><?= e($item['status']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="mc-muted">Nenhum registro ainda.</p>
    <?php endif; ?>
</article>

<article class="mc-card mc-block" id="remarcar">
    <h3>Remarcar ou cancelar</h3>
    <?php if (in_array($details['status'], ['Cancelado', 'Realizado', 'Faltou'], true)): ?>
        <p>Esta consulta está como <strong><?= e($details['status']) ?></strong> e não pode ser alterada por aqui. Fale com a clínica pelo WhatsApp para um novo horário.</p>
        <p><a class="btn mc-small-btn" href="<?= e($whatsappUrl) ?>" target="_blank" rel="noopener">Falar no WhatsApp</a></p>
    <?php else: ?>
        <p class="mc-muted">Escolha uma data para ver os horários realmente livres de <?= e($details['professional_name']) ?> e confirme a remarcação. Sem custo e sem precisar ligar.</p>
        <form method="GET" action="<?= url('/minha-consulta') ?>" class="mc-inline-form">
            <div class="field-group">
                <label for="mc-reschedule-date">Nova data</label>
                <input id="mc-reschedule-date" name="remarcar_data" type="date" class="field-control"
                       value="<?= e($rescheduleDate) ?>" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" required>
            </div>
            <button type="submit" class="btn mc-small-btn">Ver horários livres</button>
        </form>
        <?php if (!empty($rescheduleSlots)): ?>
            <form method="POST" action="<?= url('/minha-consulta/remarcar') ?>" class="mc-inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="date" value="<?= e($rescheduleDate) ?>">
                <div class="field-group">
                    <label for="mc-reschedule-time">Horário livre em <?= format_date($rescheduleDate) ?></label>
                    <select id="mc-reschedule-time" name="time" class="field-control" required>
                        <?php foreach ($rescheduleSlots as $slot): ?>
                            <option value="<?= e($slot['time']) ?>"><?= e($slot['time']) ?>–<?= e($slot['end_time']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary mc-small-btn">Confirmar remarcação</button>
            </form>
        <?php else: ?>
            <p class="mc-muted" role="status">Nenhum horário livre em <?= format_date($rescheduleDate) ?>. Tente outra data.</p>
        <?php endif; ?>
        <form method="POST" action="<?= url('/minha-consulta/cancelar') ?>" class="mc-cancel-form"
              data-confirm="Cancelar sua consulta de <?= e($details['procedure_name']) ?>?">
            <?= csrf_field() ?>
            <button type="submit" class="btn mc-cancel-btn">Cancelar esta consulta</button>
        </form>
    <?php endif; ?>
</article>

<div class="mc-two">
    <article class="mc-card mc-block" id="preparacao">
        <h3>Preparação para a consulta</h3>
        <p class="mc-muted"><strong><?= (int) $details['checklist_done'] ?> de <?= count($details['checklist']) ?></strong> itens prontos para <?= e($details['procedure_name']) ?>.</p>
        <div class="mc-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($details['checklist']) ?>" aria-valuenow="<?= (int) $details['checklist_done'] ?>" aria-label="Itens de preparação concluídos">
            <span style="width:<?= count($details['checklist']) ? round($details['checklist_done'] / count($details['checklist']) * 100) : 0 ?>%"></span>
        </div>
        <form method="POST" action="<?= url('/minha-consulta/checklist') ?>">
            <?= csrf_field() ?>
            <ul class="mc-checklist">
                <?php foreach ($details['checklist'] as $item): ?>
                    <li>
                        <label>
                            <input type="checkbox" name="items[]" value="<?= (int) $item['id'] ?>" <?= (int) $item['done'] === 1 ? 'checked' : '' ?>>
                            <span><?= e($item['label']) ?></span>
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <button type="submit" class="btn btn-primary mc-small-btn">Salvar preparação</button>
        </form>
    </article>

    <article class="mc-card mc-block" id="pos">
        <h3>Pós-procedimento guiado</h3>
        <p><strong>Para o seu procedimento:</strong> <?= e($details['post_care']['specific']) ?></p>
        <ol class="mc-post-days">
            <?php foreach ($details['post_care']['days'] as [$when, $what]): ?>
                <li><strong><?= e($when) ?></strong><span><?= e($what) ?></span></li>
            <?php endforeach; ?>
        </ol>
        <div class="mc-post-grid">
            <div>
                <h4>É normal</h4>
                <ul><?php foreach ($details['post_care']['normal'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
            </div>
            <div class="mc-alerts">
                <h4>Sinal de alerta</h4>
                <ul><?php foreach ($details['post_care']['alerts'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?></ul>
            </div>
        </div>
        <p><a class="btn mc-small-btn mc-whats-solid" href="<?= e(clinic_whatsapp_url('Olá, Clínica Smile! Sou ' . $details['patient_name'] . ' (código ' . $details['code'] . ') e preciso de orientação no pós-procedimento de ' . $details['procedure_name'] . '.')) ?>" target="_blank" rel="noopener">Pedir orientação no WhatsApp</a></p>
    </article>
</div>

<article class="mc-card mc-block" id="simulador">
    <h3>Simulador do seu sorriso</h3>
    <p class="mc-muted">Arraste o controle para comparar antes e depois do planejamento de <?= e($details['procedure_name']) ?>. Imagem demonstrativa do acervo da clínica — seu resultado é planejado individualmente.</p>
    <div class="mc-sim" data-mc-sim style="--mc-sim-pos:50%">
        <img class="mc-sim-after" src="<?= asset('img/antes-depois-depois.jpg') ?>" alt="Depois — sorriso demonstrativo após planejamento estético" width="960" height="1200" loading="lazy" decoding="async">
        <img class="mc-sim-before" src="<?= asset('img/antes-depois-antes.jpg') ?>" alt="Antes — sorriso demonstrativo antes do planejamento estético" width="960" height="1200" loading="lazy" decoding="async">
        <span class="mc-sim-label mc-sim-label-before" aria-hidden="true">Antes</span>
        <span class="mc-sim-label mc-sim-label-after" aria-hidden="true">Depois</span>
        <span class="mc-sim-line" aria-hidden="true"></span>
    </div>
    <label class="mc-sim-control" for="mc-sim-range">Comparar antes e depois
        <input id="mc-sim-range" type="range" min="0" max="100" value="50" step="1"
               aria-valuetext="Metade antes, metade depois">
    </label>
</article>

<article class="mc-card mc-block" id="avaliacao">
    <h3>Avalie sua experiência</h3>
    <?php if (!empty($details['reviews'])): ?>
        <ul class="mc-reviews">
            <?php foreach ($details['reviews'] as $review): ?>
                <li>
                    <span class="mc-stars" aria-label="<?= (int) $review['rating'] ?> de 5 estrelas"><?= str_repeat('★', (int) $review['rating']) . str_repeat('☆', 5 - (int) $review['rating']) ?></span>
                    <span><?= e($review['comment']) ?></span>
                    <span class="mc-muted"><?= format_date(substr((string) $review['created_at'], 0, 10)) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <form method="POST" action="<?= url('/minha-consulta/avaliacao') ?>" class="mc-review-form">
        <?= csrf_field() ?>
        <fieldset>
            <legend>Sua nota</legend>
            <div class="mc-rating">
                <?php for ($n = 1; $n <= 5; $n++): ?>
                    <label>
                        <input type="radio" name="rating" value="<?= $n ?>" <?= $n === 5 ? 'checked' : '' ?> required>
                        <span aria-hidden="true"><?= $n ?> ★</span>
                        <span class="mc-sr"><?= $n ?> de 5</span>
                    </label>
                <?php endfor; ?>
            </div>
        </fieldset>
        <div class="field-group">
            <label for="mc-review-comment">Comentário (opcional)</label>
            <textarea id="mc-review-comment" name="comment" class="field-control" rows="3" maxlength="600"
                      placeholder="Como foi seu atendimento?"></textarea>
        </div>
        <button type="submit" class="btn btn-primary mc-small-btn">Enviar avaliação</button>
    </form>
</article>

<script nonce="<?= e(\App\Core\Response::cspNonce()) ?>">
(function () {
  var range = document.getElementById('mc-sim-range');
  var sim = document.querySelector('[data-mc-sim]');
  if (!range || !sim) return;
  range.addEventListener('input', function () {
    sim.style.setProperty('--mc-sim-pos', range.value + '%');
    range.setAttribute('aria-valuetext', range.value + '% antes, ' + (100 - range.value) + '% depois');
  });
})();
</script>
