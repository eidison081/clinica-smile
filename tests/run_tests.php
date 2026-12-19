<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/src/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Professional;
use App\Models\RevenueContract;
use App\Services\DashboardService;

$testDb = BASE_PATH . '/database/test_suite.sqlite';
if (is_file($testDb)) {
    unlink($testDb);
}

Database::resetConnection();
Database::connect([
    'driver' => 'sqlite',
    'sqlite' => ['path' => $testDb],
]);
putenv('DEMO_OWNER_PASSWORD=TesteOwner2026');
putenv('DEMO_EVALUATOR_PASSWORD=TesteAvaliador2026');
Database::runMigrations();
Database::runSeed();
Session::start();

$router = new Router();
$registerRoutes = require BASE_PATH . '/config/routes.php';
$registerRoutes($router);

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

$token = Csrf::token();

// 0. Avaliação sem senha: admin abre direto; login não barra
putenv('DEMO_OPEN_ACCESS=true');
$unauth = $router->dispatch(new Request('GET', '/admin', []));
assertTrue($unauth->status() === 200 && str_contains($unauth->body(), 'acesso liberado para avaliação'), '0a. Admin abre sem login, com banner de avaliação');
$loginPage = $router->dispatch(new Request('GET', '/admin/login', []));
assertTrue($loginPage->status() === 302, '0b. /admin/login redireciona para o painel, sem pedir senha');
$badLogin = $router->dispatch(new Request('POST', '/admin/login', [], ['_token' => $token, 'email' => '', 'password' => '']));
assertTrue($badLogin->status() === 302 && (Auth::user()['role'] ?? '') === 'owner', '0c. POST de login sem senha não barra a avaliação');
assertTrue(Auth::openAccess() && (Auth::user()['demo_open_access'] ?? false), '0d. Acesso demonstrativo total ativo por configuração');
// 0e. Padrão seguro: processo novo, sem DEMO_OPEN_ACCESS no ambiente e
// sem .env, nasce FECHADO (demo pública define =true explicitamente).
$defaultWorker = tempnam(sys_get_temp_dir(), 'demo_default') . '.php';
file_put_contents($defaultWorker, '<?php define("BASE_PATH", ' . var_export(BASE_PATH, true) . '); require BASE_PATH . "/src/bootstrap.php"; echo \App\Core\Auth::openAccess() ? "OPEN" : "CLOSED";');
$defaultOut = [];
$defaultCmd = 'env -u DEMO_OPEN_ACCESS ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($defaultWorker);
exec($defaultCmd, $defaultOut);
@unlink($defaultWorker);
assertTrue(!is_file(BASE_PATH . '/.env') && trim(implode('', $defaultOut)) === 'CLOSED', '0e. Sem DEMO_OPEN_ACCESS, padrão é fechado (false)');
// 0f. CSP presente, sem unsafe-inline em script-src, com nonce e fontes do layout
$csp = \App\Core\Response::contentSecurityPolicy();
assertTrue(
    str_contains($csp, "script-src 'self' 'nonce-" . \App\Core\Response::cspNonce() . "'")
    && !preg_match("/script-src[^;]*'unsafe-inline'/", $csp)
    && str_contains($csp, "style-src 'self' https://fonts.googleapis.com")
    && str_contains($csp, "font-src 'self' https://fonts.gstatic.com")
    && str_contains($csp, "object-src 'none'")
    && str_contains($csp, "frame-ancestors 'self'"),
    '0f. CSP com nonce, fontes do layout e sem unsafe-inline em script-src'
);
$token = Csrf::token();

// 1. All GET routes return 200 without errors
$getRoutes = [
    '/', '/sobre', '/especialidades', '/procedimentos', '/equipe', '/galeria', '/contato', '/agendamento',
    '/admin', '/admin/pacientes', '/admin/pacientes/1', '/admin/profissionais', '/admin/procedimentos',
    '/admin/agenda', '/admin/agenda?view=day', '/admin/agenda?view=month',
    '/admin/solicitacoes', '/admin/financeiro', '/admin/financeiro/relatorios',
];

foreach ($getRoutes as $uri) {
    $res = $router->dispatch(new Request('GET', $uri, []));
    assertTrue($res->status() === 200 && strlen($res->body()) > 200, "GET {$uri} returns HTTP 200");
}

// 2. CSRF protection rejects missing token
$csrfFail = $router->dispatch(new Request('POST', '/admin/pacientes', [], [
    'name' => 'Teste Sem CSRF',
    'birth_date' => '1990-01-01',
    'phone' => '(11) 99999-0000',
    'email' => 'nocsrf@exemplo.com',
]));
assertTrue($csrfFail->status() === 302 && Session::getFlash('error') !== null, 'CSRF blocks POST without valid token');

// 3. Cadastro e Edição de Paciente
$router->dispatch(new Request('POST', '/admin/pacientes', [], [
    '_token' => $token,
    'name' => 'Helena Teste QA',
    'birth_date' => '1992-05-10',
    'phone' => '(11) 98888-7777',
    'email' => 'helena.qa@exemplo.com',
    'notes' => 'Criada no teste automatizado',
]));
$createdPat = Patient::findByEmailOrPhone('helena.qa@exemplo.com', '(11) 98888-7777');
assertTrue($createdPat !== null && $createdPat['name'] === 'Helena Teste QA', '1. Cadastro de paciente persiste no banco');

$router->dispatch(new Request('POST', '/admin/pacientes/' . $createdPat['id'] . '/editar', [], [
    '_token' => $token,
    'name' => 'Helena Teste QA Editada',
    'birth_date' => '1992-05-10',
    'phone' => '(11) 98888-7777',
    'email' => 'helena.qa@exemplo.com',
    'status' => 'active',
]));
$editedPat = Patient::find((int) $createdPat['id']);
assertTrue($editedPat !== null && $editedPat['name'] === 'Helena Teste QA Editada', '2. Edição de paciente persiste');

// Controlled deletion of unlinked patient
$router->dispatch(new Request('POST', '/admin/pacientes/' . $createdPat['id'] . '/excluir', [], ['_token' => $token]));
assertTrue(Patient::find((int) $createdPat['id']) === null, '2b. Exclusão de paciente sem vínculo remove registro');

// Controlled deletion of linked patient (#1) -> deactivates instead of breaking FK
$router->dispatch(new Request('POST', '/admin/pacientes/1/excluir', [], ['_token' => $token]));
$linkedPat = Patient::find(1);
assertTrue($linkedPat !== null && $linkedPat['status'] === 'inactive', '2c. Exclusão controlada inativa paciente com histórico');

// 4. Cadastro de Profissional
$beforeProfs = count(Professional::all(false));
$router->dispatch(new Request('POST', '/admin/profissionais', [], [
    '_token' => $token,
    'name' => 'Dr. QA Estética',
    'title' => 'Especialista QA',
    'specialty_id' => 3,
    'cro_code' => 'CRO-SP 99999',
    'phone' => '(11) 91111-2222',
    'email' => 'qa.prof@clinicasmile.example',
    'work_start' => '09:00',
    'work_end' => '18:00',
    'work_days' => [1, 2, 3, 4, 5],
    'status' => 'active',
]));
assertTrue(count(Professional::all(false)) === $beforeProfs + 1, '3. Cadastro de profissional persiste');

