<?php
declare(strict_types=1);
namespace App\Core;
use App\Models\User;
final class Auth
{
    /** Acesso demonstrativo aberto para avaliação (sem senha). */
    public static function openAccess(): bool
    {
        $env = env('DEMO_OPEN_ACCESS', null);
        if ($env !== null) {
            return filter_var($env, FILTER_VALIDATE_BOOLEAN);
        }
        // Sem configuração explícita, fechado: demo aberta só com
        // DEMO_OPEN_ACCESS=true no ambiente (demo pública).
        return (bool) app_config('demo_open_access', false);
    }

    public static function user(): ?array
    {
        if (self::openAccess()) {
            return [
                'id' => 0,
                'name' => 'Avaliação demonstrativa',
                'email' => 'avaliacao@clinicasmile.example',
                'role' => 'owner',
                'demo_open_access' => true,
            ];
        }
        Session::start();
        $id = Session::get('auth_user_id');
        $expires = (int) Session::get('auth_expires_at', 0);
        if (!$id || ($expires > 0 && $expires < time())) {
            if ($id) self::logout();
            return null;
        }
        try { $user = User::find((int)$id); } catch (\Throwable) { return null; }
        if (!$user) return null;
        unset($user['password_hash']);
        return $user;
    }
    public static function attempt(string $email, string $password): bool
    {
        try { $user = User::findByEmail($email); } catch (\Throwable) { return false; }
        if (!$user || !password_verify($password, (string)$user['password_hash'])) return false;
        Session::start();
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        Session::set('auth_user_id', (int)$user['id']);
        Session::set('auth_role', (string)$user['role']);
        Session::set('auth_expires_at', time() + 8 * 3600);
        return true;
    }
    public static function loginAs(array $user): void
    {
        Session::start();
        Session::set('auth_user_id', (int)$user['id']);
        Session::set('auth_role', (string)$user['role']);
        Session::set('auth_expires_at', time() + 8 * 3600);
    }
    public static function logout(): void
    {
        Session::start();
        unset($_SESSION['auth_user_id'], $_SESSION['auth_role'], $_SESSION['auth_expires_at']);
    }
    public static function isEvaluator(): bool
    {
        $u = self::user();
        return $u !== null && ($u['role'] ?? '') === 'evaluator';
    }
}
