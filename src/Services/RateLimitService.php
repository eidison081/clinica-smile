<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Rate limit persistente no servidor, seguro sob concorrência.
 *
 * Uma linha por chave em rate_limit_windows (migration 004): a chave é
 * o SHA-256 de "scope|identificador" — IP, e-mail e código de
 * acompanhamento nunca são gravados em texto. Janela fixa: a primeira
 * tentativa abre a janela (window_started_at) e as seguintes somam em
 * attempt_count via upsert atômico (INSERT ... ON CONFLICT no SQLite,
 * INSERT ... ON DUPLICATE KEY UPDATE no MySQL/MariaDB); janela vencida
 * reinicia a contagem em 1 no mesmo upsert.
 *
 * A decisão (contagem resultante <= máximo) é lida dentro da mesma
 * transação que fez o upsert — BEGIN IMMEDIATE no SQLite, transação com
 * trava de linha do upsert no MySQL — então tentativas simultâneas não
 * furam o limite. Se o chamador já estiver em transação, participa
 * dela: em caso de recusa, quem desfaz é o chamador (e os incrementos
 * desta tentativa são desfeitos junto, sem punir duas vezes).
 */
final class RateLimitService
{
    /** Linhas com janela iniciada há mais de 24h são descartadas (todas as janelas usadas são <= 1h). */
    private const CLEANUP_AFTER_SECONDS = 86400;

