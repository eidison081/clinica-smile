<?php
use App\Core\View;
/** @var array|null $details */
/** @var string|null $error */
/** @var string|null $success */
/** @var array $clinic */
$firstName = $details ? explode(' ', trim($details['patient_name']))[0] : '';
$weekday = '';
if ($details && $details['date']) {
    $names = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $weekday = $names[(int) date('w', strtotime($details['date']))] ?? '';
}
?>
<link rel="stylesheet" href="<?= asset('css/minha-consulta.css') ?>">

<section class="mc-hero">
    <div class="site-container mc-hero-inner">
        <div>
            <span class="eyebrow">Área do cliente</span>
            <h1>Minha <em>consulta.</em></h1>
            <p>Acompanhe seu procedimento, dia, horário, especialista e os valores já pagos e restantes — só você vê os seus dados.</p>
        </div>
        <ul class="mc-hero-points" aria-label="O que você encontra aqui">
            <li><strong>01</strong><span>Procedimento, data e horário</span></li>
            <li><strong>02</strong><span>Com quem você vai se consultar</span></li>
            <li><strong>03</strong><span>Sinal pago e quanto falta</span></li>
        </ul>
    </div>
</section>

<section class="mc-section">
    <div class="site-container">
        <?php if (!empty($error)): ?>
            <div class="mc-alert mc-alert-error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="mc-alert mc-alert-success" role="status"><?= e($success) ?></div>
        <?php endif; ?>

        <?php if (!$details): ?>
            <div class="mc-login-card">
                <span class="eyebrow">Acesso seguro</span>
                <h2>Entre com seu código</h2>
                <p>Use o <strong>código de acompanhamento</strong> exibido ao enviar a solicitação de agendamento e o <strong>telefone ou e-mail</strong> informados no cadastro.</p>
                <?php if (!empty($demoOpenAccess)): ?>
                    <form method="POST" action="<?= url('/minha-consulta/demonstracao') ?>" style="margin:1rem 0;">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary mc-submit">Ver demonstração da área do cliente — sem código</button>
                    </form>
                    <p class="mc-login-help">Acesso liberado para avaliação, com consulta fictícia. Clientes reais continuam entrando com o próprio código abaixo.</p>
                <?php endif; ?>
                <form method="POST" action="<?= url('/minha-consulta') ?>" class="mc-login-form">
                    <?= csrf_field() ?>
                    <div class="field-group">
                        <label for="mc-code">Código de acompanhamento</label>
                        <input id="mc-code" name="tracking_code" type="text" class="field-control"
                               placeholder="Ex.: SMILE-8K4P2QX7" autocomplete="off" required
                               aria-describedby="mc-code-hint">
                        <small id="mc-code-hint" class="mc-hint">Guarde esse código: ele é a sua chave de acesso.</small>
                    </div>
                    <div class="field-group">
                        <label for="mc-contact">Telefone ou e-mail do agendamento</label>
                        <input id="mc-contact" name="contact" type="text" class="field-control"
                               placeholder="(11) 99999-0000 ou voce@exemplo.com" autocomplete="username" required>
                    </div>
                    <button type="submit" class="btn btn-primary mc-submit">Ver minha consulta</button>
                </form>
                <p class="mc-login-help">Perdeu o código? Fale com a clínica pelo telefone <?= e($clinic['phone']) ?> ou WhatsApp <?= e($clinic['whatsapp']) ?>.</p>
                <p class="mc-login-help">Ainda não agendou? <a href="<?= url('/agendamento') ?>">Solicite seu horário</a> e receba seu código.</p>
            </div>
        <?php else: ?>
            <div class="mc-panel">
                <div class="mc-panel-head">
                    <div>
                        <span class="eyebrow">Olá, <?= e($firstName) ?> · <?= e($details['patient_name']) ?></span>
                        <h2><?= e($details['procedure_name']) ?></h2>
                        <p class="mc-code-line">Código de acompanhamento <strong><?= e($details['code']) ?></strong></p>
                    </div>
                    <div class="mc-head-actions">
                        <span class="mc-status mc-status-<?= e(strtolower(str_replace(' ', '-', $details['status']))) ?>"><?= e($details['status']) ?></span>
                        <form method="POST" action="<?= url('/minha-consulta/sair') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn mc-logout">Sair</button>
                        </form>
                    </div>
                </div>

                <article class="mc-confirmation" aria-label="Confirmação da sua consulta">
                    <div class="mc-confirmation-seal" aria-hidden="true"><?= $details['status'] === 'Confirmado' || $details['status'] === 'Realizado' ? '✓' : '◷' ?></div>
                    <div class="mc-confirmation-main">
                        <span class="eyebrow">Confirmação</span>
                        <h3><?= e($details['confirmation_title']) ?></h3>
                        <p><?= e($details['confirmation_text']) ?></p>
                        <p class="mc-confirmation-summary">
                            <strong><?= e($details['procedure_name']) ?></strong> ·
                            <?= e(ucfirst($weekday)) ?>, <?= format_date($details['date']) ?> às <?= e($details['time']) ?> ·
                            com <?= e($details['professional_name']) ?> ·
                            <?= e($clinic['address']) ?>
                        </p>
                        <ol class="mc-timeline" aria-label="Andamento da sua consulta">
                            <?php foreach ($details['timeline'] as $step): ?>
                                <li class="<?= $step['done'] ? 'is-done' : '' ?><?= $step['current'] ? ' is-current' : '' ?>"<?= $step['current'] ? ' aria-current="step"' : '' ?>>
                                    <span class="mc-timeline-dot" aria-hidden="true"><?= $step['done'] ? '✓' : '' ?></span>
                                    <span><?= e($step['label']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <div class="mc-confirmation-actions">
                            <a class="btn btn-primary" href="<?= url('/minha-consulta/calendario.ics') ?>">Adicionar à agenda</a>
                            <button type="button" class="btn mc-print-btn" data-print-confirmation>Imprimir confirmação</button>
                            <a class="btn mc-whats-btn" href="<?= e($whatsappUrl ?? clinic_whatsapp_url()) ?>" target="_blank" rel="noopener">Falar no WhatsApp</a>
                        </div>
                        <p class="mc-muted mc-note">Use o assistente no cantinho para perguntar o que está marcado ou quanto falta. Você também pode remarcar ou cancelar aqui embaixo, vendo os horários livres.</p>
                    </div>
                </article>

                <div class="mc-grid">
                    <article class="mc-card">
                        <h3>Quando</h3>
                        <p class="mc-big"><?= format_date($details['date']) ?></p>
                        <p><?= e(ucfirst($weekday)) ?> · às <?= e($details['time']) ?><?= $details['end_time'] ? '–' . e($details['end_time']) : '' ?></p>
                        <p class="mc-muted">Duração estimada: <?= (int) $details['duration_minutes'] ?> minutos</p>
                    </article>
                    <article class="mc-card">
                        <h3>Com quem</h3>
                        <p class="mc-big"><?= e($details['professional_name']) ?></p>
                        <?php if ($details['professional_title']): ?>
                            <p><?= e($details['professional_title']) ?></p>
                        <?php endif; ?>
                        <p class="mc-muted"><?= e($clinic['address']) ?></p>
                    </article>
                    <article class="mc-card">
                        <h3>Situação</h3>
                        <p class="mc-big"><?= e($details['status']) ?></p>
                        <p class="mc-muted">
                            <?php if ($details['status'] === 'Solicitado'): ?>
                                Sua solicitação foi recebida. A equipe confirmará o horário com você.
                            <?php elseif ($details['status'] === 'Confirmado'): ?>
                                Horário confirmado. Chegue alguns minutos antes, por favor.
                            <?php elseif ($details['status'] === 'Realizado'): ?>
                                Consulta realizada. Obrigado pela confiança.
                            <?php elseif ($details['status'] === 'Cancelado'): ?>
                                Esta solicitação foi cancelada. Fale com a clínica para remarcar.
                            <?php else: ?>
                                Não registramos sua presença. Fale com a clínica para remarcar.
                            <?php endif; ?>
                        </p>
                    </article>
                </div>

                <article class="mc-card mc-finance" id="financeiro">
                    <div class="mc-finance-head">
                        <h3>Valores do seu tratamento</h3>
                        <?php if ($details['financial_status']): ?>
                            <span class="mc-status"><?= e($details['financial_status']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($details['contract']): ?>
                        <div class="mc-money-grid">
                            <div>
                                <span>Valor total</span>
                                <strong><?= money($details['total']) ?></strong>
                            </div>
                            <div>
                                <span>Sinal / já pago</span>
                                <strong class="mc-paid"><?= money($details['paid']) ?></strong>
                            </div>
                            <div>
                                <span>Quanto falta</span>
                                <strong class="mc-balance"><?= money($details['balance']) ?></strong>
                            </div>
                        </div>
                        <?php if (!empty($details['payments'])): ?>
                            <h4>Pagamentos registrados</h4>
                            <ul class="mc-payments">
                                <?php foreach ($details['payments'] as $payment): ?>
                                    <li>
                                        <span><?= format_date($payment['payment_date']) ?> · <?= e(payment_method_label($payment['payment_method'])) ?><?= $payment['notes'] ? ' · ' . e($payment['notes']) : '' ?></span>
                                        <strong><?= money($payment['amount']) ?></strong>
                                        <a class="mc-receipt-link" href="<?= url('/minha-consulta/comprovante/' . (int) $payment['id']) ?>">Comprovante</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="mc-muted">Nenhum pagamento registrado até o momento.</p>
                        <?php endif; ?>
                        <?php if (!empty($details['installments'])): ?>
                            <h4>Parcelas do tratamento</h4>
                            <ul class="mc-installments">
                                <?php foreach ($details['installments'] as $inst): ?>
                                    <?php $open = max(0.0, (float) $inst['amount_due'] - (float) $inst['amount_paid']); ?>
                                    <li>
                                        <span><strong>Parcela <?= (int) $inst['installment_number'] ?></strong> · vence <?= format_date($inst['due_date']) ?></span>
                                        <span><?= money($inst['amount_paid']) ?> de <?= money($inst['amount_due']) ?></span>
                                        <span class="mc-tag"><?= $inst['status'] === 'paid' ? 'Paga' : ($inst['status'] === 'partial' ? 'Parcial · faltam ' . money($open) : 'A vencer · ' . money($open)) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php else: ?>
                        <p>Os valores são definidos após a avaliação e a confirmação do seu plano de tratamento. Assim que a clínica registrar o contrato e o sinal, eles aparecem aqui: total, já pago e quanto falta.</p>
                    <?php endif; ?>
                    <p class="mc-muted mc-note">Os pagamentos são registrados pela clínica (Pix, cartão, dinheiro ou transferência combinados com a equipe). Esta área é só para acompanhamento — não há cobrança online aqui.</p>
                </article>

                <?php require __DIR__ . '/minha-consulta-extras.php'; ?>

                <article class="mc-card mc-next">
                    <h3>Próximos passos</h3>
                    <ul>
                        <li>Guarde seu código <strong><?= e($details['code']) ?></strong> para voltar a esta área quando quiser.</li>
                        <li>Precisa remarcar ou tirar uma dúvida? Telefone <?= e($clinic['phone']) ?> · WhatsApp <?= e($clinic['whatsapp']) ?> · <?= e($clinic['email']) ?>.</li>
                        <li>Horário da clínica: <?= e($clinic['hours']) ?>.</li>
                    </ul>
                </article>
            </div>
        <?php endif; ?>
    </div>
</section>
