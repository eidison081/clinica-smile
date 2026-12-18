<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Exceptions\AmbiguousPatientException;

final class Patient
{
    public static function paginate(array $filters = [], int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::pdo();
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['q'])) {
            $where[] = '(p.name LIKE ? OR p.email LIKE ? OR p.phone LIKE ?)';
            $term = '%' . trim((string) $filters['q']) . '%';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        if (!empty($filters['status'])) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['financial']) && $filters['financial'] === 'pending') {
            $where[] = "EXISTS (
                SELECT 1 FROM revenue_contracts rc
                WHERE rc.patient_id = p.id AND rc.status IN ('open', 'partial')
            )";
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM patients p WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT p.*,
                (SELECT COUNT(*) FROM appointments a WHERE a.patient_id = p.id) AS appointments_count,
                (SELECT COALESCE(SUM(rc.contracted_amount), 0) FROM revenue_contracts rc WHERE rc.patient_id = p.id AND rc.status != 'cancelled') AS total_contracted,
                (SELECT COALESCE(SUM(pay.amount), 0) FROM payments pay INNER JOIN revenue_contracts rc2 ON rc2.id = pay.contract_id WHERE rc2.patient_id = p.id AND rc2.status != 'cancelled') AS total_paid
                FROM patients p
                WHERE {$whereSql}
                ORDER BY p.created_at DESC, p.id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
        ];
    }

    public static function allActive(): array
    {
        return Database::pdo()->query("SELECT id, name, phone, email FROM patients WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM patients WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** E-mail normalizado para comparação/gravação: sem espaços, minúsculo. */
    public static function normalizeEmail(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /**
     * Telefone normalizado para comparação: só dígitos, sem código do país
     * (55) nem zero de tronco, ex.: "+55 (11) 99999-0000" -> "11999990000".
     */
    public static function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) >= 11 && str_starts_with($digits, '0')) {
            $digits = ltrim($digits, '0');
        }
        return $digits;
    }

    /**
     * Localiza o paciente pelo e-mail OU pelo telefone, comparando os dois
     * normalizados (caixa do e-mail e formatação do telefone não importam).
     *
     * Retorna null se ninguém casa. Se e-mail e telefone apontarem para
     * pacientes diferentes — ou houver mais de um cadastro casando com o
     * mesmo dado — lança AmbiguousPatientException em vez de escolher um.
     *
     * @throws AmbiguousPatientException
     */
    public static function findByEmailOrPhone(string $email, string $phone): ?array
    {
        $emailNorm = self::normalizeEmail($email);
        $phoneNorm = self::normalizePhone($phone);
        if ($emailNorm === '' && $phoneNorm === '') {
            return null;
        }

        // Candidatos: e-mail exato (normalizado) ou telefone terminando nos
        // mesmos 4 dígitos; a conferência fina é feita em PHP, normalizando
        // o que está gravado (que pode estar formatado de qualquer jeito).
        $where = [];
        $params = [];
        if ($emailNorm !== '') {
            $where[] = 'LOWER(TRIM(email)) = ?';
            $params[] = $emailNorm;
        }
        if (strlen($phoneNorm) >= 4) {
            $where[] = 'phone LIKE ?';
            $params[] = '%' . substr($phoneNorm, -4) . '%';
        }
        if ($where === []) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT * FROM patients WHERE ' . implode(' OR ', $where)
        );
        $stmt->execute($params);

        $matches = [];
        foreach ($stmt->fetchAll() as $row) {
            $byEmail = $emailNorm !== '' && self::normalizeEmail($row['email'] ?? '') === $emailNorm;
            $byPhone = $phoneNorm !== '' && self::normalizePhone($row['phone'] ?? '') === $phoneNorm;
            if ($byEmail || $byPhone) {
                $matches[(int) $row['id']] = $row;
            }
        }

        if (count($matches) > 1) {
            throw new AmbiguousPatientException(
                'E-mail e telefone correspondem a mais de um paciente cadastrado. '
                . 'Confira os cadastros antes de continuar para não vincular o agendamento à pessoa errada.'
            );
        }

        return $matches === [] ? null : reset($matches);
    }

    /**
     * Outro paciente (id != $excludeId) com o mesmo e-mail normalizado
     * (sem espaços, minúsculo), ou null. E-mail é o identificador forte
     * do cadastro: duplicidade aqui bloqueia cadastro/edição no CRUD.
     */
    public static function findDuplicateByEmail(?string $email, ?int $excludeId = null): ?array
    {
        $emailNorm = self::normalizeEmail($email);
        if ($emailNorm === '') {
            return null;
        }
        $sql = 'SELECT * FROM patients WHERE LOWER(TRIM(email)) = ?';
        $params = [$emailNorm];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = Database::pdo()->prepare($sql . ' ORDER BY id ASC LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Outro paciente (id != $excludeId) com o mesmo telefone normalizado
     * (só dígitos, sem DDI 55/zero de tronco), ou null. Telefone NÃO é
     * único rígido — família pode compartilhar o número — então isto é
     * só aviso de possível duplicidade, nunca bloqueio por si só.
     */
    public static function findDuplicateByPhone(?string $phone, ?int $excludeId = null): ?array
    {
        $phoneNorm = self::normalizePhone($phone);
        if (strlen($phoneNorm) < 8) {
            return null;
        }
        // Candidatos com os mesmos dígitos ignorando formatação gravada
        // (espaço, hífen, parênteses, +, ponto); conferência fina em PHP.
        $digitsOnly = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";
        $sql = "SELECT * FROM patients WHERE {$digitsOnly} LIKE ?";
        $params = ['%' . $phoneNorm . '%'];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = Database::pdo()->prepare($sql . ' ORDER BY id ASC');
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            if (self::normalizePhone($row['phone'] ?? '') === $phoneNorm) {
                return $row;
            }
        }
        return null;
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO patients (name, birth_date, phone, email, notes, status) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim((string) $data['name']),
            // Data de nascimento desconhecida é NULL (migration 003), nunca uma data fictícia.
            !empty($data['birth_date']) ? trim((string) $data['birth_date']) : null,
            trim((string) $data['phone']),
            self::normalizeEmail($data['email'] ?? ''),
            trim((string) ($data['notes'] ?? '')),
            in_array($data['status'] ?? 'active', ['active', 'inactive'], true) ? ($data['status'] ?? 'active') : 'active',
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE patients SET name = ?, birth_date = ?, phone = ?, email = ?, notes = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        );
        $stmt->execute([
            trim((string) $data['name']),
            !empty($data['birth_date']) ? trim((string) $data['birth_date']) : null,
            trim((string) $data['phone']),
            self::normalizeEmail($data['email'] ?? ''),
            trim((string) ($data['notes'] ?? '')),
            in_array($data['status'] ?? 'active', ['active', 'inactive'], true) ? ($data['status'] ?? 'active') : 'active',
            $id,
        ]);
    }

    public static function deleteControlled(int $id): string
    {
        $pdo = Database::pdo();
        $apptStmt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE patient_id = ?');
        $apptStmt->execute([$id]);
        $finStmt = $pdo->prepare('SELECT COUNT(*) FROM revenue_contracts WHERE patient_id = ?');
        $finStmt->execute([$id]);

        if ((int) $apptStmt->fetchColumn() > 0 || (int) $finStmt->fetchColumn() > 0) {
            $upd = $pdo->prepare("UPDATE patients SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $upd->execute([$id]);
            return 'deactivated';
        }

        $del = $pdo->prepare('DELETE FROM patients WHERE id = ?');
        $del->execute([$id]);
        return 'deleted';
    }
}
