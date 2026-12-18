<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\AppointmentRequest;
use App\Models\Professional;
use App\Models\Specialty;

final class ProfessionalController
{
    public function index(Request $request): Response
    {
        return Response::html(View::render('admin/professionals/index', [
            'title' => 'Profissionais — Smile Management',
            'pageTitle' => 'Corpo Clínico',
            'pageSubtitle' => 'Especialidades, horários de atendimento e disponibilidade',
            'activeAdmin' => 'professionals',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'professionals' => Professional::all(false),
            'specialties' => Specialty::all(),
        ], 'admin'));
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $v = $this->validate($data);
        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/profissionais');
        }

        $data['work_days'] = $this->encodeWorkDays($data['work_days'] ?? [1, 2, 3, 4, 5]);
        Professional::create($data);
        Session::flash('success', 'Profissional cadastrado com sucesso.');
        return Response::redirect('/admin/profissionais');
    }

    public function update(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (!Professional::find($id)) {
            Session::flash('error', 'Profissional não encontrado.');
            return Response::redirect('/admin/profissionais');
        }

        $data = $request->all();
        $v = $this->validate($data);
        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/profissionais');
        }

        $data['work_days'] = $this->encodeWorkDays($data['work_days'] ?? [1, 2, 3, 4, 5]);
        Professional::update($id, $data);
        Session::flash('success', 'Cadastro do profissional atualizado.');
        return Response::redirect('/admin/profissionais');
    }

    public function toggleStatus(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $next = Professional::toggleStatus($id);
        Session::flash('success', 'Situação alterada para ' . status_label($next) . '.');
        return Response::redirect('/admin/profissionais');
    }

    private function validate(array $data): Validator
    {
        return (new Validator())
            ->required('name', $data['name'] ?? '', 'Nome')
            ->required('title', $data['title'] ?? '', 'Cargo / Título')
            ->required('specialty_id', $data['specialty_id'] ?? '', 'Especialidade')
            ->required('phone', $data['phone'] ?? '', 'Telefone')
            ->required('email', $data['email'] ?? '', 'E-mail')
            ->email('email', $data['email'] ?? '')
            ->time('work_start', $data['work_start'] ?? '', 'Início do expediente')
            ->time('work_end', $data['work_end'] ?? '', 'Fim do expediente');
    }

    private function encodeWorkDays(mixed $days): string
    {
        if (!is_array($days) || empty($days)) {
            return '[1,2,3,4,5]';
        }
        $clean = array_values(array_unique(array_filter(array_map('intval', $days), fn ($d) => $d >= 1 && $d <= 7)));
        sort($clean);
        return json_encode($clean ?: [1, 2, 3, 4, 5]) ?: '[1,2,3,4,5]';
    }
}
