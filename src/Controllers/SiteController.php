<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Procedure;
use App\Models\ProcedureCategory;
use App\Models\Professional;
use App\Models\Specialty;
use App\Services\AppointmentRequestService;
use App\Services\ContactMessageService;

final class SiteController
{
    public function home(Request $request): Response
    {
        $specialties = Specialty::all();
        $featuredProcedures = Procedure::all(['status' => 'active', 'featured' => true]);
        $professionals = array_slice(Professional::all(true), 0, 4);

        return Response::html(View::render('site/home', [
            'title' => 'Clínica Smile — Luxury Dental & Aesthetic Institute',
            'activeNav' => 'home',
            'specialties' => $specialties,
            'featuredProcedures' => $featuredProcedures,
            'professionals' => $professionals,
        ], 'site'));
    }

    public function about(Request $request): Response
    {
        return Response::html(View::render('site/about', [
            'title' => 'Sobre a Clínica — Clínica Smile',
            'activeNav' => 'about',
            'professionalsCount' => count(Professional::all(true)),
            'proceduresCount' => count(Procedure::all(['status' => 'active'])),
        ], 'site'));
    }

    public function specialties(Request $request): Response
    {
        $specialties = Specialty::all();
        $procedures = Procedure::all(['status' => 'active']);
        $bySpec = [];
        foreach ($procedures as $p) {
            $bySpec[(int) $p['specialty_id']][] = $p;
        }

        return Response::html(View::render('site/specialties', [
            'title' => 'Especialidades — Clínica Smile',
            'activeNav' => 'specialties',
            'specialties' => $specialties,
            'proceduresBySpec' => $bySpec,
        ], 'site'));
    }

    public function procedures(Request $request): Response
    {
        $categories = ProcedureCategory::all();
        $selectedCat = (string) $request->query('categoria', '');
        $q = (string) $request->query('q', '');

        $procedures = Procedure::all([
            'status' => 'active',
            'category_slug' => $selectedCat ?: null,
            'q' => $q ?: null,
        ]);

        return Response::html(View::render('site/procedures', [
            'title' => 'Procedimentos — Clínica Smile',
            'activeNav' => 'procedures',
            'categories' => $categories,
            'procedures' => $procedures,
            'selectedCat' => $selectedCat,
            'q' => $q,
        ], 'site'));
    }

    public function team(Request $request): Response
    {
        return Response::html(View::render('site/team', [
            'title' => 'Corpo Clínico — Clínica Smile',
            'activeNav' => 'team',
            'professionals' => Professional::all(true),
        ], 'site'));
    }

    public function gallery(Request $request): Response
    {
        return Response::html(View::render('site/gallery', [
            'title' => 'Galeria & Arquitetura — Clínica Smile',
            'activeNav' => 'gallery',
        ], 'site'));
    }

    public function contact(Request $request): Response
    {
        return Response::html(View::render('site/contact', [
            'title' => 'Contato & Concierge — Clínica Smile',
            'activeNav' => 'contact',
        ], 'site'));
    }

    public function submitContact(Request $request): Response
    {
        $v = (new Validator())
            ->required('name', $request->input('name'), 'Nome')
            ->maxLen('name', $request->input('name'), 150, 'Nome')
            ->email('email', $request->input('email'))
            ->required('email', $request->input('email'), 'E-mail')
            ->maxLen('phone', $request->input('phone'), 30, 'Telefone')
            ->required('message', $request->input('message'), 'Mensagem')
            ->maxLen('message', $request->input('message'), 5000, 'Mensagem');

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            Session::flash('_old', $request->all());
            return Response::redirect('/contato');
        }

        // Persiste em contact_messages (honeypot + rate limit no serviço).
        // Honeypot preenchido responde igual ao sucesso, sem gravar nada.
        $res = ContactMessageService::submit(
            $request->all(),
            isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null,
            $request->header('user-agent') !== null ? (string) $request->header('user-agent') : null
        );
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            Session::flash('_old', $request->all());
            return Response::redirect('/contato');
        }

        Session::flash('success', 'Mensagem recebida pelo nosso Concierge. Retornaremos em breve pelo e-mail informado.');
        return Response::redirect('/contato');
    }

    public function booking(Request $request): Response
    {
        $procedures = Procedure::all(['status' => 'active']);
        $professionals = Professional::all(true);
        $selectedProcedure = (int) $request->query('procedimento', 0);
        $confirmedRequest = Session::getFlash('confirmed_request');

        return Response::html(View::render('site/booking', [
            'title' => 'Agendamento — Clínica Smile',
            'activeNav' => 'booking',
            'procedures' => $procedures,
            'professionals' => $professionals,
            'selectedProcedure' => $selectedProcedure,
            'confirmedRequest' => $confirmedRequest,
            'minDate' => date('Y-m-d'),
        ], 'site'));
    }

    public function submitBooking(Request $request): Response
    {
        $data = $request->all();
        $v = (new Validator())
            ->required('procedure_id', $data['procedure_id'] ?? '', 'Procedimento')
            ->required('patient_name', $data['patient_name'] ?? '', 'Nome completo')
            ->maxLen('patient_name', $data['patient_name'] ?? '', 150, 'Nome completo')
            ->required('patient_phone', $data['patient_phone'] ?? '', 'Telefone')
            ->required('patient_email', $data['patient_email'] ?? '', 'E-mail')
            ->email('patient_email', $data['patient_email'] ?? '', 'E-mail')
            ->required('preferred_date', $data['preferred_date'] ?? '', 'Data pretendida')
            ->date('preferred_date', $data['preferred_date'] ?? '', 'Data pretendida')
            ->required('preferred_time', $data['preferred_time'] ?? '', 'Horário disponível')
            ->time('preferred_time', $data['preferred_time'] ?? '', 'Horário disponível');

        if (!empty($data['preferred_date']) && $data['preferred_date'] < date('Y-m-d')) {
            $v->addError('preferred_date', 'Escolha uma data igual ou posterior a hoje.');
        }

        if ($v->fails()) {
            Session::flash('error', $v->firstError());
            Session::flash('_old', $data);
            return Response::redirect('/agendamento');
        }

        $res = AppointmentRequestService::submitPublicRequest($data);
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
            Session::flash('_old', $data);
            return Response::redirect('/agendamento');
        }

        $proc = Procedure::find((int) $data['procedure_id']);
        Session::flash('confirmed_request', [
            'code' => $res['request']['request_code'],
            'patient_name' => trim($data['patient_name']),
            'procedure_name' => $proc['name'] ?? 'Procedimento selecionado',
            'date' => $data['preferred_date'],
            'time' => $data['preferred_time'],
        ]);
        Session::flash('success', 'Solicitação registrada com sucesso! Nossa equipe confirmará sua agenda em instantes.');
        return Response::redirect('/agendamento');
    }
}
