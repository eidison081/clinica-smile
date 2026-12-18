<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Services\ScheduleService;

final class ScheduleController
{
    public function index(Request $request): Response
    {
        $viewMode = (string) $request->query('view', 'week');
        if (!in_array($viewMode, ['day', 'week', 'month'], true)) {
            $viewMode = 'week';
        }

        $date = (string) $request->query('date', date('Y-m-d'));
        if (!ScheduleService::isRealDate($date)) {
            $date = date('Y-m-d');
        }

        $profFilter = (int) $request->query('professional_id', 0);
        $dt = new \DateTimeImmutable($date);

        if ($viewMode === 'day') {
            $startDate = $date;
            $endDate = $date;
            $prevDate = $dt->modify('-1 day')->format('Y-m-d');
            $nextDate = $dt->modify('+1 day')->format('Y-m-d');
        } elseif ($viewMode === 'month') {
            $startDate = $dt->modify('first day of this month')->format('Y-m-d');
            $endDate = $dt->modify('last day of this month')->format('Y-m-d');
            $prevDate = $dt->modify('-1 month')->format('Y-m-d');
            $nextDate = $dt->modify('+1 month')->format('Y-m-d');
        } else {
            $dayOfWeek = (int) $dt->format('N');
            $monday = $dt->modify('-' . ($dayOfWeek - 1) . ' days');
            $sunday = $monday->modify('+6 days');
            $startDate = $monday->format('Y-m-d');
            $endDate = $sunday->format('Y-m-d');
            $prevDate = $monday->modify('-7 days')->format('Y-m-d');
            $nextDate = $monday->modify('+7 days')->format('Y-m-d');
        }

        $appointments = Appointment::byRange($startDate, $endDate, $profFilter ?: null);
        $blocks = ScheduleBlock::byRange($startDate, $endDate, $profFilter ?: null);
        $professionals = Professional::all(true);

        // Compute open slots for day view if a specific professional or all are selected
        $daySlots = [];
        if ($viewMode === 'day') {
            $sampleDuration = 60;
            foreach ($professionals as $prof) {
                if ($profFilter > 0 && (int) $prof['id'] !== $profFilter) {
                    continue;
                }
                $free = [];
                $wStart = ScheduleService::timeToMinutes($prof['work_start']);
                $wEnd = ScheduleService::timeToMinutes($prof['work_end']);
                for ($t = $wStart; $t + $sampleDuration <= $wEnd; $t += 30) {
                    $timeStr = ScheduleService::minutesToTime($t);
                    if (ScheduleService::checkAvailability((int) $prof['id'], $date, $timeStr, $sampleDuration) === null) {
                        $free[] = $timeStr;
                    }
                }
                $daySlots[(int) $prof['id']] = [
                    'professional' => $prof,
                    'slots' => $free,
                ];
            }
        }

        return Response::html(View::render('admin/schedule/index', [
            'title' => 'Agenda Inteligente — Smile Management',
            'pageTitle' => 'Agenda Inteligente',
            'pageSubtitle' => 'Controle de conflitos, bloqueios e fluxo de atendimentos',
            'activeAdmin' => 'schedule',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'viewMode' => $viewMode,
            'date' => $date,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'prevDate' => $prevDate,
            'nextDate' => $nextDate,
            'profFilter' => $profFilter,
            'appointments' => $appointments,
            'blocks' => $blocks,
            'daySlots' => $daySlots,
            'professionals' => $professionals,
            'patients' => Patient::allActive(),
            'procedures' => Procedure::all(['status' => 'active']),
        ], 'admin'));
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $v = (new Validator())
            ->required('patient_id', $data['patient_id'] ?? '', 'Paciente')
            ->required('professional_id', $data['professional_id'] ?? '', 'Profissional')
            ->required('procedure_id', $data['procedure_id'] ?? '', 'Procedimento')
            ->required('appointment_date', $data['appointment_date'] ?? '', 'Data')
            ->date('appointment_date', $data['appointment_date'] ?? '')
            ->required('start_time', $data['start_time'] ?? '', 'Horário inicial')
            ->time('start_time', $data['start_time'] ?? '');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/agenda');
        }

