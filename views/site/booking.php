<?php
use App\Core\View;

$oldProc = (int) (old('procedure_id') ?: $selectedProcedure);
$oldProf = (int) old('preferred_professional_id');
$oldDate = old('preferred_date', date('Y-m-d', strtotime('+1 day')));
?>

<section class="booking-intro">
    <div class="site-container booking-intro-inner">
        <div class="booking-intro-copy">
            <span class="eyebrow">Atendimento privativo</span>
            <h1>Agende sua <em>avaliação.</em></h1>
            <p>Escolha o cuidado, encontre um horário livre e envie a solicitação — a equipe confirma os detalhes com você.</p>
        </div>
        <ul class="booking-intro-points" aria-label="Como funciona o agendamento">
            <li><strong>01</strong><span>Escolha o procedimento</span></li>
            <li><strong>02</strong><span>Veja horários reais da agenda</span></li>
            <li><strong>03</strong><span>Confirmação pela equipe, sem compromisso</span></li>
        </ul>
    </div>
</section>

<section class="booking-section">
    <div class="site-container booking-layout">

        <main class="booking-main">
            <?= View::partial('flash') ?>

            <?php if (!empty($confirmedRequest)): ?>
                <div class="booking-confirmation" role="status">
                    <span class="eyebrow">Solicitação recebida</span>
                    <h2>Seu pedido foi registrado.</h2>
                    <p>
                        Obrigado, <strong><?= e($confirmedRequest['patient_name']) ?></strong>.
                        Recebemos sua solicitação para
                        <strong><?= e($confirmedRequest['procedure_name']) ?></strong>,
                        em <strong><?= format_date($confirmedRequest['date']) ?></strong>,
                        às <strong><?= e($confirmedRequest['time']) ?></strong>.
                    </p>
                    <p class="booking-confirmation-code">
                        Seu código de acompanhamento é <strong><?= e($confirmedRequest['code']) ?></strong>
                        <span> · Aguardando confirmação da equipe</span>
                    </p>
                    <p>
                        <strong>Guarde esse código.</strong> Com ele e o telefone ou e-mail que você informou,
                        você entra na área <a href="<?= url('/minha-consulta') ?>"><strong>Minha Consulta</strong></a>
                        e acompanha procedimento, dia, horário, especialista, sinal pago e quanto falta.
                    </p>
                    <p><a class="btn btn-primary btn-sm" href="<?= url('/minha-consulta') ?>">Acessar Minha Consulta</a></p>
                </div>
            <?php endif; ?>

            <div class="booking-form-heading">
                <span class="eyebrow">Agendamento online</span>
                <h2>Solicite seu horário</h2>
                <p>Preencha as etapas abaixo. A solicitação não confirma automaticamente a consulta.</p>
            </div>

            <div class="booking-progress" aria-label="Etapas do agendamento">
                <div class="booking-progress-step is-current">
                    <span>01</span>
                    <div><strong>O cuidado</strong><small>Procedimento</small></div>
                </div>
                <div class="booking-progress-step">
                    <span>02</span>
                    <div><strong>O momento</strong><small>Data e horário</small></div>
                </div>
                <div class="booking-progress-step">
                    <span>03</span>
                    <div><strong>Seus dados</strong><small>Contato</small></div>
                </div>
            </div>

            <form method="POST" action="<?= url('/agendamento') ?>" id="public-booking-form" class="booking-form">
                <?= csrf_field() ?>

                <section class="booking-form-step">
                    <div class="booking-step-heading">
                        <span>01</span>
                        <div>
                            <h3>O cuidado que procura</h3>
                            <p>Selecione o procedimento desejado.</p>
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="booking-procedure">Procedimento</label>
                        <select id="booking-procedure" name="procedure_id" class="field-control" required>
                            <option value="">Selecione um procedimento</option>
                            <?php foreach ($procedures as $proc): ?>
                                <option value="<?= (int) $proc['id'] ?>"
                                        data-duration="<?= (int) $proc['duration_minutes'] ?>"
                                       
                                        <?= $oldProc === (int) $proc['id'] ? 'selected' : '' ?>>
                                    <?= e($proc['name']) ?> (<?= e($proc['category_name']) ?> · <?= (int) $proc['duration_minutes'] ?> min)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p id="booking-procedure-meta" class="booking-procedure-meta" aria-live="polite"></p>
                    </div>
                </section>

                <section class="booking-form-step">
                    <div class="booking-step-heading">
                        <span>02</span>
                        <div>
                            <h3>O melhor momento</h3>
                            <p>Consulte a agenda e escolha uma opção disponível.</p>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="field-group">
                            <label for="booking-date">Data pretendida</label>
                            <input id="booking-date" type="date" name="preferred_date" min="<?= e($minDate) ?>" value="<?= e($oldDate) ?>" class="field-control" required>
                        </div>
                        <div class="field-group">
                            <label for="booking-professional">Profissional de preferência</label>
                            <select id="booking-professional" name="preferred_professional_id" class="field-control">
                                <option value="">Qualquer especialista disponível</option>
                                <?php foreach ($professionals as $prof): ?>
                                    <option value="<?= (int) $prof['id'] ?>" <?= $oldProf === (int) $prof['id'] ? 'selected' : '' ?>>
                                        <?= e($prof['name']) ?> — <?= e($prof['specialty_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="booking-slots-heading">
                        <span>Horários disponíveis</span>
                        <small>Selecione uma das opções livres</small>
                    </div>
                    <input type="hidden" id="booking-time" name="preferred_time" value="<?= e(old('preferred_time')) ?>" required>
                    <div id="booking-slots" class="booking-slots-container" data-endpoint="<?= url('/api/available-slots') ?>" aria-live="polite" aria-label="Horários disponíveis">
                        <p>Selecione um procedimento e uma data para consultar os horários.</p>
                    </div>
                </section>

                <section class="booking-form-step">
                    <div class="booking-step-heading">
                        <span>03</span>
                        <div>
                            <h3>Seus dados</h3>
                            <p>Como podemos entrar em contato para confirmar?</p>
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="booking-name">Nome completo</label>
                        <input id="booking-name" type="text" name="patient_name" value="<?= e(old('patient_name')) ?>" class="field-control" placeholder="Seu nome completo" autocomplete="name" required>
                    </div>

                    <div class="form-grid-2">
                        <div class="field-group">
                            <label for="booking-phone">Telefone / WhatsApp</label>
                            <input id="booking-phone" type="tel" name="patient_phone" value="<?= e(old('patient_phone')) ?>" class="field-control" placeholder="(11) 99999-0000" autocomplete="tel" required>
                        </div>
                        <div class="field-group">
                            <label for="booking-email">E-mail</label>
                            <input id="booking-email" type="email" name="patient_email" value="<?= e(old('patient_email')) ?>" class="field-control" placeholder="voce@exemplo.com" autocomplete="email" required>
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="booking-notes">Observações (opcional)</label>
                        <textarea id="booking-notes" name="notes" rows="3" class="field-control" placeholder="Compartilhe uma preferência de horário ou alguma dúvida inicial."><?= e(old('notes')) ?></textarea>
                    </div>
                </section>

                <div class="booking-submit-area">
                    <button type="submit" class="btn btn-primary booking-submit">Enviar solicitação</button>
                    <p>Seus dados serão utilizados para o atendimento desta solicitação.</p>
                </div>
            </form>
        </main>

        <aside class="booking-aside">
            <div class="booking-aside-image"><img src="<?= asset('img/sobre-ambiente.jpg') ?>" alt="Ambiente acolhedor de atendimento da Clínica Smile" width="1600" height="1067" loading="lazy" decoding="async"></div>

            <div class="booking-aside-content">
                <span class="eyebrow">Uma experiência cuidadosa</span>
                <h2>Tempo e atenção em cada etapa.</h2>
                <p>O atendimento começa com uma avaliação individual. Cada indicação considera suas necessidades e objetivos.</p>

                <div class="booking-aside-detail">
                    <span>01</span>
                    <p><strong>Escolha</strong> o procedimento e consulte a disponibilidade real da agenda.</p>
                </div>
                <div class="booking-aside-detail">
                    <span>02</span>
                    <p><strong>Solicite</strong> o horário que melhor se encaixa na sua rotina.</p>
                </div>
                <div class="booking-aside-detail">
                    <span>03</span>
                    <p><strong>Aguarde</strong> o contato da equipe para a confirmação final.</p>
                </div>
            </div>
        </aside>
    </div>
</section>