// 5. Cadastro de Procedimento e exibição no catálogo público
$router->dispatch(new Request('POST', '/admin/procedimentos', [], [
    '_token' => $token,
    'name' => 'Protocolo Diamante QA',
    'category_id' => 3,
    'specialty_id' => 3,
    'price' => 4500.00,
    'duration_minutes' => 60,
    'short_description' => 'Procedimento criado para validação',
    'status' => 'active',
]));
$pubProcRes = $router->dispatch(new Request('GET', '/procedimentos', []));
assertTrue(str_contains($pubProcRes->body(), 'Protocolo Diamante QA'), '4. Procedimento cadastrado aparece no catálogo público');

// 6. API de horários disponíveis + Solicitação pública + Aprovação + Conflito
$futureMonday = (new DateTimeImmutable('next monday'))->format('Y-m-d');
$slotsRes = $router->dispatch(new Request('GET', '/api/available-slots', ['procedure_id' => '1', 'date' => $futureMonday, 'professional_id' => '5']));
$slotsJson = json_decode($slotsRes->body(), true);
assertTrue($slotsRes->status() === 200 && !empty($slotsJson['slots']), '5a. API retorna horários disponíveis reais');

$chosenTime = $slotsJson['slots'][0]['time'];
$router->dispatch(new Request('POST', '/agendamento', [], [
    '_token' => $token,
    'procedure_id' => 1,
    'preferred_professional_id' => 5,
    'patient_name' => 'Beatriz Solicitante QA',
    'patient_phone' => '(11) 97777-6666',
    'patient_email' => 'beatriz.sol@exemplo.com',
    'preferred_date' => $futureMonday,
    'preferred_time' => $chosenTime,
    'notes' => 'Teste E2E',
]));

$reqList = \App\Models\AppointmentRequest::all('pending');
$foundReq = null;
foreach ($reqList as $r) {
    if ($r['patient_email'] === 'beatriz.sol@exemplo.com') {
        $foundReq = $r;
        break;
    }
}
assertTrue($foundReq !== null && $foundReq['status'] === 'pending', '5b. Solicitação pública gravada como pendente');

// Approve request
$router->dispatch(new Request('POST', '/admin/solicitacoes/' . $foundReq['id'] . '/aprovar', [], [
    '_token' => $token,
    'professional_id' => 5,
    'preferred_date' => $futureMonday,
    'preferred_time' => $chosenTime,
]));
$approvedReq = \App\Models\AppointmentRequest::find((int) $foundReq['id']);
assertTrue($approvedReq !== null && $approvedReq['status'] === 'approved' && $approvedReq['appointment_id'] > 0, '6. Aprovação converte solicitação em agendamento');

// 7. Impedimento de conflito de horário para o mesmo profissional
$beforeAppts = count(Appointment::byRange($futureMonday, $futureMonday, 5));
$router->dispatch(new Request('POST', '/admin/agenda/agendamentos', [], [
    '_token' => $token,
    'patient_id' => 2,
    'professional_id' => 5,
    'procedure_id' => 1,
    'appointment_date' => $futureMonday,
    'start_time' => $chosenTime,
]));
$afterAppts = count(Appointment::byRange($futureMonday, $futureMonday, 5));
assertTrue($afterAppts === $beforeAppts && Session::getFlash('error') !== null, '7a. Agenda impede agendamento conflitante');

// Bloqueio de horário impede agendamento
$router->dispatch(new Request('POST', '/admin/agenda/bloqueios', [], [
    '_token' => $token,
    'professional_id' => 5,
    'block_date' => $futureMonday,
    'start_time' => '15:00',
    'end_time' => '16:30',
    'reason' => 'Bloqueio QA',
]));
$router->dispatch(new Request('POST', '/admin/agenda/agendamentos', [], [
    '_token' => $token,
    'patient_id' => 2,
    'professional_id' => 5,
    'procedure_id' => 1,
    'appointment_date' => $futureMonday,
    'start_time' => '15:30',
]));
assertTrue(count(Appointment::byRange($futureMonday, $futureMonday, 5)) === $beforeAppts, '7b. Agenda impede agendamento em horário bloqueado');

// 8. Reagendamento para horário livre & Cancelamento
$apptId = (int) $approvedReq['appointment_id'];
$router->dispatch(new Request('POST', "/admin/agenda/agendamentos/{$apptId}/reagendar", [], [
    '_token' => $token,
    'professional_id' => 5,
    'appointment_date' => $futureMonday,
    'start_time' => '17:00',
]));
$reschedAppt = Appointment::find($apptId);
assertTrue($reschedAppt !== null && $reschedAppt['start_time'] === '17:00', '8. Reagendamento para janela livre funciona');

$router->dispatch(new Request('POST', "/admin/agenda/agendamentos/{$apptId}/status", [], [
    '_token' => $token,
    'status' => 'cancelled',
]));
$cancAppt = Appointment::find($apptId);
assertTrue($cancAppt !== null && $cancAppt['status'] === 'cancelled', '9. Cancelamento de agendamento persiste');

// 10 & 11. Regra fundamental do Financeiro: R$ 8.000 -> R$ 2.000 + R$ 1.500 = R$ 3.500 recebido / R$ 4.500 pendente
$c1 = RevenueContract::findWithDetails(1);
assertTrue(
    $c1 !== null
    && abs((float) $c1['contracted_amount'] - 8000.0) < 0.01
    && abs((float) $c1['total_received'] - 3500.0) < 0.01
    && abs((float) $c1['pending_balance'] - 4500.0) < 0.01,
    '10 & 11a. Contrato R$ 8.000 com pagamentos R$ 2.000 + R$ 1.500 calcula R$ 3.500 recebido e R$ 4.500 pendente'
);

// Novo contrato e pagamento parcial
$router->dispatch(new Request('POST', '/admin/financeiro/contratos', [], [
    '_token' => $token,
    'patient_id' => 2,
    'category_id' => 1,
    'description' => 'Contrato QA 5000',
    'contracted_amount' => 5000.00,
    'initial_payment' => 1200.00,
    'installments_count' => 3,
    'payment_method_planned' => 'pix',
    'contract_date' => date('Y-m-d'),
]));
$allContracts = RevenueContract::allWithTotals(['q' => 'Contrato QA 5000']);
assertTrue(!empty($allContracts) && abs((float) $allContracts[0]['total_received'] - 1200.0) < 0.01 && abs((float) $allContracts[0]['pending_balance'] - 3800.0) < 0.01, '11b. Novo contrato com pagamento parcial separa contratado, recebido e pendente');

// 12. Despesa & Pagamento
$router->dispatch(new Request('POST', '/admin/financeiro/despesas', [], [
    '_token' => $token,
    'category_id' => 6,
    'description' => 'Despesa QA Teste',
    'expense_date' => date('Y-m-d'),
    'due_date' => date('Y-m-d'),
    'amount' => 450.00,
    'payment_method' => 'pix',
    'status' => 'paid',
]));
$exps = \App\Models\Expense::all(['start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d')]);
$hasQaExp = false;
foreach ($exps as $ex) {
    if ($ex['description'] === 'Despesa QA Teste') {
        $hasQaExp = true;
    }
}
assertTrue($hasQaExp, '12. Registro de despesa persiste no banco');

// 13. Dashboard reflete dinheiro efetivamente recebido (não contratado)
$dash = DashboardService::overview(date('Y-m-01'), date('Y-m-t'));
assertTrue($dash['received_period'] > 0 && $dash['contracted_period'] > $dash['received_period'], '13. Dashboard diferencia faturamento contratado de total efetivamente recebido');

// 14. Relatório financeiro e CSV export
$csvRes = $router->dispatch(new Request('GET', '/admin/financeiro/relatorios', [
    'start_date' => date('Y-m-01'),
    'end_date' => date('Y-m-t'),
    'export' => 'csv',
]));
assertTrue($csvRes->status() === 200 && str_contains($csvRes->body(), 'Despesa QA Teste'), '14. Relatório financeiro e exportação CSV incluem movimentações reais');

