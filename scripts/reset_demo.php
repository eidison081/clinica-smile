<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Database;

$config = require BASE_PATH . '/config/database.php';
if (($config['driver'] ?? 'sqlite') === 'sqlite') {
    $path = $config['sqlite']['path'];
    if (is_file($path)) {
        unlink($path);
    }
}

Database::resetConnection();
Database::connect();
Database::runMigrations();
Database::runSeed();

echo "Clínica Smile: banco demonstrativo reinicializado com sucesso.\n";
