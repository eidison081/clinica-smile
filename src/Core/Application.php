<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Application
{
    public static function boot(): void
    {
        date_default_timezone_set((string) app_config('timezone', 'America/Sao_Paulo'));
        Session::start();
        Database::ensureInitialized();
    }

    public static function handle(Router $router, Request $request): Response
    {
        try {
            self::boot();
            return $router->dispatch($request);
        } catch (Throwable $e) {
            self::logError($e);
            if ($request->wantsJson()) {
                return Response::json([
                    'error' => app_config('debug') ? $e->getMessage() : 'Ocorreu um erro interno ao processar a solicitação.',
                ], 500);
            }
            $message = app_config('debug')
                ? $e->getMessage()
                : 'Nosso sistema encontrou uma instabilidade momentânea. Por favor, tente novamente.';
            return Response::html(
                View::render('errors/500', ['title' => 'Erro Interno', 'message' => $message], 'site'),
                500
            );
        }
    }

    public static function logError(Throwable $e): void
    {
        $logDir = BASE_PATH . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        $entry = sprintf(
            "[%s] %s in %s:%d\n%s\n\n",
            date('Y-m-d H:i:s'),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        );
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND);
    }
}