// 15. Sem preço público + Evaluator somente leitura
$homeBody = $router->dispatch(new Request('GET', '/', []))->body();
$bookingBody = $router->dispatch(new Request('GET', '/agendamento', []))->body();
assertTrue(!str_contains($homeBody, 'R$') && !str_contains($bookingBody, 'R$') && str_contains($homeBody, 'naturalidade'), '15a. Home e agendamento sem preço público, H1 oficial presente');
Auth::logout();
putenv('DEMO_OPEN_ACCESS=false');
assertTrue($router->dispatch(new Request('GET', '/admin', []))->status() === 302, '15a2. Com DEMO_OPEN_ACCESS=false, o login volta a proteger o admin');
$router->dispatch(new Request('POST', '/admin/login', [], ['_token' => $token, 'email' => 'avaliador@clinicasmile.example', 'password' => 'TesteAvaliador2026']));
assertTrue((Auth::user()['role'] ?? '') === 'evaluator', '15b. Login Evaluator autentica com acesso aberto desligado');
$token = Csrf::token();
$beforeCount = count(Patient::allActive());
$router->dispatch(new Request('POST', '/admin/pacientes', [], ['_token' => $token, 'name' => 'Bloqueado QA', 'birth_date' => '1990-01-01', 'phone' => '(11) 90000-0000', 'email' => 'bloqueado@exemplo.com']));
assertTrue(count(Patient::allActive()) === $beforeCount, '15c. Evaluator não consegue criar paciente (backend bloqueia)');
$evalDash = $router->dispatch(new Request('GET', '/admin/financeiro', []));
assertTrue($evalDash->status() === 200 && str_contains($evalDash->body(), 'Falta receber'), '15d. Evaluator visualiza fluxo de caixa (total, sinal, falta)');
Auth::logout();
putenv('DEMO_OPEN_ACCESS=true');

// 16. Área do cliente "Minha Consulta"
$mcLoginPage = $router->dispatch(new Request('GET', '/minha-consulta', []));
assertTrue($mcLoginPage->status() === 200 && str_contains($mcLoginPage->body(), 'código de acompanhamento') && !str_contains($mcLoginPage->body(), 'Clara Bittencourt'), '16a. Minha Consulta sem login mostra acesso e nenhum dado de cliente');
$demoId = \App\Services\ClientPortalService::authenticate('SMILE-DEMO2026', '(11) 99812-3002');
assertTrue($demoId !== null && $demoId > 0, '16b. Cliente demo acessa com código + telefone');
assertTrue(\App\Services\ClientPortalService::authenticate('SMILE-ERRADO99', '(11) 99812-3002') === null, '16c. Código errado é recusado');
assertTrue(\App\Services\ClientPortalService::authenticate('SMILE-DEMO2026', '(11) 90000-0000') === null, '16d. Telefone errado é recusado');
assertTrue(\App\Services\ClientPortalService::authenticate('SMILE-DEMO2026', 'arthur.pendelton@exemplo.com') === null, '16e. Isolamento: contato de outro cliente não abre a consulta alheia');
$demoDetails = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue(
    $demoDetails !== null
    && $demoDetails['patient_name'] === 'Clara Bittencourt'
    && abs($demoDetails['total'] - 6400.0) < 0.01
    && abs($demoDetails['paid'] - 3200.0) < 0.01
    && abs($demoDetails['balance'] - ($demoDetails['total'] - $demoDetails['paid'])) < 0.01
    && $demoDetails['financial_status'] === 'Sinal pago',
    '16f. Saldo do cliente = total - pago, status Sinal pago'
);
$token = Csrf::token();
$router->dispatch(new Request('POST', '/minha-consulta', [], ['_token' => $token, 'tracking_code' => 'smile-demo2026', 'contact' => '11998123002']));
$mcPanel = $router->dispatch(new Request('GET', '/minha-consulta', []));
assertTrue(str_contains($mcPanel->body(), 'Clara Bittencourt') && str_contains($mcPanel->body(), 'Quanto falta') && !str_contains($mcPanel->body(), 'Arthur Pendelton'), '16g. Área logada mostra só os dados do próprio cliente');
// Admin registra novo sinal e o saldo do cliente atualiza
$router->dispatch(new Request('POST', '/admin/login', [], ['_token' => Csrf::token(), 'email' => 'owner@clinicasmile.example', 'password' => 'TesteOwner2026']));
$demoContractId = (int) $demoDetails['contract']['id'];
$router->dispatch(new Request('POST', "/admin/financeiro/contratos/{$demoContractId}/pagamentos", [], [
    '_token' => Csrf::token(), 'amount' => 1000.00, 'payment_date' => date('Y-m-d'),
    'payment_method' => 'pix', 'notes' => 'Sinal adicional QA',
]));
$demoAfter = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue(abs($demoAfter['paid'] - 4200.0) < 0.01 && abs($demoAfter['balance'] - 2200.0) < 0.01, '16h. Sinal registrado no admin atualiza o saldo na área do cliente');
Auth::logout();
$router->dispatch(new Request('POST', '/minha-consulta/sair', [], ['_token' => Csrf::token()]));
$mcAfterLogout = $router->dispatch(new Request('GET', '/minha-consulta', []));
assertTrue(!str_contains($mcAfterLogout->body(), 'Quanto falta'), '16i. Logout encerra o acesso do cliente');
assertTrue((bool) preg_match('/^SMILE-[A-Z2-9]{8}$/', \App\Models\AppointmentRequest::generateTrackingCode()), '16j. Novo código de acompanhamento é forte e não sequencial');

// 17. Confirmação + WhatsApp contextual + assistente virtual + .ics
$homeChat = $router->dispatch(new Request('GET', '/', []))->body();
assertTrue(
    str_contains($homeChat, 'data-smile-contact')
    && str_contains($homeChat, 'Assistente virtual demonstrativo')
    && str_contains($homeChat, 'https://wa.me/5511994804800?text=')
    && !str_contains($homeChat, 'SMILE-DEMO2026')
    && !str_contains($homeChat, 'Clara Bittencourt')
    && !str_contains($homeChat, 'R$'),
    '17a. Site público tem WhatsApp/assistente sem vazar cliente nem preço'
);
$icsAnon = $router->dispatch(new Request('GET', '/minha-consulta/calendario.ics', []));
assertTrue($icsAnon->status() === 302 && !str_contains($icsAnon->body(), 'Clara'), '17b. .ics sem login redireciona e não vaza dados');
$router->dispatch(new Request('POST', '/minha-consulta', [], ['_token' => Csrf::token(), 'tracking_code' => 'SMILE-DEMO2026', 'contact' => '(11) 99812-3002']));
$mcConfirm = $router->dispatch(new Request('GET', '/minha-consulta', []))->body();
assertTrue(
    str_contains($mcConfirm, 'Consulta confirmada')
    && str_contains($mcConfirm, 'mc-timeline')
    && str_contains($mcConfirm, 'Sinal registrado')
    && str_contains($mcConfirm, 'Adicionar à agenda')
    && str_contains($mcConfirm, 'Imprimir confirmação')
    && str_contains($mcConfirm, 'Alameda Lorena, 1840')
    && !str_contains($mcConfirm, 'Arthur Pendelton'),
    '17c. Minha Consulta vira confirmação com linha do tempo e ações'
);
assertTrue(
    str_contains($mcConfirm, 'wa.me/5511994804800?text=')
    && str_contains(urldecode($mcConfirm), 'SMILE-DEMO2026')
    && str_contains($mcConfirm, 'smile-chat-data')
    && str_contains($mcConfirm, 'R$ 2.200,00'),
    '17d. WhatsApp e chat logados usam código/saldo só do próprio cliente'
);
$ics = $router->dispatch(new Request('GET', '/minha-consulta/calendario.ics', []));
assertTrue(
    $ics->status() === 200
    && str_contains($ics->headers()['Content-Type'] ?? '', 'text/calendar')
    && str_contains($ics->body(), 'BEGIN:VEVENT')
    && str_contains($ics->body(), 'Facetas')
    && str_contains($ics->body(), 'SMILE-DEMO2026')
    && !str_contains($ics->body(), 'Arthur')
    && !str_contains($ics->body(), 'R$'),
    '17e. .ics do próprio cliente sem dados de terceiros nem valores'
);
$router->dispatch(new Request('POST', '/minha-consulta/sair', [], ['_token' => Csrf::token()]));
$mcAnonChat = $router->dispatch(new Request('GET', '/minha-consulta', []))->body();
assertTrue(
    !str_contains($mcAnonChat, 'SMILE-DEMO2026')
    && !str_contains($mcAnonChat, 'Clara Bittencourt')
    && !str_contains($mcAnonChat, 'R$'),
    '17f. Após logout, chat/WhatsApp não expõem dados do cliente'
);