    /** Cria a tabela se faltar (banco legado sem a migration 004). DDL: chamar fora de transação. */
    public static function ensureTable(): void
    {
        $pdo = Database::pdo();
        if (Database::driver() === 'mysql') {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS rate_limit_windows ('
                . 'bucket_key CHAR(64) NOT NULL PRIMARY KEY, '
                . 'scope VARCHAR(40) NOT NULL, '
                . 'attempt_count INT UNSIGNED NOT NULL DEFAULT 0, '
                . 'window_started_at DATETIME NOT NULL, '
                . 'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, '
                . 'INDEX idx_rate_limit_scope_window (scope, window_started_at), '
                . 'INDEX idx_rate_limit_window (window_started_at)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        } else {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS rate_limit_windows ('
                . 'bucket_key TEXT NOT NULL PRIMARY KEY, '
                . 'scope TEXT NOT NULL, '
                . 'attempt_count INTEGER NOT NULL DEFAULT 0 CHECK (attempt_count >= 0), '
                . 'window_started_at TEXT NOT NULL, '
                . 'updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)'
            );
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rate_limit_scope_window ON rate_limit_windows(scope, window_started_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rate_limit_window ON rate_limit_windows(window_started_at)');
        }
        // Limpeza fora da transação de consumo. Sob concorrência no
        // MySQL ela pode dar deadlock com os upserts (1213): é só
        // faxina, então falha aqui nunca derruba a requisição.
        try {
            $pdo->prepare('DELETE FROM rate_limit_windows WHERE window_started_at < ?')
                ->execute([date('Y-m-d H:i:s', time() - self::CLEANUP_AFTER_SECONDS)]);
        } catch (\PDOException) {
            // Próxima chamada tenta de novo.
        }
    }

    /** Chave gravada: SHA-256 de "scope|identificador" (identificador já normalizado por quem chama). */
    public static function bucketKey(string $scope, string $identifier): string
    {
        return hash('sha256', $scope . '|' . $identifier);
    }

    /**
     * Consome uma tentativa em cada janela informada, atomicamente.
     *
     * @param array<int, array{scope:string, identifier:string, max:int, windowSeconds:int}> $buckets
     *        Identificador vazio é ignorado (ex.: IP desconhecido).
     * @return bool true se todas as janelas estavam dentro do limite
     *              (tentativa contada); false se alguma estourou.
     */
    public static function consume(array $buckets): bool
    {
        $buckets = array_values(array_filter(
            $buckets,
            static fn (array $bucket): bool => trim((string) ($bucket['identifier'] ?? '')) !== ''
        ));
        if ($buckets === []) {
            return true;
        }

        // DDL fora da transação (no MySQL ela faria commit implícito).
        if (!Database::inTransaction()) {
            self::ensureTable();
        }

        $owned = Database::beginTransaction(true);
        try {
            $pdo = Database::pdo();
            $now = time();
            $nowStr = date('Y-m-d H:i:s', $now);

            $allowed = true;
            foreach ($buckets as $bucket) {
                $scope = (string) $bucket['scope'];
                $key = self::bucketKey($scope, trim((string) $bucket['identifier']));
                $max = max(1, (int) $bucket['max']);
                $windowSeconds = max(1, (int) $bucket['windowSeconds']);
                // Janela vencida quando começou há pelo menos windowSeconds.
                $cutoff = date('Y-m-d H:i:s', $now - $windowSeconds);

                if (Database::driver() === 'mysql') {
                    // Atribuições avaliadas da esquerda para a direita:
                    // attempt_count lê window_started_at ainda antigo.
                    $stmt = $pdo->prepare(
                        'INSERT INTO rate_limit_windows (bucket_key, scope, attempt_count, window_started_at, updated_at)
                         VALUES (?, ?, 1, ?, ?)
                         ON DUPLICATE KEY UPDATE
                             attempt_count = IF(window_started_at <= ?, 1, attempt_count + 1),
                             window_started_at = IF(window_started_at <= ?, VALUES(window_started_at), window_started_at),
                             scope = VALUES(scope),
                             updated_at = VALUES(updated_at)'
                    );
                    $stmt->execute([$key, $scope, $nowStr, $nowStr, $cutoff, $cutoff]);
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO rate_limit_windows (bucket_key, scope, attempt_count, window_started_at, updated_at)
                         VALUES (?, ?, 1, ?, ?)
                         ON CONFLICT(bucket_key) DO UPDATE SET
                             attempt_count = CASE WHEN rate_limit_windows.window_started_at <= ?
                                 THEN 1 ELSE rate_limit_windows.attempt_count + 1 END,
                             window_started_at = CASE WHEN rate_limit_windows.window_started_at <= ?
                                 THEN excluded.window_started_at ELSE rate_limit_windows.window_started_at END,
                             scope = excluded.scope,
                             updated_at = excluded.updated_at'
                    );
                    $stmt->execute([$key, $scope, $nowStr, $nowStr, $cutoff, $cutoff]);
                }

                // Lido na mesma transação/trava do upsert: é a contagem
                // desta tentativa, sem interferência de outra simultânea.
                $read = $pdo->prepare('SELECT attempt_count FROM rate_limit_windows WHERE bucket_key = ?');
                $read->execute([$key]);
                if ((int) $read->fetchColumn() > $max) {
                    $allowed = false;
                }
            }

            if (!$allowed && $owned) {
                // Recusa não consome: desfaz os incrementos desta tentativa
                // (a contagem fica no máximo até a janela vencer).
                Database::rollBackTransaction($owned);
                return false;
            }

            Database::commitTransaction($owned);
            return $allowed;
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }

    /**
     * Zera as janelas informadas (ex.: login do cliente deu certo).
     *
     * @param array<int, array{scope:string, identifier:string}> $buckets
     */
    public static function reset(array $buckets): void
    {
        $keys = [];
        foreach ($buckets as $bucket) {
            $identifier = trim((string) ($bucket['identifier'] ?? ''));
            if ($identifier !== '') {
                $keys[] = self::bucketKey((string) $bucket['scope'], $identifier);
            }
        }
        if ($keys === []) {
            return;
        }
        if (!Database::inTransaction()) {
            self::ensureTable();
        }
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        Database::pdo()
            ->prepare("DELETE FROM rate_limit_windows WHERE bucket_key IN ({$placeholders})")
            ->execute($keys);
    }
}
