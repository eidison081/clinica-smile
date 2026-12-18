<?php

declare(strict_types=1);

/**
 * Reinicializa o banco demonstrativo (apaga TODOS os dados e semeia de novo).
 *
 * Uso:
 *   php scripts/reset_demo.php            # pede confirmação no terminal
 *   php scripts/reset_demo.php --force    # confirma pela linha de comando
 *
 * Sem confirmação explícita (--force/--yes ou digitar RESETAR) nada é
 * apagado e o script sai com código 1. Nunca roda via web.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Este script só pode ser executado pela linha de comando.\n";
    exit(1);
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Database;

$config = require BASE_PATH . '/config/database.php';
$driver = (string) ($config['driver'] ?? 'sqlite');
$target = $driver === 'sqlite'
    ? (string) $config['sqlite']['path']
    : ($config['mysql']['host'] . '/' . $config['mysql']['database']);

$args = array_slice($argv ?? [], 1);
$confirmed = (bool) array_intersect($args, ['--force', '--yes', '-y', '--confirm']);

if (!$confirmed) {
    echo "ATENÇÃO: isto apaga todos os dados do banco demonstrativo ({$driver}: {$target})\n";
    echo "e recria a massa de demonstração do zero. Não há desfazer.\n";

    $answer = null;
    $isTty = defined('STDIN') && function_exists('stream_isatty') && @stream_isatty(STDIN);
    if ($isTty) {
        echo 'Digite RESETAR para confirmar: ';
        $line = fgets(STDIN);
        $answer = $line === false ? null : trim($line);
    } elseif (defined('STDIN')) {
        // Entrada canalizada (pipe): lê só se já houver dado, sem travar.
        $read = [STDIN];
        $write = null;
        $except = null;
        if (@stream_select($read, $write, $except, 0) > 0) {
            $line = fgets(STDIN);
            $answer = $line === false ? null : trim($line);
        }
    }

    $confirmed = $answer !== null
        && in_array(mb_strtoupper($answer), ['RESETAR', 'SIM', 'S', 'YES', 'Y'], true);
}

if (!$confirmed) {
    echo "Cancelado: nenhuma alteração foi feita. Para confirmar, rode com --force ou digite RESETAR.\n";
    exit(1);
}

if ($driver === 'sqlite') {
    Database::resetConnection();
    $path = (string) $config['sqlite']['path'];
    foreach ([$path, $path . '-wal', $path . '-shm', $path . '-journal'] as $file) {
        if (is_file($file) && !unlink($file)) {
            fwrite(STDERR, "Não foi possível apagar {$file}. Verifique permissões e tente de novo.\n");
            exit(1);
        }
    }
} else {
    // MySQL: derruba as tabelas do schema configurado para o seed
    // recriar a massa demo do zero (migrations usam IF NOT EXISTS).
    $pdo = Database::connect();
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")
        ->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '``', (string) $table) . '`');
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

Database::resetConnection();
Database::connect();
Database::runMigrations();
Database::runSeed();

echo "Clínica Smile: banco demonstrativo reinicializado com sucesso.\n";
