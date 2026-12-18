<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
final class AuthController
{
    public function showLogin(Request $request): Response
    {
        // Avaliação sem senha: /admin/login nunca barra o professor.
        if (Auth::openAccess() || Auth::user()) return Response::redirect('/admin');
        return Response::html(View::render('admin/login', [
            'title' => 'Acesso restrito — Clínica Smile',
            'error' => Session::getFlash('error'),
        ], 'auth'));
    }
    public function login(Request $request): Response
    {
        if (Auth::openAccess()) return Response::redirect('/admin');
        $email = trim((string)$request->input('email', ''));
        $password = (string)$request->input('password', '');
        if ($email === '' || $password === '' || !Auth::attempt($email, $password)) {
            Session::flash('error', 'E-mail ou senha inválidos. Confira os dados e tente novamente.');
            return Response::redirect('/admin/login');
        }
        Session::flash('success', 'Bem-vindo ao painel da Clínica Smile.');
        return Response::redirect('/admin');
    }
    public function logout(Request $request): Response
    {
        Auth::logout();
        if (Auth::openAccess()) {
            Session::flash('success', 'Acesso demonstrativo liberado: você pode continuar avaliando o painel sem senha.');
            return Response::redirect('/admin');
        }
        Session::flash('success', 'Sessão encerrada com segurança.');
        return Response::redirect('/admin/login');
    }
}
