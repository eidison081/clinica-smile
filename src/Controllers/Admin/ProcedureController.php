<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\AppointmentRequest;
use App\Models\Procedure;
use App\Models\ProcedureCategory;
use App\Models\Specialty;

final class ProcedureController
{
    public function index(Request $request): Response
    {
        $filters = [
            'category_id' => $request->query('category_id', ''),
            'q' => $request->query('q', ''),
            'status' => $request->query('status', ''),
        ];

        return Response::html(View::render('admin/procedures/index', [
            'title' => 'Procedimentos — Smile Management',
            'pageTitle' => 'Catálogo de Procedimentos',
            'pageSubtitle' => 'Valores, durações e disponibilidade sincronizados com o site público',
            'activeAdmin' => 'procedures',
            'pendingRequestsCount' => AppointmentRequest::countPending(),
            'procedures' => Procedure::all($filters),
            'categories' => ProcedureCategory::all(),
            'specialties' => Specialty::all(),
            'filters' => $filters,
        ], 'admin'));
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $v = $this->validate($data);
        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/procedimentos');
        }

        Procedure::create($data);
        Session::flash('success', 'Procedimento cadastrado e disponibilizado no catálogo.');
        return Response::redirect('/admin/procedimentos');
    }

    public function update(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (!Procedure::find($id)) {
            Session::flash('error', 'Procedimento não encontrado.');
            return Response::redirect('/admin/procedimentos');
        }

        $data = $request->all();
        $v = $this->validate($data);
        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/procedimentos');
        }

        Procedure::update($id, $data);
        Session::flash('success', 'Procedimento atualizado com sucesso.');
        return Response::redirect('/admin/procedimentos');
    }

    public function destroy(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (!Procedure::find($id)) {
            Session::flash('error', 'Procedimento não encontrado.');
            return Response::redirect('/admin/procedimentos');
        }

        $res = Procedure::deleteOrDeactivate($id);
        if ($res === 'deactivated') {
            Session::flash('success', 'Procedimento possui agendamentos vinculados e foi desativado.');
        } else {
            Session::flash('success', 'Procedimento removido do catálogo.');
        }
        return Response::redirect('/admin/procedimentos');
    }

    private function validate(array $data): Validator
    {
        return (new Validator())
            ->required('name', $data['name'] ?? '', 'Nome do procedimento')
            ->required('category_id', $data['category_id'] ?? '', 'Categoria')
            ->required('specialty_id', $data['specialty_id'] ?? '', 'Especialidade')
            ->positiveNumber('price', $data['price'] ?? '', 'Preço', true)
            ->positiveNumber('duration_minutes', $data['duration_minutes'] ?? '', 'Duração');
    }
}
