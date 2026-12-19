<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    private static ?string $cspNonce = null;

    /**
     * Nonce CSP desta requisição (o mesmo no header e nos <script>
     * inline das views). Gerado uma vez por processo/requisição.
     */
    public static function cspNonce(): string
    {
        if (self::$cspNonce === null) {
            self::$cspNonce = base64_encode(random_bytes(18));
        }
        return self::$cspNonce;
    }

    /**
     * Content-Security-Policy compatível com o layout atual:
     * - scripts só da própria origem + inline com nonce (sem
     *   'unsafe-inline' em script-src; handlers inline foram removidos);
     * - estilos da própria origem + Google Fonts (views/layouts/site.php
     *   e admin.php); atributos style="" legados via style-src-attr;
     * - fontes do Google Fonts (fonts.gstatic.com);
     * - imagens próprias + data: (ícones/QR gerados) ;
     * - fetch/XHR só para a própria origem (API de horários);
     * - sem frames/objects externos; formulários só para a própria origem.
     */
    public static function contentSecurityPolicy(): string
    {
        $nonce = self::cspNonce();
        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' https://fonts.googleapis.com",
            "style-src-attr 'unsafe-inline'",
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' data:",
            "connect-src 'self'",
            "media-src 'self'",
            "worker-src 'self'",
            "manifest-src 'self'",
        ]);
    }

    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = []
    ) {
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return new self($json ?: '{}', $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /**
     * Redireciona SOMENTE para caminho interno seguro.
     *
     * URL absoluta só é aceita se for da mesma origem (esquema + host +
     * porta do Host da requisição atual, ou do APP_URL configurado) e,
     * mesmo assim, apenas o caminho/query/fragmento dela é emitido —
     * o Location nunca carrega host, então referer/redirect_to externo,
     * protocol-relative (//host), com barra invertida ou esquema
     * estranho (javascript:, data:) cai no caminho interno '/'.
     */
    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => url(self::safeInternalPath($to))]);
    }

    /**
     * Normaliza um destino de redirect (ex.: HTTP_REFERER do CSRF) para
     * um caminho interno seguro, ou devolve $fallback se não for seguro.
     * O retorno não inclui o prefixo de subpasta (base_path_url), pois
     * url() o recoloca.
     */
    public static function safeInternalPath(?string $to, string $fallback = '/'): string
    {
        $to = trim((string) $to);
        if ($to === ''
            || str_contains($to, '\\')
            || preg_match('/[\x00-\x20\x7F]/', $to) === 1
        ) {
            return $fallback;
        }

        $path = $to;
        $query = '';
        $fragment = '';

        if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*:#', $to) === 1 || str_starts_with($to, '//')) {
            // Absoluta ou protocol-relative: só mesma origem, e só o caminho sai daqui.
            $parts = parse_url($to);
            if ($parts === false || empty($parts['host']) || !self::isSameOrigin($parts)) {
                return $fallback;
            }
            $path = $parts['path'] ?? '/';
            $query = isset($parts['query']) ? '?' . $parts['query'] : '';
            $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
        } else {
            // Caminho interno: separa query/fragmento para validar só o caminho.
            $hashPos = strpos($path, '#');
            if ($hashPos !== false) {
                $fragment = substr($path, $hashPos);
                $path = substr($path, 0, $hashPos);
            }
            $queryPos = strpos($path, '?');
            if ($queryPos !== false) {
                $query = substr($path, $queryPos);
                $path = substr($path, 0, $queryPos);
            }
            if ($path === '') {
                $path = '/';
            } elseif (!str_starts_with($path, '/')) {
                // Relativo sem barra inicial vira caminho interno explícito.
                $path = '/' . $path;
            }
        }

        // //, /\ e formas codificadas (%2f, %5c) logo após a barra inicial
        // são tratadas como tentativa de sair da origem.
        $decoded = rawurldecode($path);
        if (str_starts_with($decoded, '//') || str_contains($decoded, '\\')
            || preg_match('/[\x00-\x20\x7F]/', $decoded) === 1
        ) {
            return $fallback;
        }

        // Remove o prefixo de subpasta se já vier no caminho (referer ou
        // redirect_to montado com url()): url() recoloca uma única vez.
        $base = base_path_url();
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base)) ?: '/';
        }

        return $path . $query . $fragment;
    }

    /** @param array{scheme?:string,host?:string,port?:int} $parts partes de parse_url() */
    private static function isSameOrigin(array $parts): bool
    {
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== '' && $scheme !== 'http' && $scheme !== 'https') {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = $parts['port'] ?? null;

        // Origem da requisição atual (Host + esquema/porta do servidor).
        $httpHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($httpHost !== '') {
            [$currentHost, $currentPort] = self::splitHostPort($httpHost);
            $currentScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                ? 'https'
                : 'http';
            if ($host === $currentHost
                && ($scheme === '' || $scheme === $currentScheme)
                && self::portsMatch($port, $currentPort, $currentScheme)
            ) {
                return true;
            }
        }

        // Origem configurada (APP_URL), quando definida.
        $appUrl = (string) app_config('url', '');
        if ($appUrl !== '') {
            $appParts = parse_url($appUrl);
            if ($appParts !== false && !empty($appParts['host'])) {
                $appScheme = strtolower((string) ($appParts['scheme'] ?? 'https'));
                if ($host === strtolower((string) $appParts['host'])
                    && ($scheme === '' || $scheme === $appScheme)
                    && self::portsMatch($port, $appParts['port'] ?? null, $appScheme)
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Porta omitida equivale à porta padrão do esquema. */
    private static function portsMatch(?int $given, ?int $expected, string $scheme): bool
    {
        $default = $scheme === 'https' ? 443 : 80;
        return ($given ?? $default) === ($expected ?? $default);
    }

    /** @return array{0:string,1:?int} host e porta de um Host (com IPv6 entre colchetes) */
    private static function splitHostPort(string $hostPort): array
    {
        if (str_starts_with($hostPort, '[')) {
            $end = strpos($hostPort, ']');
            if ($end !== false) {
                $host = substr($hostPort, 0, $end + 1);
                $rest = substr($hostPort, $end + 1);
                return [$host, str_starts_with($rest, ':') ? (int) substr($rest, 1) : null];
            }
            return [$hostPort, null];
        }
        $colon = strrpos($hostPort, ':');
        if ($colon !== false && ctype_digit(substr($hostPort, $colon + 1))) {
            return [substr($hostPort, 0, $colon), (int) substr($hostPort, $colon + 1)];
        }
        return [$hostPort, null];
    }

    public static function csv(string $filename, string $csvContent): self
    {
        return new self("\xEF\xBB\xBF" . $csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"',
        ]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Content-Security-Policy: ' . self::contentSecurityPolicy());
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        echo $this->body;
    }
}
