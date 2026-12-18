<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\AppointmentRequest;
use App\Services\DashboardService;

final class DashboardController
{
    public function index(Request $request): Response
    {
        $preset = (string) $request->query('period', 'month');
        $startDate = (string) $request->query('start_date', '');
        $endDate = (string) $request->query('end_date', '');

        if (!$startDate || !$endDate) {
            [$startDate, $endDate] = match ($preset) {
                '30d' => [date('Y-m-d', strtotime('-30 days')), date('Y-m-d', strtotime('+30 days'))],
                'year' => [date('Y-01-01'), date('Y-12-31')],
                default => [date('Y-m-01'), date('Y-m-t')],
            };
        }

        $overview = DashboardService::overview($startDate, $endDate);

        return Response::html(View::render('admin/dashboard', [
            'title' => 'Dashboard — Smile Management',
            'pageTitle' => 'Visão Geral Executiva',
            'pageSubtitle' => 'Indicadores operacionais e financeiros em tempo real',
            'activeAdmin' => 'dashboard',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'preset' => $preset,
            'overview' => $overview,
        ], 'admin'));
    }
}
