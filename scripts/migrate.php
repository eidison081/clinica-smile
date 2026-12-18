<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Database;

Database::connect();
Database::runMigrations();
Database::runSeed();

echo "Clínica Smile: migrations e dados demonstrativos aplicados com sucesso (" . Database::driver() . ").\n";
