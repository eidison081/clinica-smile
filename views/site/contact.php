<?php
use App\Core\View;
$clinic = app_config('clinic');
?>
<section class="page-hero">
    <div class="site-container">
        <span class="eyebrow">Estamos à disposição</span>
        <h1>Contato</h1>
        <p>Um atendimento atencioso começa com uma boa conversa. Entre em contato para esclarecer dúvidas ou agendar sua avaliação.</p>
    </div>
</section>

<section class="section-ivory contact-section">
    <div class="site-container contact-layout">
        <div class="luxury-form-card contact-form-card">
            <span class="eyebrow">Fale com nossa equipe</span>
            <h2 class="card-title-serif">Como podemos ajudar?</h2>
            <p class="contact-intro">
                Envie sua mensagem. Nossa equipe entrará em contato para orientar você.
                Para escolher um procedimento e consultar horários, acesse o agendamento.
                <a href="<?= url('/agendamento') ?>">Agendar avaliação</a>.
            </p>

            <?= View::partial('flash') ?>

            <form method="POST" action="<?= url('/contato') ?>">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="field-group">
                        <label for="contact-name">Nome completo</label>
                        <input id="contact-name" type="text" name="name" value="<?= e(old('name')) ?>" class="field-control" autocomplete="name" required>
                    </div>
                    <div class="field-group">
                        <label for="contact-email">E-mail</label>
                        <input id="contact-email" type="email" name="email" value="<?= e(old('email')) ?>" class="field-control" autocomplete="email" required>
                    </div>
                </div>
                <div class="field-group">
                    <label for="contact-phone">Telefone / WhatsApp (opcional)</label>
                    <input id="contact-phone" type="text" name="phone" value="<?= e(old('phone')) ?>" class="field-control" placeholder="(11) 99999-0000" autocomplete="tel">
                </div>
                <div class="field-group">
                    <label for="contact-msg">Mensagem</label>
                    <textarea id="contact-msg" name="message" rows="5" class="field-control" required><?= e(old('message')) ?></textarea>
                </div>
                <?php // Honeypot anti-spam: invisível para pessoas, robôs tendem a preencher. ?>
                <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;">
                    <label for="contact-website">Não preencha este campo</label>
                    <input id="contact-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
                </div>
                <button type="submit" class="btn btn-primary">Enviar mensagem</button>
            </form>
        </div>

        <aside class="contact-information">
            <div class="contact-information-image"><img src="<?= asset('img/hero-clinica.jpg') ?>" alt="Ambiente da Clínica Smile" loading="lazy"></div>

            <div class="contact-information-content">
                <span class="eyebrow">Visite nossa clínica</span>
                <h2 class="card-title-serif">Um espaço pensado para acolher.</h2>

                <div class="contact-detail">
                    <span>Endereço</span>
                    <p><?= e($clinic['address']) ?></p>
                </div>
                <div class="contact-detail">
                    <span>Telefone e WhatsApp</span>
                    <p><?= e($clinic['phone']) ?> · <?= e($clinic['whatsapp']) ?></p>
                </div>
                <div class="contact-detail">
                    <span>E-mail</span>
                    <p><?= e($clinic['email']) ?></p>
                </div>
                <div class="contact-detail">
                    <span>Horário de atendimento</span>
                    <p><?= e($clinic['hours']) ?></p>
                    <span class="open-badge" data-open-badge><span class="dot" aria-hidden="true"></span><span data-open-text>Verificando horário…</span></span>
                </div>

                <div class="contact-demo-notice">
                    <?= e(app_config('demo_notice')) ?>
                </div>
            </div>
        </aside>
    </div>
</section>