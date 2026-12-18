<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AppointmentRequest;
use App\Models\ContactMessage;
use App\Services\ContactMessageService;

/** Mensagens do formulário público de contato: listar, filtrar e triar. */
final class MessageController
{
    public function index(Request $request): Response
    {
        $list = ContactMessageService::listForAdmin((string) $request->query('status', ''));

        return Response::html(View::render('admin/messages/index', [
            'title' => 'Mensagens de Contato — Smile Management',
            'pageTitle' => 'Mensagens de Contato',
            'pageSubtitle' => 'Mensagens recebidas pelo formulário público do site',
            'activeAdmin' => 'messages',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'unreadMessagesCount' => $list['counts']['new'],
            'messages' => $list['messages'],
            'counts' => $list['counts'],
            'statusFilter' => $list['statusFilter'],
        ], 'admin'));
    }

    /** POST /admin/mensagens/{id}/status com status=lida|respondida|arquivada|nova (ou canônico). */
    public function updateStatus(Request $request, array $params): Response
    {
        return $this->applyStatus($request, (int) ($params['id'] ?? 0), (string) $request->input('status', ''));
    }

    public function markRead(Request $request, array $params): Response
    {
        return $this->applyStatus($request, (int) ($params['id'] ?? 0), 'read');
    }

    public function markReplied(Request $request, array $params): Response
    {
        return $this->applyStatus($request, (int) ($params['id'] ?? 0), 'replied');
    }

    public function markArchived(Request $request, array $params): Response
    {
        return $this->applyStatus($request, (int) ($params['id'] ?? 0), 'archived');
    }

    private function applyStatus(Request $request, int $id, string $status): Response
    {
        $res = ContactMessageService::updateStatus($id, $status);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
        } else {
            Session::flash('success', 'Mensagem marcada como ' . strtolower(ContactMessage::statusLabel($res['status'])) . '.');
        }

        // Volta para o filtro em que a pessoa estava (validado, sem open redirect).
        $backFilter = ContactMessage::normalizeStatus((string) $request->input('status_filter', ''));
        $target = '/admin/mensagens' . ($backFilter !== null ? '?status=' . $backFilter : '');
        return Response::redirect($target);
    }
}
