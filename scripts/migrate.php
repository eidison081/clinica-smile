<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Database;

Database::connect();
// Migrations versionadas: aplica somente as pendentes (schema_migrations).
$appliedNow = Database::runMigrations();
Database::runSeed();

echo 'Clínica Smile: migrations aplicadas nesta execução: '
    . ($appliedNow === [] ? 'nenhuma (banco já atualizado)' : implode(', ', $appliedNow))
    . ' (' . Database::driver() . ").\n";
echo 'Registradas em schema_migrations: ' . implode(', ', Database::appliedMigrations()) . "\n";
