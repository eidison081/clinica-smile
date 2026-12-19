<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Clínica Smile'),
    'tagline' => 'Luxury Dental & Aesthetic Institute',
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) env('APP_URL', ''), '/'),
    'timezone' => 'America/Sao_Paulo',
    'demo_notice' => 'Ambiente demonstrativo — acesso liberado para avaliação, dados fictícios.',
    // SEGURO POR PADRÃO: sem DEMO_OPEN_ACCESS no ambiente, o painel exige
    // login e a Minha Consulta exige código+telefone. Somente a demo
    // pública de avaliação define DEMO_OPEN_ACCESS=true no .env do
    // hosting (ver .env.example/README) para abrir /admin sem senha e
    // liberar a demonstração da Minha Consulta em 1 clique.
    'demo_open_access' => filter_var(env('DEMO_OPEN_ACCESS', false), FILTER_VALIDATE_BOOLEAN),
    // Contato central da clínica (demonstrativo): troque aqui — rodapé,
    // contato, botão flutuante de WhatsApp e assistente virtual leem daqui.
    'clinic' => [
        'phone' => '(11) 3090-4800',
        'whatsapp' => '(11) 99480-4800',
        // Número demonstrativo em formato internacional (só dígitos) para wa.me.
        'whatsapp_number' => '5511994804800',
        'email' => 'concierge@clinicasmile.example',
        'address' => 'Alameda Lorena, 1840 — Jardins, São Paulo / SP',
        'hours' => 'Segunda a Sexta, 08h30 às 19h00 · Sábado, 09h00 às 14h00',
    ],
];
