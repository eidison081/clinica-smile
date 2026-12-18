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
    /** Caminho do arquivo SQLite / nome do banco MySQL (para o lock de inicialização). */
    private static ?string $sqlitePath = null;
    private static string $mysqlDatabase = '';
    /** Lock de inicialização: profundidade (reentrante no mesmo processo) e handle do flock. */
    private static int $initLockDepth = 0;
    /** @var resource|null */
    private static $initLockHandle = null;
    private const INIT_LOCK_TIMEOUT_SECONDS = 15;

    public static function connect(?array $overrideConfig = null): PDO
    {
        if (self::$pdo !== null && $overrideConfig === null) {
            return self::$pdo;
        }

        $config = $overrideConfig ?? require BASE_PATH . '/config/database.php';
        self::$driver = $config['driver'] ?? 'sqlite';
        self::$manualTransaction = false;
        self::$sqlitePath = self::$driver === 'sqlite' ? (string) ($config['sqlite']['path'] ?? '') : null;
        self::$mysqlDatabase = self::$driver === 'mysql' ? (string) ($config['mysql']['database'] ?? '') : '';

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
                // busy_timeout ANTES do WAL: processos simultâneos num
                // banco novo disputam a troca de journal e, sem espera,
                // falham com "database is locked" já na conexão.
                $pdo->exec('PRAGMA busy_timeout = 5000;');
                $pdo->exec('PRAGMA foreign_keys = ON;');
                // journal_mode não respeita busy_timeout em toda versão:
                // tenta de novo por até ~5s se outro processo estiver
                // inicializando o mesmo banco novo.
                for ($attempt = 0; ; $attempt++) {
                    try {
                        $pdo->exec('PRAGMA journal_mode = WAL;');
                        break;
                    } catch (PDOException $e) {
                        if ($attempt >= 50 || !str_contains($e->getMessage(), 'locked')) {
                            throw $e;
                        }
                        usleep(100000);
                    }
                }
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
                    // Migrations executam vários comandos; sem buffer, um
                    // SELECT anterior bloqueia o exec seguinte (erro 2014).
                    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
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
        self::$sqlitePath = null;
        self::$mysqlDatabase = '';
        self::$initLockDepth = 0;
        if (is_resource(self::$initLockHandle)) {
            flock(self::$initLockHandle, LOCK_UN);
            fclose(self::$initLockHandle);
        }
        self::$initLockHandle = null;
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
        // Inicialização inteira sob o lock (flock no SQLite, GET_LOCK no
        // MySQL): dois processos subindo ao mesmo tempo não aplicam
        // migrations nem semeiam em duplicidade — o segundo espera e
        // encontra tudo pronto (idempotente).
        $outermost = self::acquireInitLock();
        try {
            // Banco novo (sem o schema base) recebe migrations + seed;
            // banco existente recebe apenas as migrations pendentes.
            $isNewDatabase = !self::tableExists('specialties');

            self::runMigrations();

            if ($isNewDatabase) {
                self::runSeed();
            }
            self::ensureUsersTable();
        } finally {
            self::releaseInitLock($outermost);
        }
    }

    /**
     * Adquire o lock de inicialização/migrations. Reentrante no mesmo
     * processo (ensureInitialized -> runMigrations): só a chamada mais
     * externa trava/destrava de verdade.
     *
     * SQLite: flock exclusivo em arquivo ao lado do banco (espera até
     * INIT_LOCK_TIMEOUT_SECONDS). Sem arquivo (:memory: ou diretório
     * sem escrita), segue sem flock — as migrations SQLite ainda rodam
     * em BEGIN IMMEDIATE, que trava a escrita no próprio banco.
     * MySQL/MariaDB: GET_LOCK com o mesmo timeout, liberado no fim ou
     * automaticamente se a conexão cair.
     *
     * @return bool true se esta chamada é a dona do lock
     */
    private static function acquireInitLock(): bool
    {
        if (self::$initLockDepth > 0) {
            self::$initLockDepth++;
            return false;
        }
        self::pdo();

        if (self::$driver === 'mysql') {
            $stmt = self::pdo()->prepare('SELECT GET_LOCK(?, ?)');
            $stmt->execute([self::mysqlInitLockName(), self::INIT_LOCK_TIMEOUT_SECONDS]);
            if ((int) $stmt->fetchColumn() !== 1) {
                throw new RuntimeException(
                    'Não foi possível obter o lock de inicialização do banco (GET_LOCK). Tente novamente.'
                );
            }
        } elseif (self::$sqlitePath !== null && self::$sqlitePath !== '' && self::$sqlitePath !== ':memory:') {
            $lockFile = dirname(self::$sqlitePath) . '/.' . basename(self::$sqlitePath) . '.migrations.lock';
            $handle = @fopen($lockFile, 'c');
            if ($handle !== false) {
                $deadline = microtime(true) + self::INIT_LOCK_TIMEOUT_SECONDS;
                while (!flock($handle, LOCK_EX | LOCK_NB)) {
                    if (microtime(true) >= $deadline) {
                        fclose($handle);
                        throw new RuntimeException(
                            'Não foi possível obter o lock de inicialização do banco (flock). Tente novamente.'
                        );
                    }
                    usleep(50000);
                }
                self::$initLockHandle = $handle;
            }
        }

        self::$initLockDepth = 1;
        return true;
    }

    private static function releaseInitLock(bool $outermost): void
    {
        if (!$outermost) {
            if (self::$initLockDepth > 0) {
                self::$initLockDepth--;
            }
            return;
        }
        self::$initLockDepth = 0;
        if (self::$driver === 'mysql' && self::$pdo !== null) {
            try {
                $stmt = self::$pdo->prepare('SELECT RELEASE_LOCK(?)');
                $stmt->execute([self::mysqlInitLockName()]);
                $stmt->fetchAll();
                $stmt->closeCursor();
            } catch (\Throwable) {
                // Conexão caída já liberou o lock no servidor.
            }
        }
        if (is_resource(self::$initLockHandle)) {
            flock(self::$initLockHandle, LOCK_UN);
            fclose(self::$initLockHandle);
            self::$initLockHandle = null;
        }
    }

    private static function mysqlInitLockName(): string
    {
        return 'clinica_smile_init_' . substr(hash('sha256', self::$mysqlDatabase), 0, 24);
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
        $outermost = self::acquireInitLock();
        try {
            self::ensureSchemaMigrationsTable();
            $rows = self::pdo()->query('SELECT version FROM schema_migrations ORDER BY version ASC')->fetchAll();
            return array_map(static fn (array $row): string => (string) $row['version'], $rows);
        } finally {
            self::releaseInitLock($outermost);
        }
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
     * schema_migrations (inclui as novas em banco já existente) e
     * registra cada uma após o sucesso, tudo sob o lock de
     * inicialização (flock/GET_LOCK): processos simultâneos não
     * aplicam a mesma migration duas vezes.
     *
     * Recuperação de falha: migration que falha NÃO é registrada e é
     * refeita na próxima inicialização. Para isso os arquivos são
     * idempotentes (CREATE TABLE IF NOT EXISTS / ALTER condicional /
     * reconstrução preservando dados). No SQLite, cada arquivo roda em
     * transação (BEGIN IMMEDIATE): ou aplica inteiro e registra, ou
     * desfaz tudo — reconstrução de tabela (003/005) nunca deixa a
     * tabela removida. Arquivo SQLite que abre a própria transação
     * (BEGIN no texto, para o PRAGMA foreign_keys valer antes dele) é
     * executado como está e registrado logo após o COMMIT dele; se
     * cair entre o COMMIT e o registro, a reexecução idempotente
     * apenas confirma e registra. No MySQL o DDL faz commit implícito,
     * então os arquivos usam guardas de information_schema.
     *
     * @return string[] versões aplicadas nesta chamada
     */
    public static function runMigrations(): array
    {
        $outermost = self::acquireInitLock();
        try {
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
                    self::runSqliteMigration($sql, $migration['version']);
                } else {
                    // DDL no MySQL faz commit implícito; executa comando a comando.
                    $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql) ?: []));
                    foreach ($statements as $stmt) {
                        if ($stmt !== '') {
                            // EXECUTE/SELECT devolvem resultado: consumir e
                            // fechar o cursor, senão o próximo comando falha
                            // com erro 2014 (queries não bufferizadas).
                            $result = $pdo->query($stmt);
                            if ($result !== false) {
                                $result->fetchAll();
                                $result->closeCursor();
                            }
                        }
                    }
                    $pdo->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)')
                        ->execute([$migration['version']]);
                }

                $appliedNow[] = $migration['version'];
            }

            return $appliedNow;
        } finally {
            self::releaseInitLock($outermost);
        }
    }

    /**
     * Executa uma migration SQLite e registra a versão.
     *
     * Arquivo sem BEGIN próprio: envolvido em BEGIN IMMEDIATE aqui, com
     * o registro na mesma transação. Arquivo com BEGIN próprio
     * (reconstruções 003/005, que precisam de PRAGMA foreign_keys
     * antes da transação): executado como está; em falha, rollback da
     * transação dele e foreign_keys religado, sem deixar tabela
     * removida nem a versão registrada.
     */
    private static function runSqliteMigration(string $sql, string $version): void
    {
        $pdo = self::pdo();
        // Convenção: BEGIN próprio no início da linha (comentários não contam).
        $selfManaged = preg_match('/^BEGIN\b/im', $sql) === 1;

        if (!$selfManaged) {
            $pdo->exec('BEGIN IMMEDIATE');
            self::$manualTransaction = true;
            try {
                $pdo->exec($sql);
                $pdo->prepare('INSERT OR IGNORE INTO schema_migrations (version) VALUES (?)')
                    ->execute([$version]);
                $pdo->exec('COMMIT');
                self::$manualTransaction = false;
            } catch (\Throwable $e) {
                self::rollBackSqliteQuietly();
                throw $e;
            }
            return;
        }

        try {
            $pdo->exec($sql);
        } catch (\Throwable $e) {
            self::rollBackSqliteQuietly();
            try {
                $pdo->exec('PRAGMA foreign_keys = ON;');
            } catch (\Throwable) {
            }
            throw $e;
        }
        $pdo->prepare('INSERT OR IGNORE INTO schema_migrations (version) VALUES (?)')
            ->execute([$version]);
    }

    /** Rollback da transação manual SQLite, se houver uma aberta. */
    private static function rollBackSqliteQuietly(): void
    {
        try {
            self::pdo()->exec('ROLLBACK');
        } catch (\Throwable) {
            // Sem transação aberta (ex.: falha antes do BEGIN): nada a desfazer.
        }
        self::$manualTransaction = false;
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
