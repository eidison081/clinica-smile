<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Complexidade da área do cliente (+45%): plano por etapas, linha do tempo
 * do tratamento, financeiro detalhado, documentos, histórico, remarcação,
 * preparação, pós-procedimento, simulador e avaliação.
 *
 * Tudo é escopado pelo request_id da sessão do cliente: nenhuma ação
 * aceita id de outro cliente. Tabelas próprias são criadas de forma
 * idempotente (bancos já publicados não rerodam migrations).
 */
final class ClientAreaService
{
    /**
     * Executa $fn em transação com trava de escrita (BEGIN IMMEDIATE no
     * SQLite; transação PDO + SELECT ... FOR UPDATE no MySQL). Se já
     * houver transação do chamador, participa dela. ensureTables() deve
     * ser chamado antes: DDL no MySQL faz commit implícito.
     */
    private static function withTransaction(callable $fn): mixed
    {
        // Helper compartilhado: BEGIN IMMEDIATE no SQLite, transação PDO
        // no MySQL (trava por linha via lockClause()). Se já houver
        // transação do chamador, participa dela sem confirmar/desfazer.
        $owned = Database::beginTransaction(true);
        try {
            $result = $fn();
            Database::commitTransaction($owned);
            return $result;
        } catch (\Throwable $e) {
            Database::rollBackTransaction($owned);
            throw $e;
        }
    }