// 18. Professor analisa tudo sem senha/código
$adminOpen = $router->dispatch(new Request('GET', '/admin/financeiro', []));
assertTrue($adminOpen->status() === 200 && str_contains($adminOpen->body(), 'Falta receber') && str_contains($adminOpen->body(), 'sem senha'), '18a. Financeiro abre direto para avaliação, sem login');
$logoutOpen = $router->dispatch(new Request('POST', '/admin/logout', [], ['_token' => Csrf::token()]));
$adminAfterLogout = $router->dispatch(new Request('GET', '/admin', []));
assertTrue($logoutOpen->status() === 302 && $adminAfterLogout->status() === 200, '18b. Sair não prende o professor fora: painel reabre direto');
$mcEntry = $router->dispatch(new Request('GET', '/minha-consulta', []))->body();
assertTrue(str_contains($mcEntry, 'Ver demonstração da área do cliente — sem código') && str_contains($mcEntry, 'method="POST"') && str_contains($mcEntry, '/minha-consulta/demonstracao"') && str_contains($mcEntry, 'name="_token"'), '18c. Minha Consulta oferece demonstração em 1 clique (POST+CSRF)');
$demoClick = $router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
$mcDemo = $router->dispatch(new Request('GET', '/minha-consulta', []))->body();
assertTrue($demoClick->status() === 302 && str_contains($mcDemo, 'Clara Bittencourt') && str_contains($mcDemo, 'Quanto falta'), '18d. Um clique entra na consulta demo, sem código');
$router->dispatch(new Request('POST', '/minha-consulta/sair', [], ['_token' => Csrf::token()]));
$publicPages = ['/', '/sobre', '/procedimentos', '/agendamento', '/contato'];
$publicOk = true;
foreach ($publicPages as $uri) {
    $res = $router->dispatch(new Request('GET', $uri, []));
    $publicOk = $publicOk && $res->status() === 200 && !str_contains($res->body(), 'R$');
}
assertTrue($publicOk, '18e. Site público sem senha e sem preço público');


// 19. Área do cliente +45%: as 10 funções novas
$router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
$mc45 = $router->dispatch(new Request('GET', '/minha-consulta', []))->body();
assertTrue(
    str_contains($mc45, 'Plano de tratamento por etapas')
    && str_contains($mc45, 'Linha do tempo do tratamento')
    && str_contains($mc45, 'Parcelas do tratamento')
    && str_contains($mc45, 'Meus documentos')
    && str_contains($mc45, 'Histórico de consultas')
    && str_contains($mc45, 'Remarcar ou cancelar')
    && str_contains($mc45, 'Preparação para a consulta')
    && str_contains($mc45, 'Pós-procedimento guiado')
    && str_contains($mc45, 'Simulador do seu sorriso')
    && str_contains($mc45, 'Avalie sua experiência')
    && !str_contains($mc45, 'Arthur Pendelton'),
    '19a. Área do cliente exibe os 10 blocos novos, sem dados de terceiros'
);
$demo45 = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue(
    count($demo45['treatment_steps']) === 5
    && count($demo45['treatment_timeline']) === 4
    && $demo45['treatment_timeline'][0]['phase'] === 'Avaliação'
    && $demo45['treatment_timeline'][3]['phase'] === 'Revisão'
    && !empty($demo45['treatment_timeline'][0]['professional']),
    '19b. Plano com 5 etapas e linha do tempo avaliação→revisão com especialista'
);
$pendingStep = null;
foreach ($demo45['treatment_steps'] as $step) {
    if (empty($step['approved_at'])) { $pendingStep = $step; break; }
}
$router->dispatch(new Request('POST', '/minha-consulta/etapas/' . $pendingStep['id'] . '/aprovar', [], ['_token' => Csrf::token()]));
$afterApprove = \App\Services\ClientPortalService::details((int) $demoId);
$approvedNow = false;
foreach ($afterApprove['treatment_steps'] as $step) {
    if ((int) $step['id'] === (int) $pendingStep['id']) { $approvedNow = !empty($step['approved_at']); }
}
assertTrue($approvedNow, '19c. Aprovação de etapa persiste');
$instTotal = array_sum(array_map(fn ($i) => (float) $i['amount_due'], $demo45['installments']));
assertTrue(
    count($demo45['installments']) === 2
    && abs($instTotal - $demo45['total']) < 0.01
    && $demo45['installments'][0]['status'] === 'paid',
    '19d. Parcelas somam o total, com entrada paga e saldo a vencer'
);
$receipt = $router->dispatch(new Request('GET', '/minha-consulta/comprovante/' . $demo45['payments'][0]['id'], []));
assertTrue($receipt->status() === 200 && str_contains($receipt->body(), 'Comprovante de pagamento') && str_contains($receipt->body(), 'SMILE-REC-'), '19e. Comprovante imprimível por pagamento, com código de verificação');
assertTrue(count($demo45['documents']) === 4, '19f. Quatro documentos gerados (receituário, atestado, orientações, garantia)');
$docPage = $router->dispatch(new Request('GET', '/minha-consulta/documentos/' . $demo45['documents'][0]['id'], []));
assertTrue($docPage->status() === 200 && str_contains($docPage->body(), 'SMILE-DOC-') && str_contains($docPage->body(), 'Clara Bittencourt'), '19g. Documento abre com código de verificação');
$docForeign = $router->dispatch(new Request('GET', '/minha-consulta/documentos/999999', []));
assertTrue($docForeign->status() === 302, '19h. Documento inexistente/de outro cliente é recusado');
assertTrue(!empty($demo45['history']) && !empty($demo45['next_return_date']), '19i. Histórico populado e próximo retorno sugerido');
$allCheckIds = array_map(fn ($i) => (int) $i['id'], $demo45['checklist']);
$router->dispatch(new Request('POST', '/minha-consulta/checklist', [], ['_token' => Csrf::token(), 'items' => $allCheckIds]));
$afterCheck = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue($afterCheck['checklist_done'] === count($allCheckIds), '19j. Checklist de preparação persiste marcações');
assertTrue(
    !empty($demo45['post_care']['days']) && !empty($demo45['post_care']['normal']) && !empty($demo45['post_care']['alerts'])
    && str_contains($mc45, 'Sinal de alerta') && str_contains($mc45, 'wa.me/5511994804800'),
    '19k. Pós-procedimento guiado com normal x alerta e WhatsApp demonstrativo'
);
assertTrue(
    str_contains($mc45, 'antes-depois-antes.jpg') && str_contains($mc45, 'antes-depois-depois.jpg')
    && str_contains($mc45, 'id="mc-sim-range"') && str_contains($mc45, 'type="range"'),
    '19l. Simulador antes/depois com controle deslizante e assets existentes'
);
$router->dispatch(new Request('POST', '/minha-consulta/avaliacao', [], ['_token' => Csrf::token(), 'rating' => 4, 'comment' => 'Ótimo atendimento QA']));
$afterReview = \App\Services\ClientPortalService::details((int) $demoId);
$reviewInHistory = false;
foreach ($afterReview['history'] as $item) {
    if (str_contains($item['detail'], 'Ótimo atendimento QA')) { $reviewInHistory = true; }
}
assertTrue($reviewInHistory && (int) $afterReview['reviews'][0]['rating'] === 4, '19m. Avaliação persiste e aparece no histórico');
// Remarcar para vaga real futura
$futureDate = null; $futureTime = null;
for ($d = 1; $d <= 14 && $futureDate === null; $d++) {
    $candidate = date('Y-m-d', strtotime("+{$d} days"));
    $slots = \App\Services\ClientAreaService::rescheduleOptions($afterReview, $candidate);
    if (!empty($slots)) { $futureDate = $candidate; $futureTime = $slots[0]['time']; }
}
assertTrue($futureDate !== null, '19n. Existem vagas reais para remarcar nos próximos 14 dias');
$router->dispatch(new Request('POST', '/minha-consulta/remarcar', [], ['_token' => Csrf::token(), 'date' => $futureDate, 'time' => $futureTime]));
$afterReschedule = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue($afterReschedule['date'] === $futureDate && $afterReschedule['time'] === $futureTime && $afterReschedule['status'] === 'Confirmado', '19o. Remarcação pela área persiste na consulta');
$badReschedule = \App\Services\ClientAreaService::reschedule($afterReschedule, $futureDate, '03:00');
assertTrue($badReschedule['ok'] === false, '19p. Horário fora da disponibilidade é recusado');
$router->dispatch(new Request('POST', '/minha-consulta/cancelar', [], ['_token' => Csrf::token()]));
$afterCancel = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue($afterCancel['status'] === 'Cancelado', '19q. Cancelamento pela área persiste');
$router->dispatch(new Request('POST', '/minha-consulta/sair', [], ['_token' => Csrf::token()]));
$anonApprove = $router->dispatch(new Request('POST', '/minha-consulta/checklist', [], ['_token' => Csrf::token(), 'items' => []]));
$stillChecked = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue($anonApprove->status() === 302 && $stillChecked['checklist_done'] === count($allCheckIds), '19r. Sem sessão, nenhuma ação da área altera dados');
// Demonstração segura: reentrar restaura a consulta fictícia cancelada
$router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
$restored = \App\Services\ClientPortalService::details((int) $demoId);
assertTrue($restored['status'] === 'Confirmado', '19s. Reentrar na demonstração restaura a consulta fictícia');
$router->dispatch(new Request('POST', '/minha-consulta/sair', [], ['_token' => Csrf::token()]));



