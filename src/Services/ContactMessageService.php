<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ContactMessage;

/**
 * Recebimento (site público) e triagem (admin) das mensagens de contato.
 * Honeypot anti-spam + rate limit persistente por IP/e-mail
 * (RateLimitService, janela fixa com upsert atômico) antes de persistir.
 */
final class ContactMessageService
{
    /** Campos-armadilha: humano não vê nem preenche; robô costuma preencher. */
    private const HONEYPOT_FIELDS = ['website', 'honeypot', 'company', 'url', 'fax'];

    private const RATE_LIMIT_IP_MAX = 5;
    private const RATE_LIMIT_IP_WINDOW_MINUTES = 10;
    private const RATE_LIMIT_EMAIL_MAX = 10;
    private const RATE_LIMIT_EMAIL_WINDOW_MINUTES = 60;

    /**
     * @return array{ok:bool,error?:string,id?:int,spam?:bool}
     *         spam=true: honeypot preenchido; quem chama responde como se
     *         tivesse dado certo, mas nada é persistido.
     */
    public static function submit(array $data, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        foreach (self::HONEYPOT_FIELDS as $field) {
            if (isset($data[$field]) && trim((string) $data[$field]) !== '') {
                return ['ok' => true, 'spam' => true];
            }
        }

        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = trim((string) ($data['phone'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));

        if ($name === '' || $email === '' || $message === '') {
            return ['ok' => false, 'error' => 'Preencha nome, e-mail e mensagem.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'E-mail inválido.'];
        }
        if (str_len($name) > 150 || str_len($email) > 190 || str_len($phone) > 30 || str_len($message) > 5000) {
            return ['ok' => false, 'error' => 'Mensagem muito longa. Resuma um pouco e tente novamente.'];
        }

        // Rate limit persistente (rate_limit_windows): janela fixa por IP
        // (5/10min) e por e-mail normalizado (10/60min), consumida com
        // upsert atômico na mesma transação da gravação — envios
        // simultâneos não furam o limite, e recusa/falha desfaz o consumo.
        // Honeypot e erro de validação (acima) não consomem janela.
        // Se já houver uma transação aberta, ela é respeitada.
        if (!Database::inTransaction()) {
            RateLimitService::ensureTable();
        }
        $owned = Database::beginTransaction(true);
        try {
            $allowed = RateLimitService::consume([
                [
                    'scope' => 'contact_ip',
                    'identifier' => trim((string) $ipAddress),
                    'max' => self::RATE_LIMIT_IP_MAX,
                    'windowSeconds' => self::RATE_LIMIT_IP_WINDOW_MINUTES * 60,
                ],
                [
                    'scope' => 'contact_email',
                    'identifier' => $email,
                    'max' => self::RATE_LIMIT_EMAIL_MAX,
                    'windowSeconds' => self::RATE_LIMIT_EMAIL_WINDOW_MINUTES * 60,
                ],
            ]);
            if (!$allowed) {
                Database::rollBackTransaction($owned);
                return [
                    'ok' => false,
                    'error' => 'Recebemos várias mensagens suas há pouco. Aguarde alguns minutos antes de enviar outra.',
                ];
            }

            $id = ContactMessage::create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'message' => $message,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
            ]);

            Database::commitTransaction($owned);
            return ['ok' => true, 'id' => $id];
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }

    /** @return array{messages:array,counts:array,statusFilter:string} */
    public static function listForAdmin(?string $statusFilter): array
    {
        $canonical = ContactMessage::normalizeStatus($statusFilter);
        return [
            'messages' => ContactMessage::all($canonical),
            'counts' => ContactMessage::countsByStatus(),
            // Filtro inválido/vazio cai em "todas" ('').
            'statusFilter' => $canonical ?? '',
        ];
    }

    /** @return array{ok:bool,error?:string,status?:string} */
    public static function updateStatus(int $id, string $status): array
    {
        $canonical = ContactMessage::normalizeStatus($status);
        if ($canonical === null) {
            return ['ok' => false, 'error' => 'Status de mensagem inválido.'];
        }
        if (!ContactMessage::updateStatus($id, $canonical)) {
            return ['ok' => false, 'error' => 'Mensagem não encontrada.'];
        }
        return ['ok' => true, 'status' => $canonical];
    }
}
