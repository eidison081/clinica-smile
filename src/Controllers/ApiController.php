<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ScheduleService;

final class ApiController
{
    public function availableSlots(Request $request): Response
    {
        $procedureId = (int) $request->query('procedure_id', 0);
        $date = (string) $request->query('date', '');
        $profId = (int) $request->query('professional_id', 0);

        if ($procedureId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return Response::json(['slots' => []], 400);
        }

        if ($date < date('Y-m-d')) {
            return Response::json(['slots' => []]);
        }

        $slots = ScheduleService::availableSlots(
            $procedureId,
            $date,
            $profId > 0 ? $profId : null
        );

        return Response::json(['slots' => $slots]);
    }
}
