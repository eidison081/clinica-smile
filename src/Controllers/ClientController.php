<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ClientAreaService;
use App\Services\ClientPortalService;
use App\Services\RateLimitService;

/**
 * Área do cliente "Minha Consulta" — sessão própria, separada do admin.
 * Acesso: código de acompanhamento + telefone ou e-mail do agendamento.
 */
final class ClientController
{
    private const SESSION_KEY = 'client_request_id';
    private const EXPIRES_KEY = 'client_expires_at';
    // Rate limit do login: persistente no servidor (RateLimitService),
    // por IP e pelo identificador da solicitação (código normalizado,
    // gravado só como hash). Trocar de sessão/navegador não zera.
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_SECONDS = 600;

    public function show(Request $request): Response
    {
        $details = $this->currentDetails();
        $rescheduleDate = (string) $request->query('remarcar_data', '');
        $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', $rescheduleDate);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $rescheduleDate
            || $rescheduleDate < date('Y-m-d')
            || $rescheduleDate > date('Y-m-d', strtotime('+60 days'))) {
            $rescheduleDate = date('Y-m-d', strtotime('+1 day'));
        }
        $rescheduleSlots = $details ? ClientAreaService::rescheduleOptions($details, $rescheduleDate) : [];
        return Response::html(View::render('site/minha-consulta', [
            'title' => 'Minha Consulta — Clínica Smile',
            'activeNav' => 'minha-consulta',
            'details' => $details,
            'error' => Session::getFlash('error'),
            'success' => Session::getFlash('success'),
            'clinic' => app_config('clinic'),
            'demoOpenAccess' => Auth::openAccess(),
            'chatContext' => $details ? self::chatContext($details) : null,
            'rescheduleDate' => $rescheduleDate,
            'rescheduleSlots' => $rescheduleSlots,
            'whatsappUrl' => $details
                ? clinic_whatsapp_url(self::whatsappMessage($details))
                : clinic_whatsapp_url('Olá, Clínica Smile! Preciso de ajuda para acessar minha consulta.'),
        ], 'site'));
    }

    /** Demonstração em 1 clique para avaliação, sem código nem senha. */
    public function demo(Request $request): Response
    {
        if (!Auth::openAccess()) {
            Session::flash('error', 'A demonstração aberta está desligada. Entre com seu código de acompanhamento.');
            return Response::redirect('/minha-consulta');
        }
        $requestId = ClientPortalService::demoRequestId();
        if ($requestId === null) {
            Session::flash('error', 'Consulta demonstrativa não encontrada. Restaure os dados demo e tente novamente.');
            return Response::redirect('/minha-consulta');
        }
        try {
            $restored = ClientAreaService::restoreDemo($requestId);
            if (is_array($restored) && empty($restored['ok'])) {
                Session::flash('error', $restored['error'] ?? 'Não foi possível restaurar a consulta demonstrativa. Tente novamente.');
                return Response::redirect('/minha-consulta');
            }
        } catch (\Throwable) {
            Session::flash('error', 'Não foi possível restaurar a consulta demonstrativa. Tente novamente.');
            return Response::redirect('/minha-consulta');
        }
        Session::start();
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        Session::set(self::SESSION_KEY, $requestId);
        Session::set(self::EXPIRES_KEY, time() + 2 * 3600);
        Session::flash('success', 'Demonstração aberta para avaliação: consulta fictícia, sem código e sem senha.');
        return Response::redirect('/minha-consulta');
    }

    public function login(Request $request): Response
    {
        $code = (string) $request->input('tracking_code', '');
        $contact = (string) $request->input('contact', '');
        $buckets = self::loginRateLimitBuckets($code);

        // Consome a tentativa antes de conferir as credenciais, de forma
        // atômica e persistente: no máximo MAX_ATTEMPTS por janela, por
        // IP e por código — nem sessão nova nem IP rotativo furam os dois.
        if (!RateLimitService::consume($buckets)) {
            // Erro genérico: não revela se o código existe.
            Session::flash('error', 'Muitas tentativas. Aguarde alguns minutos e tente novamente, ou fale com a clínica.');
            return Response::redirect('/minha-consulta');
        }

        $requestId = ClientPortalService::authenticate($code, $contact);

        if ($requestId === null) {
            // Erro genérico: não revela se o código existe.
            Session::flash('error', 'Código ou telefone/e-mail não conferem. Confira os dados da sua solicitação e tente novamente.');
            return Response::redirect('/minha-consulta');
        }

        // Sucesso zera as janelas deste IP/código.
        RateLimitService::reset($buckets);
        Session::start();
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        Session::set(self::SESSION_KEY, $requestId);
        Session::set(self::EXPIRES_KEY, time() + 2 * 3600);
        return Response::redirect('/minha-consulta');
    }

    /**
     * Janelas do login: IP da requisição e identificador da solicitação
     * (código normalizado). Os identificadores só são gravados como
     * hash SHA-256 pela RateLimitService, nunca em texto.
     *
     * @return array<int, array{scope:string, identifier:string, max:int, windowSeconds:int}>
     */
    private static function loginRateLimitBuckets(string $code): array
    {
        return [
            [
                'scope' => 'client_login_ip',
                'identifier' => trim((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
                'max' => self::MAX_ATTEMPTS,
                'windowSeconds' => self::WINDOW_SECONDS,
            ],
            [
                'scope' => 'client_login_code',
                'identifier' => ClientPortalService::normalizeCode($code),
                'max' => self::MAX_ATTEMPTS,
                'windowSeconds' => self::WINDOW_SECONDS,
            ],
        ];
    }

    public function logout(Request $request): Response
    {
        unset($_SESSION[self::SESSION_KEY], $_SESSION[self::EXPIRES_KEY]);
        Session::flash('success', 'Você saiu da área Minha Consulta com segurança.');
        return Response::redirect('/minha-consulta');
    }


    /** Aprovação de etapa do plano de tratamento (persiste). */
    public function approveStep(Request $request, array $params = []): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        try {
            $ok = ClientAreaService::approveStep((int) $details['request_id'], (int) ($params['id'] ?? 0));
        } catch (\Throwable) {
            $ok = false;
        }
        Session::flash($ok ? 'success' : 'error', $ok
            ? 'Etapa aprovada e registrada no seu plano de tratamento.'
            : 'Esta etapa já estava aprovada ou não foi encontrada.');
        return Response::redirect('/minha-consulta#plano');
    }

    /** Checklist de preparação (persiste marcações). */
    public function saveChecklist(Request $request): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        $items = $request->input('items', []);
        try {
            ClientAreaService::saveChecklist((int) $details['request_id'], is_array($items) ? $items : []);
            Session::flash('success', 'Preparação atualizada. Bom atendimento!');
        } catch (\Throwable) {
            Session::flash('error', 'Não foi possível salvar a preparação. Tente novamente.');
        }
        return Response::redirect('/minha-consulta#preparacao');
    }

    /** Remarcar vendo vagas reais (persiste). */
    public function reschedule(Request $request): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        try {
            $result = ClientAreaService::reschedule(
                $details,
                (string) $request->input('date', ''),
                (string) $request->input('time', '')
            );
        } catch (\Throwable) {
            $result = ['ok' => false, 'error' => 'Não foi possível remarcar agora. Tente novamente ou fale com a clínica pelo WhatsApp.'];
        }
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok']
            ? 'Consulta remarcada com sucesso. Confira a nova data na confirmação acima.'
            : ($result['error'] ?? 'Não foi possível remarcar.'));
        return Response::redirect('/minha-consulta#remarcar');
    }

    /** Cancelar a própria consulta (persiste; demo restaura ao reentrar). */
    public function cancel(Request $request): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        try {
            $result = ClientAreaService::cancel($details);
        } catch (\Throwable) {
            $result = ['ok' => false, 'error' => 'Não foi possível cancelar agora. Tente novamente ou fale com a clínica pelo WhatsApp.'];
        }
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok']
            ? 'Consulta cancelada. Se quiser, fale com a clínica pelo WhatsApp para um novo horário.'
            : ($result['error'] ?? 'Não foi possível cancelar.'));
        return Response::redirect('/minha-consulta');
    }

    /** Avaliação da experiência (persiste e entra no histórico). */
    public function review(Request $request): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        try {
            $ok = ClientAreaService::addReview(
                (int) $details['request_id'],
                (int) $request->input('rating', 0),
                (string) $request->input('comment', '')
            );
        } catch (\Throwable) {
            $ok = false;
        }
        Session::flash($ok ? 'success' : 'error', $ok
            ? 'Obrigado pela avaliação! Ela ficou registrada no seu histórico.'
            : 'Escolha uma nota de 1 a 5 para avaliar.');
        return Response::redirect('/minha-consulta#avaliacao');
    }

    /** Documento imprimível do cliente, com código de verificação. */
    public function document(Request $request, array $params = []): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        $document = ClientAreaService::document((int) $details['request_id'], (int) ($params['id'] ?? 0));
        if (!$document) {
            Session::flash('error', 'Documento não encontrado na sua área.');
            return Response::redirect('/minha-consulta#documentos');
        }
        return Response::html(View::render('site/minha-consulta-documento', [
            'title' => $document['title'] . ' — Clínica Smile',
            'activeNav' => 'minha-consulta',
            'details' => $details,
            'clinic' => app_config('clinic'),
            'docTitle' => $document['title'],
            'docBody' => $document['body'],
            'docDate' => $document['issued_date'],
            'docProfessional' => $document['professional_name'],
            'verificationCode' => $document['verification_code'],
        ], 'site'));
    }

    /** Comprovante imprimível de um pagamento do próprio contrato. */
    public function receipt(Request $request, array $params = []): Response
    {
        $details = $this->requireDetails();
        if ($details instanceof Response) {
            return $details;
        }
        $payment = null;
        foreach ($details['payments'] as $candidate) {
            if ((int) $candidate['id'] === (int) ($params['id'] ?? 0)) {
                $payment = $candidate;
                break;
            }
        }
        if (!$payment) {
            Session::flash('error', 'Comprovante não encontrado na sua área.');
            return Response::redirect('/minha-consulta#financeiro');
        }
        $code = 'SMILE-REC-' . strtoupper(substr(hash('sha256', $details['code'] . '|pagamento|' . $payment['id']), 0, 8));
        $body = "Recebemos de {$details['patient_name']} o valor de " . money($payment['amount'])
            . ', referente ao tratamento de ' . $details['procedure_name'] . '.'
            . "\nForma de pagamento: " . payment_method_label($payment['payment_method']) . '.'
            . ($payment['notes'] ? "\nObservação: " . $payment['notes'] . '.' : '')
            . "\nTotal do tratamento: " . money($details['total'])
            . ' · Já pago: ' . money($details['paid'])
            . ' · Quanto falta: ' . money($details['balance']) . '.'
            . "\n\nComprovante demonstrativo de acompanhamento; pagamentos são registrados pela clínica, sem cobrança online nesta área.";
        return Response::html(View::render('site/minha-consulta-documento', [
            'title' => 'Comprovante de pagamento — Clínica Smile',
            'activeNav' => 'minha-consulta',
            'details' => $details,
            'clinic' => app_config('clinic'),
            'docTitle' => 'Comprovante de pagamento',
            'docBody' => $body,
            'docDate' => $payment['payment_date'],
            'docProfessional' => $details['professional_name'],
            'verificationCode' => $code,
        ], 'site'));
    }

    private function requireDetails(): array|Response
    {
        $details = $this->currentDetails();
        if (!$details) {
            Session::flash('error', 'Entre com seu código para acessar esta função.');
            return Response::redirect('/minha-consulta');
        }
        return $details;
    }

    /** Arquivo .ics do próprio agendamento (só com sessão do cliente). */
    public function calendar(Request $request): Response
    {
        $details = $this->currentDetails();
        if (!$details || empty($details['date']) || empty($details['time'])) {
            Session::flash('error', 'Entre com seu código para baixar o arquivo da agenda.');
            return Response::redirect('/minha-consulta');
        }

        $tz = new \DateTimeZone((string) app_config('timezone', 'America/Sao_Paulo'));
        $start = new \DateTimeImmutable($details['date'] . ' ' . $details['time'], $tz);
        $end = !empty($details['end_time'])
            ? new \DateTimeImmutable($details['date'] . ' ' . $details['end_time'], $tz)
            : $start->modify('+' . max(15, (int) $details['duration_minutes']) . ' minutes');
        if ($end <= $start) {
            $end = $start->modify('+60 minutes');
        }
        $utc = new \DateTimeZone('UTC');
        $escape = static fn (string $v): string => str_replace(
            ["\\", ';', ',', "\r\n", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n'],
            $v
        );
        $clinic = app_config('clinic');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Clinica Smile//Minha Consulta//PT-BR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . $details['code'] . '@clinicasmile.example',
            'DTSTAMP:' . (new \DateTimeImmutable('now', $utc))->format('Ymd\THis\Z'),
            'DTSTART:' . $start->setTimezone($utc)->format('Ymd\THis\Z'),
            'DTEND:' . $end->setTimezone($utc)->format('Ymd\THis\Z'),
            'SUMMARY:' . $escape('Clínica Smile — ' . $details['procedure_name']),
            'LOCATION:' . $escape((string) ($clinic['address'] ?? '')),
            'DESCRIPTION:' . $escape(
                'Status: ' . $details['status']
                . ' · Especialista: ' . $details['professional_name']
                . ' · Código de acompanhamento: ' . $details['code']
                . ' · Ambiente demonstrativo, dados fictícios.'
            ),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return new Response(implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="minha-consulta-clinica-smile.ics"',
        ]);
    }

    /** Contexto mínimo do assistente virtual: somente dados do próprio cliente. */
    private static function chatContext(array $details): array
    {
        $names = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        $weekday = $details['date'] ? ($names[(int) date('w', strtotime($details['date']))] ?? '') : '';
        return [
            'loggedIn' => true,
            'firstName' => explode(' ', trim($details['patient_name']))[0],
            'code' => $details['code'],
            'procedure' => $details['procedure_name'],
            'date' => format_date($details['date']),
            'weekday' => $weekday,
            'time' => $details['time'],
            'professional' => $details['professional_name'],
            'status' => $details['status'],
            'confirmationTitle' => $details['confirmation_title'],
            'hasContract' => (bool) $details['contract'],
            'total' => $details['total'] !== null ? money($details['total']) : null,
            'paid' => $details['paid'] !== null ? money($details['paid']) : null,
            'balance' => $details['balance'] !== null ? money($details['balance']) : null,
            'financialStatus' => $details['financial_status'],
        ];
    }

    private static function whatsappMessage(array $details): string
    {
        return 'Olá, Clínica Smile! Sou ' . $details['patient_name']
            . ' (código ' . $details['code'] . '). Minha consulta de '
            . $details['procedure_name'] . ' está marcada para '
            . format_date($details['date']) . ' às ' . $details['time']
            . '. Podem me ajudar?';
    }

    private function currentDetails(): ?array
    {
        $id = Session::get(self::SESSION_KEY);
        $expires = (int) Session::get(self::EXPIRES_KEY, 0);
        if (!$id || ($expires > 0 && $expires < time())) {
            unset($_SESSION[self::SESSION_KEY], $_SESSION[self::EXPIRES_KEY]);
            return null;
        }
        return ClientPortalService::details((int) $id);
    }

}
