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
    public static function ensureTables(): void
    {
        $pdo = Database::pdo();
        if (Database::driver() === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_treatment_steps (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, description TEXT NULL, scheduled_date DATE NULL, scheduled_time VARCHAR(5) NULL, professional_name VARCHAR(190) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'pending', sort_order INT NOT NULL DEFAULT 0, approved_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cts_request (request_id, sort_order)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_documents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, verification_code VARCHAR(60) NOT NULL UNIQUE, issued_date DATE NOT NULL, professional_name VARCHAR(190) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cd_request (request_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_checklist_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, item_key VARCHAR(60) NOT NULL, label VARCHAR(255) NOT NULL, done TINYINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_cci (request_id, item_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS client_reviews (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, rating INT NOT NULL, comment TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cr_request (request_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_treatment_steps (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, title TEXT NOT NULL, description TEXT DEFAULT '', scheduled_date TEXT NULL, scheduled_time TEXT NULL, professional_name TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('done','current','pending')), sort_order INTEGER NOT NULL DEFAULT 0, approved_at TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cts_request ON client_treatment_steps(request_id, sort_order)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_documents (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, type TEXT NOT NULL, title TEXT NOT NULL, body TEXT NOT NULL, verification_code TEXT NOT NULL UNIQUE, issued_date TEXT NOT NULL, professional_name TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cd_request ON client_documents(request_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_checklist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, item_key TEXT NOT NULL, label TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0 CHECK (done IN (0,1)), sort_order INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(request_id, item_key))");
        $pdo->exec("CREATE TABLE IF NOT EXISTS client_reviews (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5), comment TEXT DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cr_request ON client_reviews(request_id)');
    }

    /** Gera plano/documentos/checklist ricos e idempotentes para o cliente. */
    public static function ensureExtras(array $ctx): void
    {
        self::ensureTables();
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
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE client_checklist_items SET done = 0, updated_at = CURRENT_TIMESTAMP WHERE request_id = ?')
            ->execute([$requestId]);
        $upd = $pdo->prepare('UPDATE client_checklist_items SET done = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND request_id = ?');
        foreach ($doneIds as $id) {
            $upd->execute([(int) $id, $requestId]);
        }
    }

    public static function addReview(int $requestId, int $rating, string $comment): bool
    {
        self::ensureTables();
        if ($rating < 1 || $rating > 5) {
            return false;
        }
        Database::pdo()->prepare('INSERT INTO client_reviews (request_id, rating, comment) VALUES (?, ?, ?)')
            ->execute([$requestId, $rating, mb_substr(trim($comment), 0, 600)]);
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
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }
        $professionalId = !empty($ctx['professional_id']) ? (int) $ctx['professional_id'] : null;
        return ScheduleService::availableSlots((int) $ctx['procedure_id'], $date, $professionalId);
    }

    /** @return array{ok:bool,error?:string} */
    public static function reschedule(array $ctx, string $date, string $time): array
    {
        if (empty($ctx['appointment_id'])) {
            return ['ok' => false, 'error' => 'Sua solicitação ainda não tem horário confirmado para remarcar. Fale com a clínica pelo WhatsApp.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
            return ['ok' => false, 'error' => 'Escolha uma data e um horário válidos.'];
        }
        $today = date('Y-m-d');
        $limit = date('Y-m-d', strtotime('+60 days'));
        if ($date < $today || $date > $limit) {
            return ['ok' => false, 'error' => 'A nova data precisa estar entre hoje e os próximos 60 dias.'];
        }
        $options = self::rescheduleOptions($ctx, $date);
        $chosen = null;
        foreach ($options as $slot) {
            if ($slot['time'] === $time) {
                $chosen = $slot;
                break;
            }
        }
        if ($chosen === null) {
            return ['ok' => false, 'error' => 'Esse horário não está mais livre. Escolha outro horário da lista.'];
        }
        $professionalId = !empty($ctx['professional_id'])
            ? (int) $ctx['professional_id']
            : (int) ($chosen['professionals'][0]['id'] ?? 0);
        $result = ScheduleService::rescheduleAppointment((int) $ctx['appointment_id'], $date, $time, $professionalId ?: null);
        if (!$result['ok']) {
            return $result;
        }
        $pdo = Database::pdo();
        $pdo->prepare("UPDATE appointments SET status = 'confirmed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([(int) $ctx['appointment_id']]);
        $pdo->prepare("UPDATE appointment_requests SET preferred_date = ?, preferred_time = ?, status = 'approved' WHERE id = ?")
            ->execute([$date, $time, (int) $ctx['request_id']]);
        // A etapa atual do plano acompanha a nova data.
        self::ensureTables();
        $pdo->prepare("UPDATE client_treatment_steps SET scheduled_date = ?, scheduled_time = ? WHERE request_id = ? AND status = 'current'")
            ->execute([$date, $time, (int) $ctx['request_id']]);
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string} */
    public static function cancel(array $ctx): array
    {
        if (in_array($ctx['status'] ?? '', ['Cancelado', 'Realizado', 'Faltou'], true)) {
            return ['ok' => false, 'error' => 'Esta consulta não pode mais ser cancelada por aqui. Fale com a clínica pelo WhatsApp.'];
        }
        $pdo = Database::pdo();
        if (!empty($ctx['appointment_id'])) {
            $pdo->prepare("UPDATE appointments SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([(int) $ctx['appointment_id']]);
        }
        $pdo->prepare("UPDATE appointment_requests SET status = 'rejected' WHERE id = ?")
            ->execute([(int) $ctx['request_id']]);
        return ['ok' => true];
    }

    /**
     * Demonstração segura: reentrar pela demonstração restaura a consulta
     * fictícia se ela tiver sido cancelada durante a avaliação.
     */
    public static function restoreDemo(int $requestId): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT appointment_id FROM appointment_requests WHERE id = ? LIMIT 1');
        $stmt->execute([$requestId]);
        $appointmentId = $stmt->fetchColumn();
        $pdo->prepare("UPDATE appointment_requests SET status = 'approved' WHERE id = ?")->execute([$requestId]);
        if ($appointmentId) {
            $pdo->prepare("UPDATE appointments SET status = 'confirmed', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status IN ('cancelled','no_show')")
                ->execute([(int) $appointmentId]);
        }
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
        $p = mb_strtolower($procedure);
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
        $p = mb_strtolower($procedure);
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
