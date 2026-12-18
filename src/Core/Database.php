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

    public static function connect(?array $overrideConfig = null): PDO
    {
        if (self::$pdo !== null && $overrideConfig === null) {
            return self::$pdo;
        }

        $config = $overrideConfig ?? require BASE_PATH . '/config/database.php';
        self::$driver = $config['driver'] ?? 'sqlite';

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
    }

    public static function ensureInitialized(): void
    {
        $pdo = self::pdo();
        try {
            $check = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='specialties'");
            $exists = self::$driver === 'sqlite'
                ? (bool) $check?->fetchColumn()
                : (bool) $pdo->query("SHOW TABLES LIKE 'specialties'")->fetchColumn();
        } catch (\Throwable) {
            $exists = false;
        }

        if (!$exists) {
            self::runMigrations();
            self::runSeed();
        }
        self::ensureUsersTable();
    }

    private static function ensureUsersTable(): void
    {
        if (self::$driver === 'mysql') {
            self::pdo()->exec("CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(30) NOT NULL DEFAULT 'evaluator', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } else {
            self::pdo()->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'evaluator', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        }
    }

    public static function runMigrations(): void
    {
        $pdo = self::pdo();
        $file = self::$driver === 'mysql'
            ? BASE_PATH . '/database/migrations/001_schema_mysql.sql'
            : BASE_PATH . '/database/migrations/001_schema_sqlite.sql';

        if (!is_file($file)) {
            throw new RuntimeException('Arquivo de migration não encontrado: ' . $file);
        }

        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('Não foi possível ler a migration.');
        }

        if (self::$driver === 'sqlite') {
            $pdo->exec($sql);
        } else {
            $statements = array_filter(array_map('trim', explode(";\n", $sql)));
            foreach ($statements as $stmt) {
                if ($stmt !== '') {
                    $pdo->exec($stmt);
                }
            }
        }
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
