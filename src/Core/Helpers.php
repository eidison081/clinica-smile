<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Session;

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        static $vars = null;
        if ($vars === null) {
            $vars = [];
            $envFile = BASE_PATH . '/.env';
            if (is_file($envFile)) {
                $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                        continue;
                    }
                    [$k, $v] = explode('=', $line, 2);
                    $k = trim($k);
                    $v = trim($v);
                    if (
                        (str_starts_with($v, '"') && str_ends_with($v, '"')) ||
                        (str_starts_with($v, "'") && str_ends_with($v, "'"))
                    ) {
                        $v = substr($v, 1, -1);
                    }
                    $vars[$k] = $v;
                }
            }
        }
        if (array_key_exists($key, $vars)) {
            return $vars[$key];
        }
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        return ($val !== false && $val !== null) ? $val : $default;
    }
}

if (!function_exists('app_config')) {
    function app_config(?string $key = null, mixed $default = null): mixed
    {
        static $config = null;
        if ($config === null) {
            $config = require BASE_PATH . '/config/app.php';
        }
        if ($key === null) {
            return $config;
        }
        $segments = explode('.', $key);
        $current = $config;
        foreach ($segments as $seg) {
            if (!is_array($current) || !array_key_exists($seg, $current)) {
                return $default;
            }
            $current = $current[$seg];
        }
        return $current;
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_path_url')) {
    function base_path_url(): string
    {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.' || $dir === '\\') {
            return '';
        }
        return rtrim($dir, '/');
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        $path = '/' . ltrim($path, '/');
        if ($path === '//') {
            $path = '/';
        }
        return base_path_url() . $path;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $clean = ltrim($path, '/');
        $fullPath = BASE_PATH . '/public/assets/' . $clean;
        $ver = is_file($fullPath) ? (string) filemtime($fullPath) : '1';
        return base_path_url() . '/assets/' . $clean . '?v=' . $ver;
    }
}

if (!function_exists('money')) {
    function money(float|int|string|null $amount): string
    {
        $value = (float) ($amount ?? 0);
        return 'R$ ' . number_format($value, 2, ',', '.');
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $date, string $format = 'd/m/Y'): string
    {
        if (!$date) {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($date);
            return $dt->format($format);
        } catch (Throwable) {
            return e($date);
        }
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('flash')) {
    function flash(string $key, mixed $default = null): mixed
    {
        return Session::getFlash($key, $default);
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): string
    {
        $old = Session::getFlash('_old', []);
        if (is_array($old) && array_key_exists($key, $old)) {
            return (string) $old[$key];
        }
        return (string) $default;
    }
}

if (!function_exists('slugify')) {
    function slugify(string $text): string
    {
        $map = [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'Á' => 'a', 'À' => 'a', 'Ã' => 'a', 'Â' => 'a', 'Ä' => 'a',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'Ó' => 'o', 'Ò' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ö' => 'o',
            'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
            'Ç' => 'c', 'Ñ' => 'n',
        ];
        $text = strtr(trim($text), $map);
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-') ?: 'item-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }
}

if (!function_exists('payment_method_label')) {
    function payment_method_label(?string $method): string
    {
        return match ($method) {
            'pix' => 'Pix',
            'cash' => 'Dinheiro',
            'card' => 'Cartão',
            'transfer' => 'Transferência',
            default => 'Não informado',
        };
    }
}

if (!function_exists('status_label')) {
    function status_label(?string $status): string
    {
        return match ($status) {
            'pending' => 'Pendente',
            'confirmed' => 'Confirmado',
            'completed' => 'Concluído',
            'cancelled' => 'Cancelado',
            'no_show' => 'Ausência',
            'approved' => 'Aprovado',
            'rejected' => 'Recusado',
            'new' => 'Nova',
            'read' => 'Lida',
            'replied' => 'Respondida',
            'archived' => 'Arquivada',
            'active' => 'Ativo',
            'inactive' => 'Inativo',
            'open' => 'Pendente',
            'partial' => 'Sinal pago',
            'paid' => 'Quitado',
            default => ucfirst((string) $status),
        };
    }
}

/*
 * Texto UTF-8 sem depender de ext-mbstring (declarada no composer.json,
 * mas nem toda hospedagem a habilita): com a extensão, usa mb_*; sem ela,
 * fallback seguro por expressões regulares UTF-8 / mapa de acentos.
 * Nenhum outro arquivo deve chamar mb_* diretamente — use estes helpers.
 * Entrada inválida em UTF-8 nunca quebra: cai para as funções de bytes.
 */
if (!function_exists('str_len')) {
    function str_len(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value);
        if ($count === false) {
            $decoded = preg_replace('/[\x80-\xBF]/', '', $value);
            return strlen($decoded ?? $value);
        }
        return $count;
    }
}

