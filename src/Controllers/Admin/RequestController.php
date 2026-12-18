<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AppointmentRequest;
use App\Models\Professional;
use App\Services\AppointmentRequestService;

final class RequestController
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        return Response::html(View::render('admin/requests/index', [
            'title' => 'Solicitações Online — Smile Management',
            'pageTitle' => 'Solicitações do Site',
            'pageSubtitle' => 'Pedidos de agendamento recebidos pelo portal público',
            'activeAdmin' => 'requests',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'requests' => AppointmentRequest::all($status ?: null),
            'professionals' => Professional::all(true),
            'statusFilter' => $status,
        ], 'admin'));
    }

    public function approve(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $professionalId = (int) $request->input('professional_id', 0);
        $date = (string) $request->input('preferred_date', '');
        $time = (string) $request->input('preferred_time', '');

        if ($professionalId <= 0) {
            Session::flash('error', 'Selecione um profissional para aprovar a solicitação.');
            return Response::redirect('/admin/solicitacoes');
        }

        $res = AppointmentRequestService::approveRequest(
            $id,
            $professionalId,
            $date ?: null,
            $time ?: null
        );

        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/solicitacoes');
        }

        Session::flash('success', 'Solicitação aprovada! Paciente e agendamento confirmados na agenda.');
        return Response::redirect('/admin/solicitacoes');
    }

    public function reject(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        // Recusa condicional: só sai de 'pending' uma única vez.
        $res = AppointmentRequestService::rejectRequest($id);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/solicitacoes');
        }
        Session::flash('success', 'Solicitação marcada como recusada.');
        return Response::redirect('/admin/solicitacoes');
    }
}
