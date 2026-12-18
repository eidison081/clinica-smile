<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = 'sqlite';
    /** Transação aberta via exec('BEGIN IMMEDIATE') no SQLite (o PDO não a enxerga). */
    private static bool $manualTransaction = false;

    public static function connect(?array $overrideConfig = null): PDO
    {
        if (self::$pdo !== null && $overrideConfig === null) {
            return self::$pdo;
        }

        $config = $overrideConfig ?? require BASE_PATH . '/config/database.php';
        self::$driver = $config['driver'] ?? 'sqlite';
        self::$manualTransaction = false;

        try {
            if (self::$driver === 'sqlite') {
                $dbPath = $config['sqlite']['path'];
                $dir = dirname($dbPath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                $pdo = new PDO('sqlite:' . $dbPath, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $pdo->exec('PRAGMA foreign_keys = ON;');
                $pdo->exec('PRAGMA journal_mode = WAL;');
                // Espera curta em vez de falhar na hora se outro processo
                // estiver com a trava de escrita (BEGIN IMMEDIATE).
                $pdo->exec('PRAGMA busy_timeout = 5000;');
            } elseif (self::$driver === 'mysql') {
                $m = $config['mysql'];
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $m['host'],
                    $m['port'],
                    $m['database'],
                    $m['charset'] ?? 'utf8mb4'
                );
                $pdo = new PDO($dsn, $m['username'], $m['password'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            } else {
                throw new RuntimeException('Driver de banco de dados não suportado: ' . self::$driver);
            }
        } catch (PDOException $e) {
            throw new RuntimeException('Falha na conexão com o banco de dados: ' . $e->getMessage(), 0, $e);
        }

        self::$pdo = $pdo;

        return $pdo;
    }

    public static function pdo(): PDO
    {
        return self::$pdo ?? self::connect();
    }

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function resetConnection(): void
    {
        self::$pdo = null;
        self::$manualTransaction = false;
    }

    // ------------------------------------------------------------------
    // Transações
    // ------------------------------------------------------------------

    public static function inTransaction(): bool
    {
        return self::$manualTransaction || self::pdo()->inTransaction();
    }

    /**
     * Abre uma transação se ainda não houver uma.
     *
     * Com $immediate no SQLite usa BEGIN IMMEDIATE (trava de escrita já na
     * abertura, serializando quem confere disponibilidade e grava). No
     * MySQL abre a transação normal; a trava por linha é feita com
     * SELECT ... FOR UPDATE por quem chama.
     *
     * Retorna true quando ESTA chamada abriu a transação (e portanto é
     * dona do commit/rollback). Se já existia uma transação aberta,
     * retorna false e ela é respeitada: nada é confirmado nem desfeito aqui.
     */
    public static function beginTransaction(bool $immediate = false): bool
    {
        if (self::inTransaction()) {
            return false;
        }

        try {
            if ($immediate && self::$driver === 'sqlite') {
                self::pdo()->exec('BEGIN IMMEDIATE');
                self::$manualTransaction = true;
            } else {
                self::pdo()->beginTransaction();
            }
        } catch (PDOException $e) {
            // Transação aberta por fora via exec('BEGIN IMMEDIATE') não é
            // enxergada pelo PDO::inTransaction(); se o banco diz que já
            // há uma, ela é respeitada (não é nossa para fechar).
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'within a transaction') || str_contains($msg, 'already an active transaction')) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    /** Confirma somente se $owned (retorno de beginTransaction) for true. */
    public static function commitTransaction(bool $owned): void
    {
        if (!$owned) {
            return;
        }
        if (self::$manualTransaction) {
            self::pdo()->exec('COMMIT');
            self::$manualTransaction = false;
        } elseif (self::pdo()->inTransaction()) {
            self::pdo()->commit();
        }
    }

    /** Desfaz somente se $owned (retorno de beginTransaction) for true. */
    public static function rollBackTransaction(bool $owned): void
    {
        if (!$owned) {
            return;
        }
        if (self::$manualTransaction) {
            self::pdo()->exec('ROLLBACK');
            self::$manualTransaction = false;
        } elseif (self::pdo()->inTransaction()) {
            self::pdo()->rollBack();
        }
    }

    // ------------------------------------------------------------------
    // Migrations versionadas
    // ------------------------------------------------------------------

    public static function ensureInitialized(): void
    {
        // Banco novo (sem o schema base) recebe migrations + seed; banco
        // existente recebe apenas as migrations ainda pendentes.
        $isNewDatabase = !self::tableExists('specialties');

        self::runMigrations();

        if ($isNewDatabase) {
            self::runSeed();
        }
        self::ensureUsersTable();
    }

    private static function tableExists(string $table): bool
    {
        try {
            if (self::$driver === 'mysql') {
                $stmt = self::pdo()->prepare(
                    'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
                );
                $stmt->execute([$table]);
                return (int) $stmt->fetchColumn() > 0;
            }
            $stmt = self::pdo()->prepare(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?"
            );
            $stmt->execute([$table]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function ensureUsersTable(): void
    {
        if (self::$driver === 'mysql') {
            self::pdo()->exec("CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(30) NOT NULL DEFAULT 'evaluator', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } else {
            self::pdo()->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'evaluator', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        }
    }

    private static function ensureSchemaMigrationsTable(): void
    {
        if (self::$driver === 'mysql') {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations ('
                . 'version VARCHAR(190) NOT NULL PRIMARY KEY, '
                . 'applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        } else {
            self::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations ('
                . 'version TEXT NOT NULL PRIMARY KEY, '
                . 'applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)'
            );
        }
    }

    /** @return string[] versões já registradas em schema_migrations */
    public static function appliedMigrations(): array
    {
        self::ensureSchemaMigrationsTable();
        $rows = self::pdo()->query('SELECT version FROM schema_migrations ORDER BY version ASC')->fetchAll();
        return array_map(static fn (array $row): string => (string) $row['version'], $rows);
    }

    /**
     * Arquivos de migration do driver atual, em ordem de versão.
     * Convenção: database/migrations/NNN_nome_sqlite.sql | NNN_nome_mysql.sql
     * A versão registrada é "NNN_nome" (sem o sufixo do driver).
     *
     * @return array<int, array{version:string, file:string}>
     */
    private static function migrationFiles(): array
    {
        $dir = BASE_PATH . '/database/migrations';
        $suffix = '_' . self::$driver . '.sql';
        $files = glob($dir . '/*' . $suffix) ?: [];

        $migrations = [];
        foreach ($files as $file) {
            $base = basename($file, $suffix);
            if (!preg_match('/^(\d+)_(.+)$/', $base, $m)) {
                continue;
            }
            $migrations[] = [
                'order' => (int) $m[1],
                'version' => $base,
                'file' => $file,
            ];
        }

        usort(
            $migrations,
            static fn (array $a, array $b): int => ($a['order'] <=> $b['order']) ?: strcmp($a['version'], $b['version'])
        );

        return array_map(
            static fn (array $m): array => ['version' => $m['version'], 'file' => $m['file']],
            $migrations
        );
    }

    /**
     * Aplica, em ordem, somente as migrations ainda não registradas em
     * schema_migrations (inclui a 002 em banco já existente) e registra
     * cada uma após o sucesso. Os arquivos são idempotentes
     * (CREATE TABLE IF NOT EXISTS / ALTER repetível / reconstrução
     * preservando dados), então uma falha no meio pode ser refeita.
     *
     * @return string[] versões aplicadas nesta chamada
     */
    public static function runMigrations(): array
    {
        $pdo = self::pdo();
        self::ensureSchemaMigrationsTable();
        $applied = array_flip(self::appliedMigrations());

        $appliedNow = [];
        foreach (self::migrationFiles() as $migration) {
            if (isset($applied[$migration['version']])) {
                continue;
            }

            $sql = file_get_contents($migration['file']);
            if ($sql === false) {
                throw new RuntimeException('Não foi possível ler a migration: ' . $migration['file']);
            }

            if (self::$driver === 'sqlite') {
                // Executa o arquivo inteiro: migrations SQLite podem usar
                // PRAGMA foreign_keys (ex.: reconstrução de tabela na 003),
                // que seria ignorado dentro de uma transação do PDO.
                $pdo->exec($sql);
            } else {
                // DDL no MySQL faz commit implícito; executa comando a comando.
                $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql) ?: []));
                foreach ($statements as $stmt) {
                    if ($stmt !== '') {
                        $pdo->exec($stmt);
                    }
                }
            }

            $record = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
            $record->execute([$migration['version']]);
            $appliedNow[] = $migration['version'];
        }

        return $appliedNow;
    }

    public static function runSeed(): void
    {
        $seedFile = BASE_PATH . '/database/seeds/seed.php';
        if (is_file($seedFile)) {
            $seeder = require $seedFile;
            if (is_callable($seeder)) {
                $seeder(self::pdo());
            }
        }
    }
}