if (!function_exists('str_sub')) {
    /** Equivalente a mb_substr($value, $start, $length, 'UTF-8'). */
    function str_sub(string $value, int $start, ?int $length = null): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, $start, $length, 'UTF-8');
        }
        if (preg_match_all('/./us', $value, $chars) === false) {
            return substr($value, $start, $length) ?: '';
        }
        return implode('', array_slice($chars[0], $start, $length));
    }
}

if (!function_exists('str_lower')) {
    /** Equivalente a mb_strtolower($value, 'UTF-8') para texto pt-BR/Latim-1. */
    function str_lower(string $value): string
    {
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }
        return strtr(strtolower($value), [
            'À' => 'à', 'Á' => 'á', 'Â' => 'â', 'Ã' => 'ã', 'Ä' => 'ä', 'Å' => 'å',
            'Æ' => 'æ', 'Ç' => 'ç', 'È' => 'è', 'É' => 'é', 'Ê' => 'ê', 'Ë' => 'ë',
            'Ì' => 'ì', 'Í' => 'í', 'Î' => 'î', 'Ï' => 'ï', 'Ð' => 'ð', 'Ñ' => 'ñ',
            'Ò' => 'ò', 'Ó' => 'ó', 'Ô' => 'ô', 'Õ' => 'õ', 'Ö' => 'ö', 'Ø' => 'ø',
            'Ù' => 'ù', 'Ú' => 'ú', 'Û' => 'û', 'Ü' => 'ü', 'Ý' => 'ý', 'Þ' => 'þ',
            'Œ' => 'œ', 'Š' => 'š', 'Ÿ' => 'ÿ', 'Ž' => 'ž',
        ]);
    }
}

if (!function_exists('str_upper')) {
    /** Equivalente a mb_strtoupper($value, 'UTF-8') para texto pt-BR/Latim-1. */
    function str_upper(string $value): string
    {
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($value, 'UTF-8');
        }
        return strtr(strtoupper($value), [
            'à' => 'À', 'á' => 'Á', 'â' => 'Â', 'ã' => 'Ã', 'ä' => 'Ä', 'å' => 'Å',
            'æ' => 'Æ', 'ç' => 'Ç', 'è' => 'È', 'é' => 'É', 'ê' => 'Ê', 'ë' => 'Ë',
            'ì' => 'Ì', 'í' => 'Í', 'î' => 'Î', 'ï' => 'Ï', 'ð' => 'Ð', 'ñ' => 'Ñ',
            'ò' => 'Ò', 'ó' => 'Ó', 'ô' => 'Ô', 'õ' => 'Õ', 'ö' => 'Ö', 'ø' => 'Ø',
            'ù' => 'Ù', 'ú' => 'Ú', 'û' => 'Û', 'ü' => 'Ü', 'ý' => 'Ý', 'þ' => 'Þ',
            'œ' => 'Œ', 'š' => 'Š', 'ÿ' => 'Ÿ', 'ž' => 'Ž', 'ß' => 'SS',
        ]);
    }
}


if (!function_exists('clinic_whatsapp_digits')) {
    /** Dígitos internacionais do WhatsApp demonstrativo (config/app.php). */
    function clinic_whatsapp_digits(): string
    {
        $number = (string) app_config('clinic.whatsapp_number', '');
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if ($digits === '') {
            $digits = preg_replace('/\D+/', '', (string) app_config('clinic.whatsapp', '')) ?? '';
            if (strlen($digits) <= 11) {
                $digits = '55' . $digits;
            }
        }
        return $digits;
    }
}

if (!function_exists('clinic_whatsapp_url')) {
    /** Link wa.me com mensagem pré-preenchida (número central demonstrativo). */
    function clinic_whatsapp_url(?string $message = null): string
    {
        $url = 'https://wa.me/' . clinic_whatsapp_digits();
        if ($message !== null && trim($message) !== '') {
            $url .= '?text=' . rawurlencode($message);
        }
        return $url;
    }
}