    private static function lockClause(): string
    {
        return Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * Cria as tabelas auxiliares se faltarem, já no formato final da
     * migration 005: FK de request_id para appointment_requests
     * (ON DELETE/UPDATE CASCADE) e índice por request_id. Tabela já
     * existente em formato antigo não é alterada aqui — quem a
     * converte é a migration 005 na inicialização.
     */
    public static function ensureTables(): void
    {
        $pdo = Database::pdo();
        if (Database::driver() === 'mysql') {
            // request_id INT UNSIGNED: mesmo tipo de appointment_requests.id (exigência da FK).
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_treatment_steps (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, description TEXT NULL, scheduled_date DATE NULL, scheduled_time VARCHAR(5) NULL, professional_name VARCHAR(190) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'pending', sort_order INT NOT NULL DEFAULT 0, approved_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cts_request (request_id, sort_order), CONSTRAINT fk_cts_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_documents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, verification_code VARCHAR(60) NOT NULL UNIQUE, issued_date DATE NOT NULL, professional_name VARCHAR(190) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cd_request (request_id), CONSTRAINT fk_cd_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_checklist_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, item_key VARCHAR(60) NOT NULL, label VARCHAR(255) NOT NULL, done TINYINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_cci (request_id, item_key), INDEX idx_cci_request (request_id), CONSTRAINT fk_cci_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_reviews (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, rating INT NOT NULL, comment TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cr_request (request_id), CONSTRAINT fk_cr_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_treatment_steps (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, title TEXT NOT NULL, description TEXT DEFAULT '', scheduled_date TEXT NULL, scheduled_time TEXT NULL, professional_name TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('done','current','pending')), sort_order INTEGER NOT NULL DEFAULT 0, approved_at TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_cts_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cts_request ON client_treatment_steps(request_id, sort_order)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_documents (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, type TEXT NOT NULL, title TEXT NOT NULL, body TEXT NOT NULL, verification_code TEXT NOT NULL UNIQUE, issued_date TEXT NOT NULL, professional_name TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_cd_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cd_request ON client_documents(request_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_checklist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, item_key TEXT NOT NULL, label TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0 CHECK (done IN (0,1)), sort_order INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(request_id, item_key), CONSTRAINT fk_cci_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cci_request ON client_checklist_items(request_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5), comment TEXT DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_cr_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cr_request ON client_reviews(request_id)');
    }

    /**
     * Gera plano/documentos/checklist ricos e idempotentes para o cliente.
     * A geração roda em transação com a solicitação travada e as contagens
     * relidas dentro dela: dois acessos simultâneos não duplicam etapas.
     */
    public static function ensureExtras(array $ctx): void
    {
        self::ensureTables();
        if (self::extrasPresent($ctx)) {
            return;
        }
        self::withTransaction(static function () use ($ctx): void {
            $stmt = Database::pdo()->prepare('SELECT id FROM appointment_requests WHERE id = ?' . self::lockClause());
            $stmt->execute([(int) $ctx['request_id']]);
            if (!$stmt->fetch()) {
                return;
            }
            self::insertMissingExtras($ctx);
        });
    }

    private static function extrasPresent(array $ctx): bool
    {
        $pdo = Database::pdo();
        $requestId = (int) $ctx['request_id'];
        foreach (['client_treatment_steps', 'client_documents', 'client_checklist_items'] as $table) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE request_id = ?");
            $stmt->execute([$requestId]);
            if ((int) $stmt->fetchColumn() === 0) {
                return false;
            }
        }
        if (($ctx['code'] ?? '') === 'SMILE-DEMO2026') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM client_reviews WHERE request_id = ?');
            $stmt->execute([$requestId]);
            if ((int) $stmt->fetchColumn() === 0) {
                return false;
            }
        }
        return true;
    }

    /** Insere o que faltar dos extras. Tabelas já criadas; roda dentro de transação. */
    private static function insertMissingExtras(array $ctx): void
    {
        $pdo = Database::pdo();
        $requestId = (int) $ctx['request_id'];
        $base = new \DateTimeImmutable(($ctx['date'] ?: date('Y-m-d')) . ' ' . ($ctx['time'] ?: '09:00'));
        $prof = (string) ($ctx['professional_name'] ?: 'Equipe Clínica Smile');
        $procedure = (string) $ctx['procedure_name'];

        $count = $pdo->prepare('SELECT COUNT(*) FROM client_treatment_steps WHERE request_id = ?');
        $count->execute([$requestId]);
        if ((int) $count->fetchColumn() === 0) {
            $steps = [
                ['Avaliação e escaneamento digital', 'Exame clínico, escaneamento intraoral, fotografias e diagnóstico do caso.', -21, '09:00', 'done', true],
                ['Planejamento digital e mock-up', 'Desenho do sorriso, prova estética (mock-up) e apresentação do plano completo.', -14, '10:30', 'done', true],
                ['Preparação e moldagem de precisão', 'Sessão atual de ' . $procedure . ': preparo conservador e registro digital final.', 0, $ctx['time'] ?: '09:00', 'current', false],
                ['Execução e acabamento', 'Instalação/finalização do trabalho, ajuste de mordida, polimento e fotografias finais.', 14, '09:00', 'pending', false],
                ['Revisão e manutenção programada', 'Controle do resultado, profilaxia e plano de manutenção do sorriso.', 45, '10:00', 'pending', false],
            ];
            $ins = $pdo->prepare('INSERT INTO client_treatment_steps (request_id, title, description, scheduled_date, scheduled_time, professional_name, status, sort_order, approved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($steps as $i => [$title, $desc, $offset, $time, $status, $approved]) {
                $date = $base->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
                $ins->execute([$requestId, $title, $desc, $date, $time, $prof, $status, $i + 1, $approved ? $date . ' ' . $time . ':00' : null]);
            }
        }

        $count = $pdo->prepare('SELECT COUNT(*) FROM client_documents WHERE request_id = ?');
        $count->execute([$requestId]);
        if ((int) $count->fetchColumn() === 0) {
            $docs = [
                ['receituario', 'Receituário', -14, "Paciente: {$ctx['patient_name']}\nProcedimento: {$procedure}\n\nUso oral (demonstrativo):\n1. Analgésico conforme orientação da equipe, somente se houver desconforto.\n2. Enxaguante bucal sem álcool, 2x ao dia por 7 dias.\n\nDocumento fictício de demonstração. Em atendimento real, siga apenas a prescrição assinada pelo seu dentista."],
                ['atestado', 'Atestado de comparecimento', 0, "Atestamos, para fins de comprovação, que {$ctx['patient_name']} compareceu à Clínica Smile para atendimento de {$procedure}, com {$prof}.\n\nDocumento fictício de demonstração, sem validade legal."],
                ['orientacoes', 'Orientações pós-procedimento', 0, "Nas primeiras 24 horas: alimentação macia e morna, evite esforço e bebidas muito quentes.\nDias 2 a 7: higiene suave com escova macia, fio dental com cuidado e enxaguante orientado.\nProcure a clínica se houver dor intensa que não cede, sangramento persistente, febre ou inchaço crescente.\n\nOrientações demonstrativas; prevalece a orientação individual da equipe."],
                ['garantia', 'Certificado de garantia do tratamento', 14, "A Clínica Smile registra a garantia demonstrativa do tratamento de {$procedure} de {$ctx['patient_name']}, condicionada às revisões programadas e aos cuidados orientados.\n\nCobertura ilustrativa: revisão de adaptação, ajustes de mordida e polimento de manutenção nas consultas de controle.\nDocumento fictício de demonstração."],
            ];
            $ins = $pdo->prepare('INSERT INTO client_documents (request_id, type, title, body, verification_code, issued_date, professional_name) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($docs as [$type, $title, $offset, $body]) {
                $code = 'SMILE-DOC-' . strtoupper(substr(hash('sha256', $ctx['code'] . '|' . $type), 0, 8));
                $ins->execute([$requestId, $type, $title, $body, $code, $base->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d'), $prof]);
            }
        }

        $count = $pdo->prepare('SELECT COUNT(*) FROM client_checklist_items WHERE request_id = ?');
        $count->execute([$requestId]);
        if ((int) $count->fetchColumn() === 0) {
            $ins = $pdo->prepare('INSERT INTO client_checklist_items (request_id, item_key, label, done, sort_order) VALUES (?, ?, ?, ?, ?)');
            foreach (self::checklistTemplate($procedure) as $i => [$key, $label]) {
                $ins->execute([$requestId, $key, $label, $i < 2 ? 1 : 0, $i + 1]);
            }
        }

        if (($ctx['code'] ?? '') === 'SMILE-DEMO2026') {
            $count = $pdo->prepare('SELECT COUNT(*) FROM client_reviews WHERE request_id = ?');
            $count->execute([$requestId]);
            if ((int) $count->fetchColumn() === 0) {
                $pdo->prepare('INSERT INTO client_reviews (request_id, rating, comment, created_at) VALUES (?, 5, ?, ?)')
                    ->execute([$requestId, 'Avaliação demonstrativa: atendimento pontual, explicação clara do plano e ambiente impecável.', $base->modify('-14 days')->format('Y-m-d') . ' 11:20:00']);
            }
        }
    }

    /** Todos os blocos novos da área, já escopados ao cliente. */
    public static function extras(array $ctx): array
    {
        self::ensureExtras($ctx);
        $pdo = Database::pdo();
        $requestId = (int) $ctx['request_id'];

        $stmt = $pdo->prepare('SELECT * FROM client_treatment_steps WHERE request_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$requestId]);
        $steps = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT * FROM client_documents WHERE request_id = ? ORDER BY issued_date ASC, id ASC');
        $stmt->execute([$requestId]);
        $documents = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT * FROM client_checklist_items WHERE request_id = ? ORDER BY sort_order ASC, id ASC');
        $stmt->execute([$requestId]);
        $checklist = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT * FROM client_reviews WHERE request_id = ? ORDER BY created_at DESC, id DESC');
        $stmt->execute([$requestId]);
        $reviews = $stmt->fetchAll();

        // Linha do tempo do tratamento (avaliação → revisão), com hora/especialista.
        $phases = ['Avaliação', 'Planejamento', 'Execução', 'Revisão'];
        $timeline = [];
        foreach ([0, 1, 3, 4] as $idx => $stepIdx) {
            $s = $steps[$stepIdx] ?? null;
            if (!$s) {
                continue;
            }
            $timeline[] = [
                'phase' => $phases[$idx],
                'title' => $s['title'],
                'date' => $s['scheduled_date'],
                'time' => $s['scheduled_time'],
                'professional' => $s['professional_name'],
                'status' => $s['status'],
            ];
        }

        // Histórico: consultas do paciente + etapas concluídas + avaliações.
        $history = [];
        if (!empty($ctx['patient_id'])) {
            $stmt = $pdo->prepare(
                'SELECT a.appointment_date, a.start_time, a.status, pr.name AS procedure_name, pf.name AS professional_name
                 FROM appointments a
                 INNER JOIN procedures pr ON pr.id = a.procedure_id
                 INNER JOIN professionals pf ON pf.id = a.professional_id
                 WHERE a.patient_id = ? ORDER BY a.appointment_date DESC, a.start_time DESC'
            );
            $stmt->execute([(int) $ctx['patient_id']]);
            foreach ($stmt->fetchAll() as $row) {
                $history[] = [
                    'date' => $row['appointment_date'], 'time' => substr((string) $row['start_time'], 0, 5),
                    'title' => $row['procedure_name'], 'detail' => 'com ' . $row['professional_name'],
                    'status' => status_label($row['status']), 'kind' => 'consulta',
                ];
            }
        }
        foreach ($steps as $s) {
            if ($s['status'] === 'done') {
                $history[] = [
                    'date' => $s['scheduled_date'], 'time' => $s['scheduled_time'],
                    'title' => $s['title'], 'detail' => 'com ' . $s['professional_name'],
                    'status' => 'Realizado', 'kind' => 'etapa',
                ];
            }
        }
        foreach ($reviews as $r) {
            $history[] = [
                'date' => substr((string) $r['created_at'], 0, 10), 'time' => substr((string) $r['created_at'], 11, 5),
                'title' => 'Avaliação da experiência — ' . (int) $r['rating'] . ' de 5',
                'detail' => (string) $r['comment'], 'status' => 'Registrada', 'kind' => 'avaliacao',
            ];
        }
        usort($history, static fn ($a, $b) => strcmp(($b['date'] . $b['time']), ($a['date'] . $a['time'])));

        $nextStep = null;
        foreach ($steps as $s) {
            if ($s['status'] !== 'done') {
                $nextStep = $s;
                break;
            }
        }
        $base = new \DateTimeImmutable(($ctx['date'] ?: date('Y-m-d')));
        $nextReturn = $base->modify('+180 days')->format('Y-m-d');

        return [
            'treatment_steps' => $steps,
            'treatment_timeline' => $timeline,
            'documents' => $documents,
            'checklist' => $checklist,
            'checklist_done' => count(array_filter($checklist, fn ($i) => (int) $i['done'] === 1)),
            'reviews' => $reviews,
            'history' => $history,
            'next_step' => $nextStep,
            'next_return_date' => $nextReturn,
            'post_care' => self::postCareTemplate((string) $ctx['procedure_name']),
        ];
    }

    public static function approveStep(int $requestId, int $stepId): bool
    {
        self::ensureTables();
        $stmt = Database::pdo()->prepare(
            'UPDATE client_treatment_steps SET approved_at = CURRENT_TIMESTAMP WHERE id = ? AND request_id = ? AND approved_at IS NULL'
        );
        $stmt->execute([$stepId, $requestId]);
        return $stmt->rowCount() > 0;
    }

    /** @param int[] $doneIds */
    public static function saveChecklist(int $requestId, array $doneIds): void
    {
        self::ensureTables();
        // Zerar e remarcar na mesma transação: ninguém vê o meio do caminho.
        self::withTransaction(static function () use ($requestId, $doneIds): void {
            $pdo = Database::pdo();
            $pdo->prepare('UPDATE client_checklist_items SET done = 0, updated_at = CURRENT_TIMESTAMP WHERE request_id = ?')
                ->execute([$requestId]);
            $upd = $pdo->prepare('UPDATE client_checklist_items SET done = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND request_id = ?');
            foreach ($doneIds as $id) {
                $upd->execute([(int) $id, $requestId]);
            }
        });
    }

    public static function addReview(int $requestId, int $rating, string $comment): bool
    {
        self::ensureTables();
        if ($rating < 1 || $rating > 5) {
            return false;
        }
        Database::pdo()->prepare('INSERT INTO client_reviews (request_id, rating, comment) VALUES (?, ?, ?)')
            ->execute([$requestId, $rating, str_sub(trim($comment), 0, 600)]);
        return true;
    }

    public static function document(int $requestId, int $documentId): ?array
    {
        self::ensureTables();
        $stmt = Database::pdo()->prepare('SELECT * FROM client_documents WHERE id = ? AND request_id = ? LIMIT 1');
        $stmt->execute([$documentId, $requestId]);
        return $stmt->fetch() ?: null;
    }

    /** Vagas reais para remarcar (mesma disponibilidade do agendamento público). */
    public static function rescheduleOptions(array $ctx, string $date): array
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date) {
            return [];
        }
        $professionalId = !empty($ctx['professional_id']) ? (int) $ctx['professional_id'] : null;
        return ScheduleService::availableSlots((int) $ctx['procedure_id'], $date, $professionalId);
    }

    /**
     * Solicitação + agendamento relidos e travados dentro da transação.
     * O $ctx da tela pode estar velho (admin cancelou/concluiu no meio);
     * quem decide remarcar/cancelar é sempre este estado fresco.
     */
    private static function freshRequestForUpdate(int $requestId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT r.id AS request_id, r.request_code, r.status AS request_status,
                    r.procedure_id, r.preferred_professional_id, r.patient_name,
                    r.patient_phone, r.patient_email, r.appointment_id,
                    a.patient_id, a.professional_id, a.procedure_id AS appointment_procedure_id,
                    a.appointment_date, a.start_time, a.end_time, a.duration_minutes,
                    a.status AS appointment_status,
                    pr.name AS procedure_name, pr.duration_minutes AS procedure_duration
             FROM appointment_requests r
             LEFT JOIN appointments a ON a.id = r.appointment_id
             INNER JOIN procedures pr ON pr.id = r.procedure_id
             WHERE r.id = ? LIMIT 1' . self::lockClause()
        );
        $stmt->execute([$requestId]);
        return $stmt->fetch() ?: null;
    }

    /** @return array{ok:bool,error?:string} */
    public static function reschedule(array $ctx, string $date, string $time): array
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date
            || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return ['ok' => false, 'error' => 'Escolha uma data e um horário válidos.'];
        }
        $today = date('Y-m-d');
        $limit = date('Y-m-d', strtotime('+60 days'));
        if ($date < $today || $date > $limit) {
            return ['ok' => false, 'error' => 'A nova data precisa estar entre hoje e os próximos 60 dias.'];
        }

        self::ensureTables();
        return self::withTransaction(static function () use ($ctx, $date, $time): array {
            $pdo = Database::pdo();
            $fresh = self::freshRequestForUpdate((int) $ctx['request_id']);
            if (!$fresh || empty($fresh['appointment_id'])) {
                return ['ok' => false, 'error' => 'Sua solicitação ainda não tem horário confirmado para remarcar. Fale com a clínica pelo WhatsApp.'];
            }
            if ($fresh['request_status'] === 'rejected'
                || !in_array($fresh['appointment_status'], ['pending', 'confirmed'], true)) {
                return ['ok' => false, 'error' => 'Esta consulta não pode mais ser remarcada por aqui. Fale com a clínica pelo WhatsApp.'];
            }
            $appointmentId = (int) $fresh['appointment_id'];
            $professionalId = (int) $fresh['professional_id'];

            // Trava o profissional: remarcação simultânea para a mesma
            // agenda espera esta transação terminar (MySQL).
            $profStmt = $pdo->prepare('SELECT name FROM professionals WHERE id = ?' . self::lockClause());
            $profStmt->execute([$professionalId]);
            $professionalName = (string) ($profStmt->fetchColumn() ?: '');

            $sameSlot = $fresh['appointment_date'] === $date
                && substr((string) $fresh['start_time'], 0, 5) === $time;
            if (!$sameSlot) {
                $freshCtx = array_merge($ctx, [
                    'request_id' => (int) $fresh['request_id'],
                    'appointment_id' => $appointmentId,
                    'procedure_id' => (int) $fresh['procedure_id'],
                    'professional_id' => $professionalId,
                ]);
                $chosen = null;
                foreach (self::rescheduleOptions($freshCtx, $date) as $slot) {
                    if ($slot['time'] === $time) {
                        $chosen = $slot;
                        break;
                    }
                }
                if ($chosen === null) {
                    return ['ok' => false, 'error' => 'Esse horário não está mais livre. Escolha outro horário da lista.'];
                }
                $result = ScheduleService::rescheduleAppointment($appointmentId, $date, $time, $professionalId);
                if (!$result['ok']) {
                    return $result;
                }
            }

            // Agendamento, solicitação e etapa atual mudam juntos ou nada muda.
            $pdo->prepare("UPDATE appointments SET status = 'confirmed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$appointmentId]);
            $pdo->prepare("UPDATE appointment_requests SET preferred_date = ?, preferred_time = ?, preferred_professional_id = ?, status = 'approved' WHERE id = ?")
                ->execute([$date, $time, $professionalId, (int) $fresh['request_id']]);
            $pdo->prepare("UPDATE client_treatment_steps SET scheduled_date = ?, scheduled_time = ?, professional_name = ? WHERE request_id = ? AND status = 'current'")
                ->execute([$date, $time, $professionalName, (int) $fresh['request_id']]);
            return ['ok' => true];
        });
    }

    /** @return array{ok:bool,error?:string} */
    public static function cancel(array $ctx): array
    {
        return self::withTransaction(static function () use ($ctx): array {
            $pdo = Database::pdo();
            $fresh = self::freshRequestForUpdate((int) $ctx['request_id']);
            if (!$fresh) {
                return ['ok' => false, 'error' => 'Esta consulta não pode mais ser cancelada por aqui. Fale com a clínica pelo WhatsApp.'];
            }
            if (!empty($fresh['appointment_id'])) {
                if (!in_array($fresh['appointment_status'], ['pending', 'confirmed'], true)) {
                    return ['ok' => false, 'error' => 'Esta consulta não pode mais ser cancelada por aqui. Fale com a clínica pelo WhatsApp.'];
                }
            } elseif ($fresh['request_status'] === 'rejected') {
                return ['ok' => false, 'error' => 'Esta consulta não pode mais ser cancelada por aqui. Fale com a clínica pelo WhatsApp.'];
            }

            // Agendamento e solicitação cancelam juntos ou nada muda.
            if (!empty($fresh['appointment_id'])) {
                $pdo->prepare("UPDATE appointments SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([(int) $fresh['appointment_id']]);
            }
            $pdo->prepare("UPDATE appointment_requests SET status = 'rejected' WHERE id = ?")
                ->execute([(int) $fresh['request_id']]);
            return ['ok' => true];
        });
    }

    /**
     * Demonstração segura: reentrar pela demonstração restaura por
     * completo a consulta fictícia, desfazendo o que a avaliação fez —
     * mas numa vaga real e futura, nunca em horário fixo: profissional
     * ativo compatível com a especialidade, respeitando dia da semana,
     * expediente, almoço, bloqueios e consultas (ScheduleService::
     * findAvailableSlot, de agora até 30 dias à frente, fuso da clínica;
     * o profissional original é preferido no mesmo horário). Status
     * confirmado/aprovado e etapas/documentos/checklist/avaliação voltam
     * ao estado inicial, relativos à vaga encontrada. Tudo numa única
     * transação, com os profissionais candidatos travados antes da busca.
     * Sem vaga, nada é alterado e o erro é explícito. Só age sobre a
     * solicitação demonstrativa; cliente real nunca é tocado.
     *
     * @return array{ok:bool,error?:string,date?:string,time?:string,
     *               professional_id?:int,appointment_id?:int}
     */
    public static function restoreDemo(int $requestId): array
    {
        self::ensureTables();

        // Leitura prévia só para saber quais profissionais travar (ordem
        // profissional -> solicitação/agendamento, como no restante da
        // agenda); quem decide é o estado relido dentro da transação.
        $pre = Database::pdo()->prepare(
            'SELECT request_code, procedure_id FROM appointment_requests WHERE id = ? LIMIT 1'
        );
        $pre->execute([$requestId]);
        $preRow = $pre->fetch();
        if (!$preRow || strtoupper((string) $preRow['request_code']) !== 'SMILE-DEMO2026') {
            return ['ok' => false, 'error' => 'Consulta demonstrativa não encontrada.'];
        }
        $preProcedureId = (int) $preRow['procedure_id'];

        return self::withTransaction(static function () use ($requestId, $preProcedureId): array {
            $pdo = Database::pdo();
            ScheduleService::lockProfessionals(
                ScheduleService::compatibleActiveProfessionalIds($preProcedureId)
            );

            $fresh = self::freshRequestForUpdate($requestId);
            if (!$fresh || strtoupper((string) $fresh['request_code']) !== 'SMILE-DEMO2026') {
                return ['ok' => false, 'error' => 'Consulta demonstrativa não encontrada.'];
            }
            $procedureId = (int) $fresh['procedure_id'];
            if ($procedureId !== $preProcedureId) {
                ScheduleService::lockProfessionals(
                    ScheduleService::compatibleActiveProfessionalIds($procedureId)
                );
            }

            $appointmentId = !empty($fresh['appointment_id']) ? (int) $fresh['appointment_id'] : null;
            $preferredProfessionalId = !empty($fresh['preferred_professional_id'])
                ? (int) $fresh['preferred_professional_id']
                : (!empty($fresh['professional_id']) ? (int) $fresh['professional_id'] : null);

            // Vaga real futura; o próprio agendamento demo não bloqueia a
            // busca. Sem vaga: erro claro e nenhuma escrita foi feita.
            $slot = ScheduleService::findAvailableSlot(
                $procedureId,
                $preferredProfessionalId,
                $appointmentId,
                30
            );
            if ($slot === null) {
                return ['ok' => false, 'error' => 'Não foi possível restaurar a demonstração: não há horário livre com profissional compatível nos próximos 30 dias.'];
            }

            $professionalId = $slot['professional_id'];
            $professionalName = $slot['professional_name'];
            $targetDate = $slot['date'];
            $startTime = $slot['time'];
            $endTime = $slot['end_time'];
            $duration = $slot['duration_minutes'];

            if ($appointmentId !== null) {
                $pdo->prepare(
                    "UPDATE appointments
                     SET appointment_date = ?, start_time = ?, end_time = ?, duration_minutes = ?,
                         professional_id = ?, procedure_id = ?, status = 'confirmed',
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?"
                )->execute([
                    $targetDate, $startTime, $endTime, $duration,
                    $professionalId, $procedureId, $appointmentId,
                ]);
            } else {
                // Agendamento demonstrativo foi excluído: recria e religa.
                $patientStmt = $pdo->prepare('SELECT id FROM patients WHERE email = ? LIMIT 1');
                $patientStmt->execute([(string) $fresh['patient_email']]);
                $patientId = (int) ($patientStmt->fetchColumn() ?: 0);
                if ($patientId <= 0) {
                    $pdo->prepare(
                        "INSERT INTO patients (name, birth_date, phone, email, notes, status)
                         VALUES (?, '1991-09-22', ?, ?, 'Cliente demonstrativo da área Minha Consulta (dados fictícios).', 'active')"
                    )->execute([(string) $fresh['patient_name'], (string) $fresh['patient_phone'], (string) $fresh['patient_email']]);
                    $patientId = (int) $pdo->lastInsertId();
                }
                $pdo->prepare(
                    "INSERT INTO appointments
                     (patient_id, professional_id, procedure_id, appointment_date, start_time, end_time, duration_minutes, status, source, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed', 'admin', 'Consulta demonstrativa da área Minha Consulta (dados fictícios).')"
                )->execute([
                    $patientId, $professionalId, $procedureId,
                    $targetDate, $startTime, $endTime, $duration,
                ]);
                $appointmentId = (int) $pdo->lastInsertId();
            }

            $pdo->prepare(
                "UPDATE appointment_requests
                 SET status = 'approved', preferred_date = ?, preferred_time = ?,
                     preferred_professional_id = ?, appointment_id = ?
                 WHERE id = ?"
            )->execute([$targetDate, $startTime, $professionalId, $appointmentId, $requestId]);

            // Etapas/documentos/checklist/avaliação regenerados do zero,
            // relativos à data e ao profissional restaurados.
            foreach (['client_treatment_steps', 'client_documents', 'client_checklist_items', 'client_reviews'] as $table) {
                $pdo->prepare("DELETE FROM {$table} WHERE request_id = ?")->execute([$requestId]);
            }
            self::insertMissingExtras([
                'request_id' => $requestId,
                'code' => 'SMILE-DEMO2026',
                'patient_name' => (string) $fresh['patient_name'],
                'procedure_name' => (string) $fresh['procedure_name'],
                'date' => $targetDate,
                'time' => $startTime,
                'professional_name' => $professionalName,
            ]);

            return [
                'ok' => true,
                'date' => $targetDate,
                'time' => $startTime,
                'professional_id' => $professionalId,
                'appointment_id' => $appointmentId,
            ];
        });
    }

    /** @return array<int,array{0:string,1:string}> */
    private static function checklistTemplate(string $procedure): array
    {
        $items = [
            ['confirmacao', 'Confirmar presença e chegar 10 minutos antes'],
            ['documentos', 'Levar documento com foto e exames anteriores, se tiver'],
            ['higiene', 'Escovar os dentes e usar fio dental antes de sair de casa'],
            ['alimentacao', 'Alimentação leve antes da sessão (sem jejum, salvo orientação contrária)'],
            ['medicamentos', 'Listar medicamentos de uso contínuo e alergias para a equipe'],
            ['acompanhante', 'Se for usar sedação ou sair com desconforto, combinar um acompanhante'],
        ];
        $p = str_lower($procedure);
        if (str_contains($p, 'faceta') || str_contains($p, 'lente') || str_contains($p, 'clareamento')) {
            $items[] = ['cor', 'Evitar batom escuro no dia, para a leitura fiel da cor do sorriso'];
            $items[] = ['cafe', 'Reduzir café, vinho e cigarro nos dias anteriores ao protocolo estético'];
        } elseif (str_contains($p, 'implante') || str_contains($p, 'extra') || str_contains($p, 'cirurgia')) {
            $items[] = ['jejum', 'Seguir o jejum orientado pela equipe, se houver sedação'];
            $items[] = ['pos', 'Deixar gelo, alimentos macios e medicamentos prescritos preparados em casa'];
        } elseif (str_contains($p, 'alinhador') || str_contains($p, 'aparelho')) {
            $items[] = ['alinhadores', 'Levar os alinhadores atuais e a caixinha de armazenamento'];
            $items[] = ['escova', 'Levar escova e fio dental para higienização após a sessão'];
        } elseif (str_contains($p, 'botox') || str_contains($p, 'preenchimento') || str_contains($p, 'harmoniza')) {
            $items[] = ['maquiagem', 'Vir sem maquiagem na região tratada'];
            $items[] = ['exercicio', 'Evitar exercício intenso e álcool nas 24 horas anteriores'];
        }
        return $items;
    }

    private static function postCareTemplate(string $procedure): array
    {
        $p = str_lower($procedure);
        $specific = 'Siga a orientação individual registrada no seu documento de orientações.';
        if (str_contains($p, 'faceta') || str_contains($p, 'lente')) {
            $specific = 'Evite morder alimentos muito duros com os dentes da frente e use a placa de proteção, se indicada.';
        } elseif (str_contains($p, 'clareamento')) {
            $specific = 'Por 48 horas, evite café, vinho, açaí e molhos escuros para proteger o resultado.';
        } elseif (str_contains($p, 'implante') || str_contains($p, 'extra') || str_contains($p, 'cirurgia')) {
            $specific = 'Gelo externo nas primeiras horas, cabeça elevada ao dormir e nada de esforço ou bochecho forte.';
        } elseif (str_contains($p, 'alinhador') || str_contains($p, 'aparelho')) {
            $specific = 'Use os alinhadores pelo tempo orientado e troque as placas apenas na data indicada.';
        } elseif (str_contains($p, 'botox') || str_contains($p, 'preenchimento') || str_contains($p, 'harmoniza')) {
            $specific = 'Não massageie a região, evite deitar nas primeiras horas e suspenda exercício intenso por 24 horas.';
        }
        return [
            'specific' => $specific,
            'days' => [
                ['Primeiras 24 horas', 'Alimentação macia e morna, repouso relativo e medicação somente conforme prescrição.'],
                ['Dias 2 a 3', 'Higiene suave com escova macia, enxaguante orientado e observação da sensibilidade.'],
                ['Dias 4 a 7', 'Retorno gradual à rotina e à alimentação, mantendo os cuidados específicos do procedimento.'],
                ['Após 7 dias', 'Revisão de controle conforme o plano; qualquer desconforto persistente deve ser relatado.'],
            ],
            'normal' => ['Sensibilidade leve e passageira', 'Pequeno inchaço nas primeiras 48 horas', 'Desconforto ao mastigar nos primeiros dias'],
            'alerts' => ['Dor intensa que não cede com a medicação orientada', 'Sangramento persistente ou febre', 'Inchaço crescente após 72 horas', 'Peça solta, quebrada ou sensação de mobilidade'],
        ];
    }
}