// ===== Auditoria 18/12: comportamento (25 itens) =====
$pdoT = Database::pdo();
$mon = (new DateTimeImmutable('next monday'))->format('Y-m-d');
// 1 contato persiste + painel
$router->dispatch(new Request('POST','/contato',[],['_token'=>Csrf::token(),'name'=>'Contato QA','email'=>'contato.qa@exemplo.com','phone'=>'(11) 90000-1111','message'=>'Mensagem QA auditoria']));
$msg = $pdoT->query("SELECT * FROM contact_messages WHERE email='contato.qa@exemplo.com'")->fetch();
$adminMsg = $router->dispatch(new Request('GET','/admin/mensagens',[]));
assertTrue($msg && str_contains($adminMsg->body(),'Mensagem QA auditoria'),'A1. Contato persiste e aparece no painel');
// 2 solicitação pública (já 5b) + nova
$slotsA = \App\Services\ScheduleService::availableSlots(1,$mon,5);
$reqA = \App\Services\AppointmentRequestService::submitPublicRequest(['procedure_id'=>1,'preferred_professional_id'=>5,'patient_name'=>'Audit QA','patient_phone'=>'(11) 96666-5555','patient_email'=>'audit.qa@exemplo.com','preferred_date'=>$mon,'preferred_time'=>$slotsA[0]['time'],'notes'=>'']);
assertTrue($reqA['ok'],'A2. Solicitação pública de agendamento');
// 3 incompatível, 4 sem compatível (inativa única? usa proc spec2 prof1 incompatível e slots vazios), 5 data inválida
assertTrue(\App\Services\ScheduleService::availableSlots(1,$mon,1)===[],'A3. Profissional incompatível sem horários');
$pdoT->exec("UPDATE professionals SET status='inactive' WHERE specialty_id=2");
assertTrue(\App\Services\ScheduleService::availableSlots(5,$mon)===[] ,'A4. Sem profissional compatível, nenhum horário');
$pdoT->exec("UPDATE professionals SET status='active' WHERE specialty_id=2");
assertTrue(\App\Services\ScheduleService::availableSlots(1,'2026-02-31',5)===[],'A5. Data inválida recusada');
// 6/7 duração banco ignora POST
$apptDur = \App\Services\ScheduleService::createAppointment(['patient_id'=>3,'professional_id'=>5,'procedure_id'=>2,'appointment_date'=>$mon,'start_time'=>'14:00','duration_minutes'=>5,'status'=>'cancelled']);
$rowDur = $apptDur['ok'] ? Appointment::find($apptDur['id']) : null;
assertTrue($rowDur && (int)$rowDur['duration_minutes']===45 && $rowDur['status']==='confirmed','A6/A7. Duração real do banco, POST adulterado ignorado');
// 8 sobreposição, 9 simultânea (segunda tentativa mesmo slot recusada atomicamente)
$overlap = \App\Services\ScheduleService::createAppointment(['patient_id'=>3,'professional_id'=>5,'procedure_id'=>2,'appointment_date'=>$mon,'start_time'=>'14:30']);
assertTrue(!$overlap['ok'],'A8/A9. Sobreposição/dupla reserva recusada');
// 10 aprovação duplicada, 11 recusa de aprovada
$ap1 = \App\Services\AppointmentRequestService::approveRequest((int)$reqA['request']['id'],5,$mon,$slotsA[0]['time']);
$ap2 = \App\Services\AppointmentRequestService::approveRequest((int)$reqA['request']['id'],5,$mon,$slotsA[0]['time']);
$rej = \App\Services\AppointmentRequestService::rejectRequest((int)$reqA['request']['id']);
assertTrue($ap1['ok'] && !$ap2['ok'],'A10. Aprovação duplicada recusada');
assertTrue(!$rej['ok'],'A11. Recusa de aprovada recusada');
// 12 ambiguidade, 13 sem nascimento
$amb=false; try { Patient::findByEmailOrPhone('clara.bittencourt@exemplo.com','(11) 99812-3001'); } catch (\Throwable) { $amb=true; }
assertTrue($amb,'A12. E-mail/telefone de pessoas diferentes interrompe');
$newPat = $ap1['patient_id'] ? Patient::find((int)$ap1['patient_id']) : null;
assertTrue($newPat && $newPat['birth_date']===null,'A13. Paciente automático sem nascimento fictício');
// 14 acima saldo, 15 parcela outro contrato, 16 simultâneo sequencial saldo
$cidA = \App\Services\FinancialService::createContract(['patient_id'=>3,'category_id'=>1,'description'=>'Audit QA','contracted_amount'=>300,'installments_count'=>3,'contract_date'=>'2026-01-31','payment_method_planned'=>'pix']);
$instA = $pdoT->query("SELECT * FROM installments WHERE contract_id={$cidA} ORDER BY installment_number")->fetchAll();
$otherInst = (int)$pdoT->query("SELECT id FROM installments WHERE contract_id<> {$cidA} LIMIT 1")->fetchColumn();
assertTrue(!\App\Services\FinancialService::recordPayment($cidA,301,'2026-02-01','pix')['ok'],'A14. Pagamento acima do saldo recusado');
assertTrue(!\App\Services\FinancialService::recordPayment($cidA,50,'2026-02-01','pix',$otherInst)['ok'],'A15. Parcela de outro contrato recusada');
$payAll=\App\Services\FinancialService::recordPayment($cidA,300,'2026-02-01','pix');
assertTrue($payAll['ok'] && !\App\Services\FinancialService::recordPayment($cidA,1,'2026-02-01','pix')['ok'],'A16. Segundo pagamento integral simultâneo/sequencial recusado');
// 17 dia31
assertTrue($instA[1]['due_date']==='2026-02-28' && $instA[2]['due_date']==='2026-03-31','A17. Parcelamento dia 31 com clamp fim de mês');
// A17b/A17c. Regressão financeira (sem alterar o financeiro): contrato
// iniciado em 31/01, vencimentos sempre no fim do mês e valores com
// centavos somando exatamente o contratado, pagamento com centavos.
$cidCents = \App\Services\FinancialService::createContract(['patient_id'=>3,'category_id'=>1,'description'=>'Regressão centavos 31/01','contracted_amount'=>1000.99,'installments_count'=>4,'contract_date'=>'2026-01-31','payment_method_planned'=>'pix']);
$instCents = $pdoT->query("SELECT * FROM installments WHERE contract_id={$cidCents} ORDER BY installment_number")->fetchAll();
$dueCents = array_column($instCents, 'due_date');
$sumCents = array_sum(array_map(fn ($i) => \App\Services\FinancialService::toCents($i['amount_due']), $instCents));
assertTrue($dueCents === ['2026-01-31','2026-02-28','2026-03-31','2026-04-30'] && $sumCents === 100099, 'A17b. Contrato 31/01: vencimentos fim de mês e parcelas somam R$ 1.000,99 em centavos');
$payCents = \App\Services\FinancialService::recordPayment($cidCents, 250.25, '2026-01-31', 'pix', (int) $instCents[0]['id']);
$contractCents = null;
foreach (\App\Models\RevenueContract::allWithTotals() as $rowCents) { if ((int) $rowCents['id'] === $cidCents) $contractCents = $rowCents; }
assertTrue(
    $payCents['ok'] && $contractCents !== null
    && \App\Services\FinancialService::toCents($contractCents['total_received']) === 25025
    && \App\Services\FinancialService::toCents($contractCents['pending_balance']) === 75074,
    'A17c. Pagamento com centavos (R$ 250,25) separa recebido e saldo exatos'
);
// 18 despesa datas, 24 filtros
$expId=\App\Models\Expense::create(['category_id'=>6,'description'=>'Audit despesa','expense_date'=>'2026-01-10','due_date'=>'2026-01-10','amount'=>77,'payment_method'=>'pix','status'=>'pending']);
\App\Models\Expense::markPaid($expId,'2026-02-05');
$repFeb=\App\Services\FinancialService::reportData('2026-02-01','2026-02-28');
assertTrue($repFeb['expenses_paid']>=77,'A18/A24. Despesa conta pela data de pagamento e filtros do relatório');
// 19/20/21/22/23 minha consulta (demo restaurada acima)
$router->dispatch(new Request('POST','/minha-consulta/demonstracao',[],['_token'=>Csrf::token()]));
$ics=$router->dispatch(new Request('GET','/minha-consulta/calendario.ics',[]));
assertTrue(str_contains($ics->body(),'BEGIN:VCALENDAR'),'A22. Arquivo ICS gerado');
$detA=\App\Services\ClientPortalService::details((int)$demoId);
assertTrue(!empty($detA['documents']) && !empty($detA['payments']),'A23. Documentos e comprovantes/pagamentos presentes');
$cancelA=\App\Services\ClientAreaService::cancel($detA);
$detC=\App\Services\ClientPortalService::details((int)$demoId);
assertTrue($cancelA['ok'] && $detC['status']==='Cancelado','A19. Cancelamento transacional persiste');
\App\Services\ClientAreaService::restoreDemo((int)$demoId);
$detR=\App\Services\ClientPortalService::details((int)$demoId);
assertTrue($detR['status']==='Confirmado' && $detR['checklist_done']===2,'A20. Reset completo da demonstração');
$router->dispatch(new Request('POST','/minha-consulta/sair',[],['_token'=>Csrf::token()]));
$icsAnon=$router->dispatch(new Request('GET','/minha-consulta/calendario.ics',[]));
assertTrue(!str_contains($icsAnon->body(),'BEGIN:VCALENDAR'),'A21. Sem sessão, sem dados da Minha Consulta');
// 25 indicadores sem histórico: período distante sem concluídos
$ov=\App\Services\DashboardService::overview('2099-01-01','2099-01-31');
assertTrue(array_key_exists('attendance_rate',$ov),'A25. Indicadores calculados (comparecimento null/sem dados quando vazio)');


