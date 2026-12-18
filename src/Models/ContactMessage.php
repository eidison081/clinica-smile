<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Mensagem do formulário público de contato (migration 002).
 * Status canônicos no banco: new, read, replied, archived
 * (nova, lida, respondida, arquivada).
 */
final class ContactMessage
{
    public const STATUSES = ['new', 'read', 'replied', 'archived'];

    /** Aceita o status canônico e os nomes em português usados na tela/URL. */
    public static function normalizeStatus(?string $status): ?string
    {
        $key = strtolower(trim((string) $status));
        return match ($key) {
            'new', 'nova', 'novo', 'unread', 'nao-lida', 'não-lida' => 'new',
            'read', 'lida', 'lido' => 'read',
            'replied', 'respondida', 'respondido' => 'replied',
            'archived', 'arquivada', 'arquivado' => 'archived',
            default => null,
        };
    }

    public static function statusLabel(?string $status): string
    {
        return match (self::normalizeStatus($status)) {
            'new' => 'Nova',
            'read' => 'Lida',
            'replied' => 'Respondida',
            'archived' => 'Arquivada',
            default => ucfirst((string) $status),
        };
    }

    /** @param ?string $status filtro canônico ou em português; null/'' = todas */
    public static function all(?string $status = null): array
    {
        $canonical = self::normalizeStatus($status);
        $sql = 'SELECT * FROM contact_messages';
        $params = [];
        if ($canonical !== null) {
            $sql .= ' WHERE status = ?';
            $params[] = $canonical;
        }
        // Novas primeiro; dentro de cada status, mais recentes primeiro.
        $sql .= " ORDER BY CASE WHEN status = 'new' THEN 0 WHEN status = 'read' THEN 1 "
            . "WHEN status = 'replied' THEN 2 ELSE 3 END, created_at DESC, id DESC";
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM contact_messages WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array{new:int,read:int,replied:int,archived:int,total:int} */
    public static function countsByStatus(): array
    {
        $counts = ['new' => 0, 'read' => 0, 'replied' => 0, 'archived' => 0, 'total' => 0];
        $rows = Database::pdo()
            ->query('SELECT status, COUNT(*) AS qty FROM contact_messages GROUP BY status')
            ->fetchAll();
        foreach ($rows as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['qty'];
                $counts['total'] += (int) $row['qty'];
            }
        }
        return $counts;
    }

    public static function countUnread(): int
    {
        return (int) Database::pdo()
            ->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'")
            ->fetchColumn();
    }

    public static function create(array $data): int
    {
        // created_at explícito no relógio da aplicação: o rate limit compara
        // com a mesma base (CURRENT_TIMESTAMP do SQLite é UTC).
        $now = date('Y-m-d H:i:s');
        $stmt = Database::pdo()->prepare(
            'INSERT INTO contact_messages (name, email, phone, message, status, ip_address, user_agent, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim((string) $data['name']),
            strtolower(trim((string) $data['email'])),
            trim((string) ($data['phone'] ?? '')),
            trim((string) $data['message']),
            'new',
            ($data['ip_address'] ?? null) ?: null,
            isset($data['user_agent']) && $data['user_agent'] !== ''
                ? substr((string) $data['user_agent'], 0, 255)
                : null,
            $now,
            $now,
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Atualiza o status (lida/respondida/arquivada/nova) carimbando o
     * momento da transição. Retorna false se a mensagem não existe ou o
     * status é inválido.
     */
    public static function updateStatus(int $id, string $status): bool
    {
        $canonical = self::normalizeStatus($status);
        if ($canonical === null || self::find($id) === null) {
            return false;
        }

        $now = date('Y-m-d H:i:s');
        $sets = ['status = ?', 'updated_at = ?'];
        $params = [$canonical, $now];
        if ($canonical === 'read') {
            $sets[] = 'read_at = COALESCE(read_at, ?)';
            $params[] = $now;
            $sets[] = 'archived_at = NULL';
        } elseif ($canonical === 'replied') {
            $sets[] = 'read_at = COALESCE(read_at, ?)';
            $params[] = $now;
            $sets[] = 'replied_at = ?';
            $params[] = $now;
            $sets[] = 'archived_at = NULL';
        } elseif ($canonical === 'archived') {
            $sets[] = 'archived_at = ?';
            $params[] = $now;
        } else { // new: reaberta
            $sets[] = 'read_at = NULL';
            $sets[] = 'replied_at = NULL';
            $sets[] = 'archived_at = NULL';
        }
        $params[] = $id;

        $stmt = Database::pdo()->prepare(
            'UPDATE contact_messages SET ' . implode(', ', $sets) . ' WHERE id = ?'
        );
        $stmt->execute($params);
        return true;
    }

    /** Mensagens gravadas por este IP nos últimos $minutes minutos (rate limit). */
    public static function countRecentByIp(?string $ip, int $minutes): int
    {
        if ($ip === null || trim($ip) === '') {
            return 0;
        }
        $since = date('Y-m-d H:i:s', time() - max(1, $minutes) * 60);
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM contact_messages WHERE ip_address = ? AND created_at >= ?'
        );
        $stmt->execute([trim($ip), $since]);
        return (int) $stmt->fetchColumn();
    }

    /** Mensagens gravadas por este e-mail nos últimos $minutes minutos (rate limit). */
    public static function countRecentByEmail(string $email, int $minutes): int
    {
        $since = date('Y-m-d H:i:s', time() - max(1, $minutes) * 60);
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM contact_messages WHERE LOWER(email) = ? AND created_at >= ?'
        );
        $stmt->execute([strtolower(trim($email)), $since]);
        return (int) $stmt->fetchColumn();
    }
}
