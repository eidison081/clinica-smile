<?php

declare(strict_types=1);

use App\Controllers\Admin\AuthController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\FinancialController;
use App\Controllers\Admin\MessageController;
use App\Controllers\Admin\PatientController;
use App\Controllers\Admin\ProcedureController;
use App\Controllers\Admin\ProfessionalController;
use App\Controllers\Admin\RequestController;
use App\Controllers\Admin\ScheduleController;
use App\Controllers\ApiController;
use App\Controllers\ClientController;
use App\Controllers\SiteController;
use App\Core\Router;

return static function (Router $router): void {
    // Public Site
    $router->get('/', [SiteController::class, 'home']);
    $router->get('/sobre', [SiteController::class, 'about']);
    $router->get('/especialidades', [SiteController::class, 'specialties']);
    $router->get('/procedimentos', [SiteController::class, 'procedures']);
    $router->get('/equipe', [SiteController::class, 'team']);
    $router->get('/galeria', [SiteController::class, 'gallery']);
    $router->get('/contato', [SiteController::class, 'contact']);
    $router->post('/contato', [SiteController::class, 'submitContact']);
    $router->get('/agendamento', [SiteController::class, 'booking']);
    $router->post('/agendamento', [SiteController::class, 'submitBooking']);

    // Área do cliente: código de acompanhamento + telefone/e-mail
    $router->get('/minha-consulta', [ClientController::class, 'show']);
    // POST (não GET): entrar na demonstração restaura dados fictícios
    // (escrita), então exige método POST + CSRF do Router. Um clique
    // no botão do formulário mantém a entrada em 1 clique.
    $router->post('/minha-consulta/demonstracao', [ClientController::class, 'demo']);
    $router->post('/minha-consulta', [ClientController::class, 'login']);
    $router->post('/minha-consulta/sair', [ClientController::class, 'logout']);
    $router->get('/minha-consulta/calendario.ics', [ClientController::class, 'calendar']);
    $router->post('/minha-consulta/etapas/{id}/aprovar', [ClientController::class, 'approveStep']);
    $router->post('/minha-consulta/checklist', [ClientController::class, 'saveChecklist']);
    $router->post('/minha-consulta/remarcar', [ClientController::class, 'reschedule']);
    $router->post('/minha-consulta/cancelar', [ClientController::class, 'cancel']);
    $router->post('/minha-consulta/avaliacao', [ClientController::class, 'review']);
    $router->get('/minha-consulta/documentos/{id}', [ClientController::class, 'document']);
    $router->get('/minha-consulta/comprovante/{id}', [ClientController::class, 'receipt']);

    // Public JSON API
    $router->get('/api/available-slots', [ApiController::class, 'availableSlots']);

    // Admin: acesso demonstrativo aberto para avaliação (DEMO_OPEN_ACCESS);
    // com a flag desligada, volta o login Owner/Evaluator.
    $router->get('/admin/login', [AuthController::class, 'showLogin']);
    $router->post('/admin/login', [AuthController::class, 'login']);
    $router->post('/admin/logout', [AuthController::class, 'logout']);
    $router->get('/admin', [DashboardController::class, 'index']);

    // Pacientes
    $router->get('/admin/pacientes', [PatientController::class, 'index']);
    $router->post('/admin/pacientes', [PatientController::class, 'store']);
    $router->get('/admin/pacientes/{id}', [PatientController::class, 'show']);
    $router->post('/admin/pacientes/{id}/editar', [PatientController::class, 'update']);
    $router->post('/admin/pacientes/{id}/excluir', [PatientController::class, 'destroy']);

    // Profissionais
    $router->get('/admin/profissionais', [ProfessionalController::class, 'index']);
    $router->post('/admin/profissionais', [ProfessionalController::class, 'store']);
    $router->post('/admin/profissionais/{id}/editar', [ProfessionalController::class, 'update']);
    $router->post('/admin/profissionais/{id}/alternar-status', [ProfessionalController::class, 'toggleStatus']);

    // Procedimentos
    $router->get('/admin/procedimentos', [ProcedureController::class, 'index']);
    $router->post('/admin/procedimentos', [ProcedureController::class, 'store']);
    $router->post('/admin/procedimentos/{id}/editar', [ProcedureController::class, 'update']);
    $router->post('/admin/procedimentos/{id}/excluir', [ProcedureController::class, 'destroy']);

    // Agenda Inteligente
    $router->get('/admin/agenda', [ScheduleController::class, 'index']);
    $router->post('/admin/agenda/agendamentos', [ScheduleController::class, 'store']);
    $router->post('/admin/agenda/agendamentos/{id}/status', [ScheduleController::class, 'updateStatus']);
    $router->post('/admin/agenda/agendamentos/{id}/reagendar', [ScheduleController::class, 'reschedule']);
    $router->post('/admin/agenda/bloqueios', [ScheduleController::class, 'storeBlock']);
    $router->post('/admin/agenda/bloqueios/{id}/excluir', [ScheduleController::class, 'destroyBlock']);

    // Solicitações do Site
    $router->get('/admin/solicitacoes', [RequestController::class, 'index']);
    $router->post('/admin/solicitacoes/{id}/aprovar', [RequestController::class, 'approve']);
    $router->post('/admin/solicitacoes/{id}/recusar', [RequestController::class, 'reject']);

    // Mensagens de Contato (formulário público persistido)
    $router->get('/admin/mensagens', [MessageController::class, 'index']);
    $router->post('/admin/mensagens/{id}/status', [MessageController::class, 'updateStatus']);
    $router->post('/admin/mensagens/{id}/lida', [MessageController::class, 'markRead']);
    $router->post('/admin/mensagens/{id}/respondida', [MessageController::class, 'markReplied']);
    $router->post('/admin/mensagens/{id}/arquivada', [MessageController::class, 'markArchived']);

    // Financeiro & Relatórios
    $router->get('/admin/financeiro', [FinancialController::class, 'index']);
    $router->post('/admin/financeiro/contratos', [FinancialController::class, 'storeContract']);
    $router->post('/admin/financeiro/contratos/{id}/pagamentos', [FinancialController::class, 'storePayment']);
    $router->post('/admin/financeiro/despesas', [FinancialController::class, 'storeExpense']);
    $router->post('/admin/financeiro/despesas/{id}/pagar', [FinancialController::class, 'payExpense']);
    $router->post('/admin/financeiro/despesas/{id}/excluir', [FinancialController::class, 'destroyExpense']);
    $router->get('/admin/financeiro/relatorios', [FinancialController::class, 'reports']);
};