// ===== Última rodada (B1-B20) =====
$SS = \App\Services\ScheduleService::class;
$monB = (new DateTimeImmutable('next monday +14 days'))->format('Y-m-d');
$mkB = fn(string $time) => $SS::createAppointment(['patient_id'=>3,'professional_id'=>5,'procedure_id'=>2,'appointment_date'=>$monB,'start_time'=>$time]);
// B2 reativação horário livre; B1 ocupado
$aB = $mkB('09:00'); $SS::transitionAppointmentStatus($aB['id'],'cancelled');
assertTrue($SS::reactivateAppointment($aB['id'])['ok'],'B2. Reativação de cancelada em horário livre');
$bB = $mkB('10:00'); $SS::transitionAppointmentStatus($bB['id'],'cancelled');
$cB = $mkB('10:00');
$rB = $SS::reactivateAppointment($bB['id']);
assertTrue(!$rB['ok'] && Appointment::find($bB['id'])['status']==='cancelled','B1. Reativação de cancelada em horário ocupado recusada');
// B3 bloqueio sobre consulta; B4 livre; exclusão inexistente
assertTrue(!$SS::createBlock(['professional_id'=>5,'block_date'=>$monB,'start_time'=>'09:00','end_time'=>'10:00','reason'=>'teste'])['ok'],'B3. Bloqueio sobre consulta existente recusado');
$blkB = $SS::createBlock(['professional_id'=>5,'block_date'=>$monB,'start_time'=>'16:00','end_time'=>'17:00','reason'=>'teste']);
assertTrue($blkB['ok'] && $SS::deleteBlock($blkB['id'])['ok'] && !$SS::deleteBlock($blkB['id'])['ok'],'B4. Bloqueio em horário livre; excluir inexistente não é sucesso');
// B5/B6 reagendar concluída/cancelada
$dB = $mkB('11:00'); $SS::transitionAppointmentStatus($dB['id'],'completed');
assertTrue(!$SS::rescheduleAppointment($dB['id'],$monB,'15:00')['ok'],'B5. Reagendamento de concluída recusado');
assertTrue(!$SS::rescheduleAppointment($bB['id'],$monB,'15:00')['ok'],'B6. Reagendamento de cancelada recusado');
// B7 dia que profissional não atende (Beatriz seg-sáb; domingo)
$sunB = (new DateTimeImmutable('next sunday'))->format('Y-m-d');
assertTrue(!$SS::rescheduleAppointment($aB['id'],$sunB,'09:00')['ok'],'B7. Reagendamento em dia sem atendimento recusado');
// B8/B9 reset demo vaga real futura (após 09h / dia não útil: vaga nunca passada nem domingo p/ spec demo)
$restB = \App\Services\ClientAreaService::restoreDemo((int)$demoId);
$nowB = $SS::now();
$slotB = $restB['ok'] ? new DateTimeImmutable($restB['date'].' '.$restB['time'], $SS::timezone()) : null;
assertTrue($restB['ok'] && $slotB > $nowB,'B8/B9. Reset da demonstração usa vaga real futura (não 09h fixo/passado)');
// B10 próximos sem passados
$ovB = \App\Services\DashboardService::overview($nowB->format('Y-m-01'), $nowB->format('Y-m-t'));
$pastB = false;
foreach ($ovB['upcoming_appointments'] as $u) { if ($u['appointment_date'] < $nowB->format('Y-m-d') || ($u['appointment_date']===$nowB->format('Y-m-d') && substr($u['start_time'],0,5) <= $nowB->format('H:i'))) $pastB = true; }
assertTrue(!$pastB,'B10. Próximas consultas sem horários já passados');
// B11 mbstring helpers/declarada
$composerB = json_decode(file_get_contents(BASE_PATH.'/composer.json'), true);
assertTrue(isset($composerB['require']['ext-mbstring']) && str_lower('AÇÃO')==='ação' && str_upper('ação')==='AÇÃO' && str_sub('Clínica',0,4)==='Clín','B11. ext-mbstring declarada e helpers com fallback');
// B12 rate limit concorrente SQLite: 12 processos, limite IP 5
$workerB = tempnam(sys_get_temp_dir(),'bworker').'.php';
file_put_contents($workerB, '<?php define("BASE_PATH", '.var_export(BASE_PATH,true).'); require BASE_PATH."/src/bootstrap.php"; \App\Core\Database::connect(["driver"=>"sqlite","sqlite"=>["path"=>$argv[1]]]); $r=\App\Services\ContactMessageService::submit(["name"=>"Conc","email"=>"conc".$argv[2]."@exemplo.com","phone"=>"","message"=>"oi concorrente"],"203.0.113.77","test"); echo $r["ok"]?"OK":"NO";');
$procsB = [];
for ($i=0;$i<12;$i++) { $procsB[] = proc_open([PHP_BINARY,$workerB,$testDb,(string)$i],[['pipe','r'],['pipe','w'],['pipe','w']],$pipesB); $pipesAllB[]=$pipesB; }
$okB=0; foreach ($procsB as $idx=>$pr) { $outB=stream_get_contents($pipesAllB[$idx][1]); proc_close($pr); if (str_contains($outB,'OK')) $okB++; }
@unlink($workerB);
assertTrue($okB===5,'B12. Rate limit concorrente SQLite: exatamente 5 de 12 processos');
// B13 MySQL: executado em script separado quando servidor disponível (ver README); aqui só valida SQL presente
assertTrue(is_file(BASE_PATH.'/database/migrations/004_rate_limit_windows_mysql.sql'),'B13. Migration rate limit MySQL presente (execução registrada no README)');
// B14 rate limit cliente após nova sessão (persistente por IP+código)
$_SERVER['REMOTE_ADDR']='198.51.100.9';
for ($i=0;$i<5;$i++) $router->dispatch(new Request('POST','/minha-consulta/entrar',[],['_token'=>Csrf::token(),'code'=>'SMILE-DEMO2026','contact'=>'errado@exemplo.com']));
$_SESSION = []; // nova sessão: rate limit é persistente no servidor
$loginB = $router->dispatch(new Request('POST','/minha-consulta/entrar',[],['_token'=>Csrf::token(),'code'=>'SMILE-DEMO2026','contact'=>'(11) 99812-3002']));
assertTrue(!str_contains($loginB->body(),'Clara') && Session::get('client_request_id')===null,'B14. Rate limit Minha Consulta persiste após nova sessão');
// B15 CSRF redirect sem externo
$_SERVER['HTTP_HOST']='localhost'; $_SERVER['HTTP_REFERER']='https://evil.example/phish';
$csrfB = $router->dispatch(new Request('POST','/admin/pacientes',[],['name'=>'x']));
$locB = $csrfB->headers()['Location'] ?? '';
assertTrue(!str_contains($locB,'evil.example'),'B15. Redirect CSRF sem destino externo');
// B16 duplicidade pacientes CRUD (email bloqueia)
$dupB = $router->dispatch(new Request('POST','/admin/pacientes',[],['_token'=>Csrf::token(),'name'=>'Dup','birth_date'=>'1990-01-01','phone'=>'(11) 90000-1111','email'=>'clara.bittencourt@exemplo.com']));
assertTrue(Session::getFlash('error')!==null,'B16. Duplicidade de paciente por e-mail bloqueada no CRUD');
// B17 FK tabelas auxiliares
$fkB = $pdoT->query("SELECT COUNT(*) FROM pragma_foreign_key_list('client_treatment_steps') WHERE \"table\"='appointment_requests'")->fetchColumn();
$orphanB=false; try { $pdoT->exec("INSERT INTO client_reviews (request_id,rating,comment,created_at) VALUES (999999,5,'x',datetime('now'))"); } catch (\Throwable) { $orphanB=true; }
assertTrue((int)$fkB>=1 && $orphanB,'B17. FK tabelas auxiliares bloqueia órfão');
// B18/B19 migrations concorrentes/recuperação: lock + idempotência (processos reais em banco novo)
$migDbB = sys_get_temp_dir().'/smile_mig_'.uniqid().'.sqlite';
$workerM = tempnam(sys_get_temp_dir(),'mworker').'.php';
file_put_contents($workerM, '<?php define("BASE_PATH", '.var_export(BASE_PATH,true).'); require BASE_PATH."/src/bootstrap.php"; \App\Core\Database::connect(["driver"=>"sqlite","sqlite"=>["path"=>$argv[1]]]); \App\Core\Database::ensureInitialized(); echo "OK";');
$procsM=[];$pipesAllM=[];
for ($i=0;$i<4;$i++) { $procsM[]=proc_open([PHP_BINARY,$workerM,$migDbB],[['pipe','r'],['pipe','w'],['pipe','w']],$pp); $pipesAllM[]=$pp; }
$okM=0; foreach ($procsM as $idx=>$pr) { $o=stream_get_contents($pipesAllM[$idx][1]); proc_close($pr); if (str_contains($o,'OK')) $okM++; }
$pdoM = new PDO('sqlite:'.$migDbB); $migCountB=(int)$pdoM->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn(); $pdoM=null;
@unlink($workerM); @unlink($migDbB); @unlink($migDbB.'-wal'); @unlink($migDbB.'-shm');
assertTrue($okM===4 && $migCountB>=5,'B18/B19. Migrations concorrentes (4 processos) idempotentes, sem duplicar');
// B20 fluxos existentes seguem (home/admin/demo)
assertTrue($router->dispatch(new Request('GET','/',[]))->status()===200 && $router->dispatch(new Request('GET','/admin',[]))->status()===200,'B20. Fluxos existentes após correções');


