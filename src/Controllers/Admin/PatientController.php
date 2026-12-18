<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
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
            ->date('birth_date', $data['birth_date'] ?? '', 'Data de nascimento')
            ->required('phone', $data['phone'] ?? '', 'Telefone')
            ->required('email', $data['email'] ?? '', 'E-mail')
            ->email('email', $data['email'] ?? '');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/pacientes');
        }

        // Duplicidade: e-mail normalizado igual ao de outro cadastro
        // bloqueia (com link para o existente); telefone igual é só
        // aviso, pois pode ser número compartilhado da família.
        // Conferir e gravar na mesma transação (BEGIN IMMEDIATE no
        // SQLite) para cadastros simultâneos não duplicarem.
        $owned = Database::beginTransaction(true);
        try {
            $emailDuplicate = Patient::findDuplicateByEmail((string) ($data['email'] ?? ''));
            if ($emailDuplicate !== null) {
                $phoneDuplicate = Patient::findDuplicateByPhone((string) ($data['phone'] ?? ''));
                Database::rollBackTransaction($owned);
                Session::flash('error', self::emailDuplicateMessage($emailDuplicate, $phoneDuplicate, false));
                Session::flash('error_link', '/admin/pacientes/' . (int) $emailDuplicate['id']);
                return Response::redirect('/admin/pacientes');
            }
            $phoneDuplicate = Patient::findDuplicateByPhone((string) ($data['phone'] ?? ''));
            Patient::create($data);
            Database::commitTransaction($owned);
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }

        Session::flash('success', 'Paciente cadastrado com sucesso.' . self::phoneDuplicateWarning($phoneDuplicate));
        if ($phoneDuplicate !== null) {
            Session::flash('success_link', '/admin/pacientes/' . (int) $phoneDuplicate['id']);
        }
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
            ->date('birth_date', $data['birth_date'] ?? '', 'Data de nascimento')
            ->required('phone', $data['phone'] ?? '', 'Telefone')
            ->required('email', $data['email'] ?? '', 'E-mail')
            ->email('email', $data['email'] ?? '');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            return Response::redirect('/admin/pacientes');
        }

        // Mesma regra do cadastro, excluindo o próprio paciente: e-mail
        // de outro cadastro bloqueia a edição; telefone repetido avisa.
        $owned = Database::beginTransaction(true);
        try {
            $emailDuplicate = Patient::findDuplicateByEmail((string) ($data['email'] ?? ''), $id);
            if ($emailDuplicate !== null) {
                $phoneDuplicate = Patient::findDuplicateByPhone((string) ($data['phone'] ?? ''), $id);
                Database::rollBackTransaction($owned);
                Session::flash('error', self::emailDuplicateMessage($emailDuplicate, $phoneDuplicate, true));
                Session::flash('error_link', '/admin/pacientes/' . (int) $emailDuplicate['id']);
                return Response::redirect('/admin/pacientes');
            }
            $phoneDuplicate = Patient::findDuplicateByPhone((string) ($data['phone'] ?? ''), $id);
            Patient::update($id, $data);
            Database::commitTransaction($owned);
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }

        Session::flash('success', 'Dados do paciente atualizados.' . self::phoneDuplicateWarning($phoneDuplicate));
        if ($phoneDuplicate !== null) {
            Session::flash('success_link', '/admin/pacientes/' . (int) $phoneDuplicate['id']);
        }
        return Response::redirect('/admin/pacientes');
    }

    /** Mensagem clara de e-mail duplicado, nomeando o cadastro existente. */
    private static function emailDuplicateMessage(array $emailDuplicate, ?array $phoneDuplicate, bool $isUpdate): string
    {
        $message = ($isUpdate
            ? 'Não foi possível salvar: este e-mail já pertence a outro paciente: '
            : 'Já existe um paciente cadastrado com este e-mail: ')
            . $emailDuplicate['name'] . ' (cadastro #' . (int) $emailDuplicate['id'] . '). '
            . 'Nada foi duplicado — abra o cadastro existente para conferir ou editar.';
        if ($phoneDuplicate !== null && (int) $phoneDuplicate['id'] !== (int) $emailDuplicate['id']) {
            $message .= ' O telefone informado também consta no cadastro de '
                . $phoneDuplicate['name'] . ' (#' . (int) $phoneDuplicate['id'] . ').';
        }
        return $message;
    }

    /** Aviso (sem bloqueio) quando o telefone já consta em outro cadastro. */
    private static function phoneDuplicateWarning(?array $phoneDuplicate): string
    {
        if ($phoneDuplicate === null) {
            return '';
        }
        return ' Atenção: este telefone já consta no cadastro de '
            . $phoneDuplicate['name'] . ' (#' . (int) $phoneDuplicate['id'] . ')'
            . ' — se for a mesma pessoa, confira para não duplicar; se for familiar com número compartilhado, pode manter.';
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
