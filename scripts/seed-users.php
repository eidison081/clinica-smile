<?php
declare(strict_types=1);
/**
 * Cria/atualiza as contas demonstrativas do painel.
 * Uso (PowerShell):
 *   $env:DEMO_OWNER_PASSWORD="sua-senha"; $env:DEMO_EVALUATOR_PASSWORD="outra-senha"; php scripts/seed-users.php
 * As senhas nunca ficam no código; só o hash vai para o banco.
 */
require dirname(__DIR__) . '/src/bootstrap.php';
use App\Core\Database;
use App\Models\User;
Database::ensureInitialized();
$owner = getenv('DEMO_OWNER_PASSWORD') ?: '';
$evaluator = getenv('DEMO_EVALUATOR_PASSWORD') ?: '';
if ($owner === '' && $evaluator === '') {
    fwrite(STDERR, "Defina DEMO_OWNER_PASSWORD e/ou DEMO_EVALUATOR_PASSWORD no ambiente.\n");
    exit(1);
}
if ($owner !== '') { User::upsertDemo('Gestor Clínica Smile', 'owner@clinicasmile.example', $owner, 'owner'); echo "Owner atualizado.\n"; }
if ($evaluator !== '') { User::upsertDemo('Avaliador', 'avaliador@clinicasmile.example', $evaluator, 'evaluator'); echo "Evaluator atualizado.\n"; }