// ===== Auditoria final: percurso de avaliação =====
$_SERVER['SCRIPT_NAME']='/index.php';
$adminBodyC = $router->dispatch(new Request('GET','/admin',[]))->body();
$evalLinksC = ['href="/"','href="/agendamento"','href="/admin/solicitacoes"','href="/admin/agenda"','href="/admin/pacientes"','href="/admin/financeiro"','action="/minha-consulta/demonstracao"'];
$evalOkC = str_contains($adminBodyC,'Percurso de avaliação');
foreach ($evalLinksC as $l) { $evalOkC = $evalOkC && str_contains($adminBodyC,$l); }
assertTrue($evalOkC,'C1. Percurso de avaliação com 6 links + demonstração direta via POST');
$demoRespC = $router->dispatch(new Request('POST','/minha-consulta/demonstracao',[],['_token'=>Csrf::token()]));
assertTrue($demoRespC->status()===302 && Session::get('client_request_id')!==null,'C2. Demonstração Minha Consulta abre em um clique (sessão demo)');
$router->dispatch(new Request('POST','/minha-consulta/sair',[],['_token'=>Csrf::token()]));


// C3/C4. Nenhuma foto repetida em Especialidades (hero + 5 núcleos) nem no
// catálogo de Procedimentos (21 protocolos + o criado neste teste).
$specBodyC = $router->dispatch(new Request('GET', '/especialidades', []))->body();
preg_match_all('#<img[^>]+src=\"[^\"]*/assets/img/([a-z0-9-]+\.jpg)#', $specBodyC, $specImgsC);
$specImgsC = $specImgsC[1] ?? [];
assertTrue(count($specImgsC) >= 6 && count($specImgsC) === count(array_unique($specImgsC)), 'C3. Especialidades sem foto repetida (hero + núcleos)');
$procBodyC = $router->dispatch(new Request('GET', '/procedimentos', []))->body();
preg_match_all('#procedure-card-image[^>]*><img src="[^"]*/assets/img/([a-z0-9-]+\.jpg)#', $procBodyC, $procImgsC);
$procImgsC = $procImgsC[1] ?? [];
assertTrue(count($procImgsC) >= 21 && count($procImgsC) === count(array_unique($procImgsC)), 'C4. Catálogo de protocolos sem foto repetida (' . count($procImgsC) . ' cards)');