        // Duração, status e origem são definidos pelo servidor.
        unset($data['duration_minutes'], $data['status'], $data['source'], $data['end_time']);
        $res = ScheduleService::createAppointment($data);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/agenda?date=' . urlencode((string) $data['appointment_date']));
        }

        Session::flash('success', 'Agendamento registrado com sucesso.');
        return Response::redirect('/admin/agenda?date=' . urlencode((string) $data['appointment_date']));
    }

    public function updateStatus(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $status = trim((string) $request->input('status', ''));
        // Reativação é sempre explícita: reactivate=1 (ou action=reactivate,
        // ou status=reactivate) junto do destino pendente/confirmado.
        // Sem isso, concluído/cancelado/ausência nunca voltam direto.
        $reactivate = in_array(
            strtolower(trim((string) $request->input('reactivate', ''))),
            ['1', 'true', 'on', 'yes', 'sim'],
            true
        ) || strtolower(trim((string) $request->input('action', ''))) === 'reactivate';
        if ($status === 'reactivate') {
            $reactivate = true;
            $status = 'confirmed';
        } elseif ($status === '' && $reactivate) {
            $status = 'confirmed';
        }

        $res = ScheduleService::transitionAppointmentStatus($id, $status, $reactivate);
        $redirect = $request->input('redirect_to') ?: '/admin/agenda';
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect($redirect);
        }

        Session::flash(
            'success',
            ($res['reactivated'] ?? false)
                ? 'Agendamento reativado como ' . status_label($status) . ', com a agenda revalidada.'
                : 'Status do agendamento atualizado para ' . status_label($status) . '.'
        );
        return Response::redirect($redirect);
    }

    public function reschedule(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $date = (string) $request->input('appointment_date', '');
        $time = (string) $request->input('start_time', '');
        $profId = (int) $request->input('professional_id', 0);

        $v = (new Validator())
            ->required('appointment_date', $date, 'Nova data')
            ->date('appointment_date', $date)
            ->required('start_time', $time, 'Novo horário')
            ->time('start_time', $time);

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/agenda');
        }

        $res = ScheduleService::rescheduleAppointment($id, $date, $time, $profId > 0 ? $profId : null);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/agenda?date=' . urlencode($date));
        }

        Session::flash('success', 'Agendamento reagendado sem conflitos.');
        return Response::redirect('/admin/agenda?date=' . urlencode($date));
    }

    public function storeBlock(Request $request): Response
    {
        $data = $request->all();
        $v = (new Validator())
            ->required('block_date', $data['block_date'] ?? '', 'Data do bloqueio')
            ->date('block_date', $data['block_date'] ?? '')
            ->required('start_time', $data['start_time'] ?? '', 'Hora inicial')
            ->time('start_time', $data['start_time'] ?? '')
            ->required('end_time', $data['end_time'] ?? '', 'Hora final')
            ->time('end_time', $data['end_time'] ?? '')
            ->required('reason', $data['reason'] ?? '', 'Motivo');

        if (!$v->fails() && ScheduleService::timeToMinutes($data['end_time']) <= ScheduleService::timeToMinutes($data['start_time'])) {
            $v->addError('end_time', 'A hora final do bloqueio deve ser posterior à hora inicial.');
        }

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/agenda');
        }

        $res = ScheduleService::createBlock($data);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/agenda?date=' . urlencode((string) $data['block_date']));
        }

        Session::flash('success', 'Bloqueio de horário registrado na agenda.');
        return Response::redirect('/admin/agenda?date=' . urlencode((string) $data['block_date']));
    }

    public function destroyBlock(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $res = ScheduleService::deleteBlock($id);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            return Response::redirect('/admin/agenda');
        }

        Session::flash('success', 'Bloqueio removido.');
        return Response::redirect('/admin/agenda');
    }
}
