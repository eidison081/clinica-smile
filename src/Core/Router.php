<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:array|callable}> */
    private array $routes = [];

    public function get(string $pattern, array|callable $handler): self
    {
        return $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, array|callable $handler): self
    {
        return $this->add('POST', $pattern, $handler);
    }

    public function add(string $method, string $pattern, array|callable $handler): self
    {
        $normalized = '/' . trim($pattern, '/');
        if ($normalized === '//') {
            $normalized = '/';
        }
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
        return $this;
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();
        if (str_starts_with($path, '/admin') && $path !== '/admin/login') {
            $user = Auth::user();
            if ($user === null) {
                if ($request->wantsJson()) {
                    return Response::json(['error' => 'Autenticação necessária.'], 401);
                }
                Session::flash('error', 'Faça login para acessar o painel da clínica.');
                return Response::redirect('/admin/login');
            }
            if (($user['role'] ?? '') === 'evaluator' && $method === 'POST' && $path !== '/admin/logout') {
                if ($request->wantsJson()) {
                    return Response::json(['error' => 'Perfil avaliador é somente leitura.'], 403);
                }
                Session::flash('error', 'Perfil avaliador é somente leitura: nenhuma alteração foi feita.');
                return Response::redirect('/admin');
            }
        }
        $path = $request->path();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $matches)) {
                if ($method === 'POST') {
                    $token = $request->input('_token') ?? $request->header('x-csrf-token');
                    if (!Csrf::verify(is_string($token) ? $token : null)) {
                        if ($request->wantsJson()) {
                            return Response::json(['error' => 'Sessão expirada ou token CSRF inválido. Recarregue a página.'], 419);
                        }
                        Session::flash('error', 'Token de segurança inválido ou expirado. Tente enviar novamente.');
                        // Volta só para caminho interno/mesma origem:
                        // referer externo nunca vira Location (open redirect).
                        $back = Response::safeInternalPath($_SERVER['HTTP_REFERER'] ?? null, '/');
                        return Response::redirect($back);
                    }
                }

                $params = [];
                foreach ($matches as $key => $val) {
                    if (is_string($key)) {
                        $params[$key] = $val;
                    }
                }

                $handler = $route['handler'];
                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    $controller = new $class();
                    return $controller->$action($request, $params);
                }

                return $handler($request, $params);
            }
        }

        if ($request->wantsJson()) {
            return Response::json(['error' => 'Rota não encontrada.'], 404);
        }

        return Response::html(View::render('errors/404', ['title' => 'Página não encontrada'], 'site'), 404);
    }
}