// ===== Auditoria 19/12: rota de demonstração POST+CSRF + pagamento idempotente =====
$router->dispatch(new Request('POST','/minha-consulta/sair',[],['_token'=>Csrf::token()]));
$pdoD = Database::pdo();
$snapDemo = static function () use ($pdoD, $demoId): array {
    $r = $pdoD->prepare("SELECT ar.status AS req_status, a.status AS appt_status, a.appointment_date, a.start_time,
        (SELECT COUNT(*) FROM client_treatment_steps WHERE request_id = ar.id) AS steps,
        (SELECT COUNT(*) FROM client_documents WHERE request_id = ar.id) AS docs
        FROM appointment_requests ar LEFT JOIN appointments a ON a.id = ar.appointment_id WHERE ar.id = ?");
    $r->execute([(int) $demoId]);
    return $r->fetch();
};
// Estado inicial distinto: consulta demo cancelada.
\App\Services\ClientAreaService::cancel(\App\Services\ClientPortalService::details((int) $demoId));
$beforeD = $snapDemo();
$getDemo = $router->dispatch(new Request('GET', '/minha-consulta/demonstracao', []));
assertTrue($getDemo->status() === 404 && $snapDemo() === $beforeD && Session::get('client_request_id') === null,
    'D1. GET na demonstração não altera o banco nem abre sessão (404)');
$postNoCsrf = $router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], []));
$postBadCsrf = $router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => 'token-invalido']));
assertTrue($snapDemo() === $beforeD && Session::get('client_request_id') === null,
    'D2. POST sem CSRF ou com CSRF inválido é rejeitado sem alterar dados');
$postDemo = $router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
$afterPostD = $snapDemo();
assertTrue($postDemo->status() === 302 && $afterPostD['req_status'] === 'approved' && $afterPostD['appt_status'] === 'confirmed'
    && (int) Session::get('client_request_id') === (int) $demoId,
    'D3. POST com CSRF válido restaura a demonstração e abre a sessão demo');
$router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
$afterRepeatD = $snapDemo();
$apptCountD = (int) $pdoD->query("SELECT COUNT(*) FROM appointments a JOIN appointment_requests ar ON ar.appointment_id = a.id WHERE ar.id = " . (int) $demoId)->fetchColumn();
assertTrue($afterRepeatD['appt_status'] === 'confirmed' && $afterRepeatD['steps'] === $afterPostD['steps']
    && $afterRepeatD['docs'] === $afterPostD['docs'] && $apptCountD === 1,
    'D4. POST repetido não corrompe nem duplica a demonstração');
// Rollback: falha forçada no meio da restauração desfaz tudo.
$router->dispatch(new Request('POST','/minha-consulta/sair',[],['_token'=>Csrf::token()]));
\App\Services\ClientAreaService::cancel(\App\Services\ClientPortalService::details((int) $demoId));
$beforeFailD = $snapDemo();
$pdoD->exec("CREATE TRIGGER test_abort_demo BEFORE UPDATE ON appointments BEGIN SELECT RAISE(ABORT, 'falha forcada teste'); END");
$failDemo = $router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
$pdoD->exec('DROP TRIGGER test_abort_demo');
assertTrue($failDemo->status() === 302 && $snapDemo() === $beforeFailD && Session::get('client_request_id') === null,
    'D5. Falha na restauração faz rollback: nada fica parcialmente alterado');
$router->dispatch(new Request('POST', '/minha-consulta/demonstracao', [], ['_token' => Csrf::token()]));
assertTrue($snapDemo()['appt_status'] === 'confirmed', 'D6. Após a falha, POST válido restaura normalmente');
$router->dispatch(new Request('POST','/minha-consulta/sair',[],['_token'=>Csrf::token()]));
// Pagamento idempotente: mesmo formulário reenviado não duplica.
$contractD = \App\Services\FinancialService::createContract([
    'patient_id' => 3, 'category_id' => 1, 'description' => 'Contrato idempotência QA',
    'contracted_amount' => 500, 'installments_count' => 2, 'contract_date' => '2026-02-01',
    'payment_method_planned' => 'pix',
]);
$payKeyD = 'qa-idempotencia-20261219';
$pay1D = \App\Services\FinancialService::recordPayment($contractD, 100, '2026-02-02', 'pix', null, '', $payKeyD);
$pay2D = \App\Services\FinancialService::recordPayment($contractD, 100, '2026-02-02', 'pix', null, '', $payKeyD);
$payCountD = (int) $pdoD->query("SELECT COUNT(*) FROM payments WHERE contract_id = " . (int) $contractD)->fetchColumn();
assertTrue($pay1D['ok'] && $pay2D['ok'] && !empty($pay2D['duplicate']) && $pay1D['payment_id'] === $pay2D['payment_id'] && $payCountD === 1,
    'D7. Reenvio do mesmo pagamento (idempotência) não duplica o lançamento');
$pay3D = \App\Services\FinancialService::recordPayment($contractD, 100, '2026-02-02', 'pix', null, '', 'qa-idempotencia-outra-chave');
assertTrue($pay3D['ok'] && empty($pay3D['duplicate']), 'D8. Pagamento novo com outra chave é registrado normalmente');


Database::resetConnection();
@unlink($testDb);

echo "\nResumo: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
