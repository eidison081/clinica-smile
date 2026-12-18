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
use App\Models\RevenueContract;

final class PatientController
{
    public function index(Request $request): Response
    {
        $filters = [
            'q' => (string) $request->query('q', ''),
            'status' => (string) $request->query('status', ''),
            'financial' => (string) $request->query('financial', ''),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = Patient::paginate($filters, $page, 10);

        return Response::html(View::render('admin/patients/index', [
            'title' => 'Pacientes — Smile Management',
            'pageTitle' => 'Gestão de Pacientes',
            'pageSubtitle' => 'Prontuário cadastral, agendamentos e posição financeira',
            'activeAdmin' => 'patients',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'filters' => $filters,
            'pagination' => $result,
        ], 'admin'));
    }

    public function show(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $patient = Patient::find($id);
        if (!$patient) {
            Session::flash('error', 'Paciente não encontrado.');
            return Response::redirect('/admin/pacientes');
        }

        $appointments = Appointment::byPatient($id);
        $contracts = RevenueContract::allWithTotals(['patient_id' => $id]);

        $totalContracted = 0.0;
        $totalReceived = 0.0;
        foreach ($contracts as $c) {
            if ($c['status'] !== 'cancelled') {
                $totalContracted += (float) $c['contracted_amount'];
                $totalReceived += (float) $c['total_received'];
            }
        }

        return Response::html(View::render('admin/patients/show', [
            'title' => $patient['name'] . ' — Smile Management',
            'pageTitle' => $patient['name'],
            'pageSubtitle' => 'Ficha individual e histórico integrado',
            'activeAdmin' => 'patients',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'patient' => $patient,
            'appointments' => $appointments,
            'contracts' => $contracts,
            'totalContracted' => $totalContracted,
            'totalReceived' => $totalReceived,
            'pendingBalance' => max(0.0, $totalContracted - $totalReceived),
        ], 'admin'));
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $v = (new Validator())
            ->required('name', $data['name'] ?? '', 'Nome')
            ->maxLen('name', $data['name'] ?? '', 150, 'Nome')
            ->required('birth_date', $data['birth_date'] ?? '', 'Data de nascimento')
            ->date('birth_date', $data['birth_date'] ?? '', 'Data de nascimento')
            ->required('phone', $data['phone'] ?? '', 'Telefone')
            ->required('email', $data['email'] ?? '', 'E-mail')
            ->email('email', $data['email'] ?? '');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/pacientes');
        }

        Patient::create($data);
        Session::flash('success', 'Paciente cadastrado com sucesso.');
        return Response::redirect('/admin/pacientes');
    }

    public function update(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (!Patient::find($id)) {
            Session::flash('error', 'Paciente não encontrado.');
            return Response::redirect('/admin/pacientes');
        }

        $data = $request->all();
        $v = (new Validator())
            ->required('name', $data['name'] ?? '', 'Nome')
            ->required('birth_date', $data['birth_date'] ?? '', 'Data de nascimento')
            ->date('birth_date', $data['birth_date'] ?? '', 'Data de nascimento')
            ->required('phone', $data['phone'] ?? '', 'Telefone')
            ->required('email', $data['email'] ?? '', 'E-mail')
            ->email('email', $data['email'] ?? '');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/pacientes');
        }

        Patient::update($id, $data);
        Session::flash('success', 'Dados do paciente atualizados.');
        return Response::redirect('/admin/pacientes');
    }

    public function destroy(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (!Patient::find($id)) {
            Session::flash('error', 'Paciente não encontrado.');
            return Response::redirect('/admin/pacientes');
        }

        $outcome = Patient::deleteControlled($id);
        if ($outcome === 'deactivated') {
            Session::flash('success', 'Paciente possui histórico clínico ou financeiro vinculado e foi marcado como inativo para preservar a integridade.');
        } else {
            Session::flash('success', 'Paciente removido definitivamente.');
        }
        return Response::redirect('/admin/pacientes');
    }
}
