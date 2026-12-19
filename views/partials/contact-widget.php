<?php
/**
 * Contato flutuante: WhatsApp (funciona sem JS) + assistente virtual
 * demonstrativo (JS local, sem API externa). O contexto do cliente só é
 * incluído quando ele está logado na Minha Consulta ($chatContext).
 *
 * @var array $clinic
 * @var array|null $chatContext
 * @var string|null $whatsappUrl
 */
$chatContext = $chatContext ?? null;
$whatsappUrl = $whatsappUrl ?? clinic_whatsapp_url('Olá, Clínica Smile! Gostaria de agendar uma avaliação.');
$chatData = [
    'clinic' => [
        'phone' => $clinic['phone'],
        'whatsapp' => $clinic['whatsapp'],
        'email' => $clinic['email'],
        'address' => $clinic['address'],
        'hours' => $clinic['hours'],
    ],
    'whatsappUrl' => $whatsappUrl,
    'client' => $chatContext,
    'urls' => [
        'booking' => url('/agendamento'),
        'portal' => url('/minha-consulta'),
        'procedures' => url('/procedimentos'),
    ],
];
?>
<div class="smile-contact" data-smile-contact>
    <section class="smile-chat" id="smile-chat-panel" data-smile-chat hidden
             role="dialog" aria-modal="false" aria-label="Assistente virtual demonstrativo da Clínica Smile">
        <header class="smile-chat-head">
            <div>
                <strong>Assistente Smile</strong>
                <span>Assistente virtual demonstrativo · não é atendimento ao vivo</span>
            </div>
            <button type="button" class="smile-chat-close" data-smile-chat-close aria-label="Fechar assistente virtual">&times;</button>
        </header>
        <div class="smile-chat-messages" data-smile-chat-messages aria-live="polite" aria-label="Conversa com o assistente virtual"></div>
        <div class="smile-chat-actions" data-smile-chat-actions aria-label="Perguntas rápidas"></div>
        <form class="smile-chat-form" data-smile-chat-form>
            <label class="smile-chat-sr" for="smile-chat-input">Escreva sua dúvida</label>
            <input id="smile-chat-input" data-smile-chat-input type="text" autocomplete="off"
                   placeholder="Ex.: quanto falta? horários? agendar">
            <button type="submit">Enviar</button>
        </form>
    </section>

    <div class="smile-contact-buttons">
        <a class="smile-whatsapp" href="<?= e($whatsappUrl) ?>" target="_blank" rel="noopener"
           aria-label="Falar com a Clínica Smile no WhatsApp (número demonstrativo)">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.2 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.4-.7-2.9-1.2-4.7-4.1-4.9-4.3-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .6l-.4.6-.4.5c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1.1 2.2 1.4 2.5 1.6.3.1.5.1.7-.1l1-1.2c.2-.3.4-.2.7-.1l2.1 1c.3.2.5.3.6.4 0 .1 0 .7-.2 1.3Z"/></svg>
            <span>WhatsApp</span>
        </a>
        <button type="button" class="smile-chat-toggle" data-smile-chat-toggle
                aria-expanded="false" aria-controls="smile-chat-panel">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 3h16a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H9l-5 4V4a1 1 0 0 1 1-1Zm3 5v2h10V8H7Zm0 4v2h7v-2H7Z"/></svg>
            <span>Assistente</span>
        </button>
    </div>
    <script type="application/json" id="smile-chat-data" nonce="<?= e(\App\Core\Response::cspNonce()) ?>"><?= json_encode($chatData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</div>
