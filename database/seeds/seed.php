<?php

declare(strict_types=1);

use App\Services\FinancialService;

return static function (PDO $pdo): void {
    // Contas demonstrativas: senhas vêm do ambiente, nunca hardcoded.
    $ownerPass = getenv('DEMO_OWNER_PASSWORD') ?: '';
    $evalPass = getenv('DEMO_EVALUATOR_PASSWORD') ?: '';
    if ($ownerPass !== '' || $evalPass !== '') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'evaluator', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        $ins = $pdo->prepare('INSERT OR IGNORE INTO users (name,email,password_hash,role) VALUES (?,?,?,?)');
        if ($ownerPass !== '') $ins->execute(['Gestor Clínica Smile', 'owner@clinicasmile.example', password_hash($ownerPass, PASSWORD_DEFAULT), 'owner']);
        if ($evalPass !== '') $ins->execute(['Avaliador', 'avaliador@clinicasmile.example', password_hash($evalPass, PASSWORD_DEFAULT), 'evaluator']);
    }
    // Harmonização orofacial (HOF): garante categoria + 5 protocolos de forma
    // idempotente, tanto em banco novo (chamada ao fim do seed completo)
    // quanto em banco demo já populado (chamada no retorno antecipado abaixo).
    // Especialidade coerente já existente: 'Cirurgia, Periodontia & HOF'
    // (slug especialidades-avancadas). Preços são internos (admin) e nunca
    // exibidos no site público.
    $ensureHof = static function () use ($pdo): void {
        $spec = $pdo->prepare('SELECT id FROM specialties WHERE slug = ?');
        $spec->execute(['especialidades-avancadas']);
        $specialtyId = $spec->fetchColumn();
        if ($specialtyId === false) {
            return; // banco ainda vazio: o seed completo chama de novo ao final
        }
        $cat = $pdo->prepare('SELECT id FROM procedure_categories WHERE slug = ?');
        $cat->execute(['harmonizacao-estetica-facial']);
        $categoryId = $cat->fetchColumn();
        if ($categoryId === false) {
            $nextSort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM procedure_categories')->fetchColumn();
            $pdo->prepare('INSERT INTO procedure_categories (name, slug, description, sort_order) VALUES (?, ?, ?, ?)')
                ->execute(['Harmonização & Estética Facial', 'harmonizacao-estetica-facial', 'Protocolos faciais de naturalidade, sustentação e qualidade de pele.', $nextSort]);
            $categoryId = $pdo->lastInsertId();
        }
        $hof = [
            ['Toxina Botulínica (Botox)', 'toxina-botulinica-botox', 'Suavização de linhas de expressão com resultado natural e descansado.', 'Aplicação precisa em pontos estratégicos do terço superior, planejada a partir da sua mímica facial para preservar a expressão e suavizar linhas dinâmicas.', 1800.00, 45, 1],
            ['Preenchimento Facial', 'preenchimento-facial', 'Reposição de volume e contorno com ácido hialurônico de alta pureza.', 'Escultura facial sutil de lábios, malar e contorno mandibular, com planejamento anatômico individual e foco absoluto em naturalidade.', 2800.00, 60, 0],
            ['Bioestimulador de Colágeno', 'bioestimulador-de-colageno', 'Estímulo progressivo do colágeno para firmeza e qualidade da pele.', 'Protocolo injetável que ativa a produção natural de colágeno, melhorando firmeza, textura e sustentação de forma gradual e elegante.', 3200.00, 60, 0],
            ['Skinbooster', 'skinbooster', 'Hidratação profunda e viço para uma pele luminosa e uniforme.', 'Microinjeções de ácido hialurônico fluido que restauram a hidratação, a elasticidade e o brilho natural da pele.', 1600.00, 45, 0],
            ['Fios de Sustentação', 'fios-de-sustentacao', 'Efeito lifting discreto com fios absorvíveis de sustentação.', 'Reposicionamento suave dos tecidos faciais com fios absorvíveis, associado ao estímulo de colágeno para um contorno mais definido.', 4500.00, 90, 0],
        ];
        $exists = $pdo->prepare('SELECT COUNT(*) FROM procedures WHERE slug = ?');
        $insert = $pdo->prepare(
            'INSERT INTO procedures (category_id, specialty_id, name, slug, short_description, description, price, duration_minutes, status, featured)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($hof as [$name, $slug, $short, $desc, $price, $duration, $featured]) {
            $exists->execute([$slug]);
            if ((int) $exists->fetchColumn() > 0) {
                continue;
            }
            $insert->execute([(int) $categoryId, (int) $specialtyId, $name, $slug, $short, $desc, $price, $duration, 'active', $featured]);
        }
    };

    // Cliente demonstrativo da área "Minha Consulta" (dados fictícios):
    // Clara Bittencourt, facetas, contrato com sinal pago e saldo restante.
    // Código conhecido apenas para apresentação: SMILE-DEMO2026.
    $ensureClientDemo = static function () use ($pdo): void {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM appointment_requests WHERE request_code = ?');
        $exists->execute(['SMILE-DEMO2026']);
        if ((int) $exists->fetchColumn() > 0) {
            return;
        }
        $stmt = $pdo->prepare(
            "SELECT p.id AS patient_id, p.name, p.phone, p.email,
                    a.id AS appointment_id, a.professional_id, a.procedure_id,
                    a.appointment_date, a.start_time
             FROM patients p
             INNER JOIN appointments a ON a.patient_id = p.id
             INNER JOIN procedures pr ON pr.id = a.procedure_id AND pr.slug = 'facetas'
             INNER JOIN revenue_contracts c ON c.appointment_id = a.id
             WHERE p.email = 'clara.bittencourt@exemplo.com'
             ORDER BY a.id DESC LIMIT 1"
        );
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return; // banco ainda vazio: seed completo chama de novo ao final
        }
        $pdo->prepare(
            'INSERT INTO appointment_requests
             (request_code, procedure_id, preferred_professional_id, patient_name, patient_phone, patient_email, preferred_date, preferred_time, notes, status, appointment_id, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
        )->execute([
            'SMILE-DEMO2026',
            (int) $row['procedure_id'],
            (int) $row['professional_id'],
            $row['name'],
            $row['phone'],
            $row['email'],
            $row['appointment_date'],
            substr((string) $row['start_time'], 0, 5),
            'Cliente demonstrativo da área Minha Consulta (dados fictícios).',
            'approved',
            (int) $row['appointment_id'],
        ]);
    };

    $count = (int) $pdo->query('SELECT COUNT(*) FROM specialties')->fetchColumn();
    if ($count > 0) {
        $ensureHof();
        $ensureClientDemo();
        return;
    }

    // 1. Especialidades
    $specialties = [
        ['Odontologia Geral & Prevenção', 'odontologia-geral', 'Diagnóstico digital de precisão e saúde bucal integral.', 'Avaliação tridimensional, profilaxia ultrassônica e odontologia minimamente invasiva.', 1],
        ['Ortodontia Digital', 'ortodontia', 'Alinhamento harmônico com planejamento computadorizado.', 'Alinhadores invisíveis e mecânica ortodôntica estética de alta precisão.', 2],
        ['Estética Dental & Lentes', 'estetica-dental', 'Arquitetura do sorriso com naturalidade e luminosidade.', 'Laminados cerâmicos artesanais, facetas ultrafinas e clareamento supervisionado.', 3],
        ['Implantodontia & Reabilitação', 'implantodontia', 'Reconstrução estrutural guiada por tomografia 3D.', 'Implantes suíços, cirurgia guiada sem cortes extensos e próteses em zircônia.', 4],
        ['Cirurgia, Periodontia & HOF', 'especialidades-avancadas', 'Microcirurgia, endodontia microscópica e equilíbrio facial.', 'Cirurgias avançadas, plástica gengival, endodontia e harmonização orofacial discreta.', 5],
    ];

    $stmtSpec = $pdo->prepare('INSERT INTO specialties (name, slug, subtitle, description, sort_order) VALUES (?, ?, ?, ?, ?)');
    foreach ($specialties as $s) {
        $stmtSpec->execute($s);
    }

    // 2. Categorias de Procedimentos
    $categories = [
        ['Odontologia Geral', 'odontologia-geral', 'Cuidados essenciais com precisão diagnóstica.', 1],
        ['Ortodontia', 'ortodontia', 'Movimentação dentária planejada digitalmente.', 2],
        ['Estética Dental', 'estetica-dental', 'Design personalizado do sorriso com acabamento artesanal.', 3],
        ['Implantodontia', 'implantodontia', 'Reabilitação oral definitiva de alta estabilidade.', 4],
        ['Especialidades Adicionais', 'especialidades-adicionais', 'Cirurgia, periodontia, endodontia e harmonização.', 5],
    ];
    $stmtCat = $pdo->prepare('INSERT INTO procedure_categories (name, slug, description, sort_order) VALUES (?, ?, ?, ?)');
    foreach ($categories as $c) {
        $stmtCat->execute($c);
    }

    // 3. Profissionais (100% fictícios)
    $professionals = [
        [3, 'Dra. Helena Vasconcelos', 'Diretora Clínica · Estética Dental', 'Mestre em Prótese e Estética pela USP (fictício). Dedicada ao design de sorrisos naturais com cerâmicas ultrafinas.', 'CRO-SP 001420', '(11) 99110-1001', 'helena.vasconcelos@clinicasmile.example', '[1,2,3,4,5]', '08:30', '18:30', '12:30', '13:30', '#D6C09A', 'active'],
        [4, 'Dr. Henrique Alencastro', 'Implantodontista & Reabilitador Oral', 'Especialista em cirurgia guiada 3D e reabilitações complexas em zircônia monolítica.', 'CRO-SP 002815', '(11) 99110-1002', 'henrique.alencastro@clinicasmile.example', '[1,2,3,4,5]', '09:00', '18:00', '13:00', '14:00', '#B89A62', 'active'],
        [2, 'Dra. Camila Montenegro', 'Ortodontista Digital', 'Referência em alinhadores transparentes e planejamento ortodôntico com escaneamento intraoral.', 'CRO-SP 003390', '(11) 99110-1003', 'camila.montenegro@clinicasmile.example', '[1,2,3,4,6]', '08:30', '17:30', '12:30', '13:30', '#8FB8B0', 'active'],
        [5, 'Dr. Rafael Nogueira', 'Cirurgião Bucomaxilofacial & HOF', 'Atuação focada em cirurgias minimamente invasivas, enxertos e harmonização facial sutil.', 'CRO-SP 004128', '(11) 99110-1004', 'rafael.nogueira@clinicasmile.example', '[2,3,4,5]', '09:00', '19:00', '13:00', '14:00', '#A894C9', 'active'],
        [1, 'Dra. Beatriz Monteiro', 'Clínica Geral & Periodontia', 'Especialista em odontologia preventiva, microscopia periodontal e conforto clínico.', 'CRO-SP 005012', '(11) 99110-1005', 'beatriz.monteiro@clinicasmile.example', '[1,2,3,4,5,6]', '08:30', '18:00', '12:00', '13:00', '#C98F8F', 'active'],
    ];
    $stmtProf = $pdo->prepare(
        'INSERT INTO professionals (specialty_id, name, title, bio, cro_code, phone, email, work_days, work_start, work_end, lunch_start, lunch_end, accent_color, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($professionals as $pr) {
        $stmtProf->execute($pr);
    }

    // 4. Procedimentos (Todos do escopo obrigatório)
    $procedures = [
        // Odontologia Geral (cat 1, spec 1)
        [1, 1, 'Avaliação Odontológica Digital', 'avaliacao-odontologica', 'Check-up 3D com escaneamento intraoral e protocolo fotográfico.', 'Consulta inicial completa com escaneamento óptico de alta definição, fotografia de estúdio e plano de cuidados personalizado.', 480.00, 60, 'active', 1],
        [1, 1, 'Limpeza Ultrassônica (Profilaxia)', 'limpeza', 'Remoção delicada de biofilme e polimento a jato de bicarbonato.', 'Terapia preventiva com ultrassom piezoelétrico aquecido e jato de eritritol para máximo conforto.', 520.00, 45, 'active', 0],
        [1, 1, 'Restaurações Estéticas', 'restauracoes', 'Reconstrução anatômica em resina nano-híbrida imperceptível.', 'Restaurações miméticas com estratificação cromática que respeitam a transparência natural do esmalte.', 780.00, 60, 'active', 0],
        [1, 1, 'Extrações Minimamente Invasivas', 'extracao-dentaria', 'Remoção atraumática com preservação alveolar.', 'Procedimento planejado com analgesia avançada e técnica atraumática para rápida recuperação tecidual.', 950.00, 60, 'active', 0],

        // Ortodontia (cat 2, spec 2)
        [2, 2, 'Alinhadores Transparentes', 'alinhadores', 'Movimentação discreta com placas removíveis impressas em 3D.', 'Planejamento ortodôntico virtual quadro a quadro com alinhadores sob medida e acompanhamento periódico.', 11500.00, 60, 'active', 1],
        [2, 2, 'Aparelho Fixo Estético', 'aparelho-fixo', 'Bráquetes em safira translúcida com sistema autoligado.', 'Tratamento ortodôntico de precisão com componentes translúcidos de baixo atrito e visual discreto.', 4800.00, 60, 'active', 0],
        [2, 2, 'Aparelho Móvel & Contenção', 'aparelho-movel', 'Dispositivos removíveis ortopédicos e de contenção pós-tratamento.', 'Confecção digital de placas de contenção e aparelhos ortopédicos personalizados.', 1850.00, 45, 'active', 0],

        // Estética Dental (cat 3, spec 3)
        [3, 3, 'Lentes Dentais em Porcelana', 'lentes-dentais', 'Laminados cerâmicos ultrafinos de alta translucidez.', 'Escultura cerâmica artesanal com preparo conservador, respeitando proporções faciais e harmonia labial.', 8000.00, 90, 'active', 1],
        [3, 3, 'Facetas Cerâmicas Artesanais', 'facetas', 'Revestimento estético personalizado para forma e cor.', 'Facetas em dissilicato de lítio confeccionadas em laboratório parceiro de alta joalheria dental.', 6400.00, 90, 'active', 1],
        [3, 3, 'Clareamento Dental Signature', 'clareamento', 'Protocolo combinado em consultório e moldeiras supervisionadas.', 'Clareamento com dessensibilização prévia e controle espectrofotométrico de tonalidade.', 2200.00, 60, 'active', 1],

        // Implantodontia (cat 4, spec 4)
        [4, 4, 'Implantes Guiados 3D', 'implantes', 'Instalação de implantes com guia cirúrgico impresso por tomografia.', 'Cirurgia de alta previsibilidade para reposição unitária ou múltipla com mínimo desconforto pós-operatório.', 5800.00, 90, 'active', 1],
        [4, 4, 'Próteses em Zircônia', 'proteses', 'Coroas e protocolos livres de metal com estética natural.', 'Reabilitação protética CAD/CAM em zircônia multicamadas de alta resistência e fidelidade óptica.', 4200.00, 60, 'active', 0],

        // Especialidades Adicionais (cat 5, spec 5)
        [5, 5, 'Cirurgias Odontológicas Avançadas', 'cirurgias-odontologicas', 'Remoção de sisos inclusos, enxertos ósseos e frenectomias.', 'Ambiente cirúrgico equipado com monitorização contínua e protocolos de recuperação acelerada.', 2400.00, 90, 'active', 0],
        [5, 1, 'Periodontia & Plástica Gengival', 'periodontia', 'Contorno gengival harmônico e tratamento periodontal profundo.', 'Microcirurgia plástica para nivelamento estético do sorriso e manutenção da saúde dos tecidos de suporte.', 2100.00, 60, 'active', 0],
        [5, 1, 'Endodontia Microscópica', 'endodontia', 'Tratamento de canal com magnificação óptica em sessão única.', 'Precisão microscópica e instrumentação rotatória computadorizada para máxima preservação dental.', 1900.00, 90, 'active', 0],
        [5, 5, 'Harmonização Facial Discreta', 'harmonizacao-facial', 'Bioestimuladores de colágeno e equilíbrio do terço inferior.', 'Abordagem anatômica sutil focada em naturalidade, sustentação e integração com a estética do sorriso.', 3600.00, 60, 'active', 1],
    ];
    $stmtProc = $pdo->prepare(
        'INSERT INTO procedures (category_id, specialty_id, name, slug, short_description, description, price, duration_minutes, status, featured)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($procedures as $p) {
        $stmtProc->execute($p);
    }

    // 5. Pacientes (100% fictícios)
    $patients = [
        ['Arthur Pendelton', '1986-04-14', '(11) 99812-3001', 'arthur.pendelton@exemplo.com', 'Preferência por horários matutinos.', 'active'],
        ['Clara Bittencourt', '1991-09-22', '(11) 99812-3002', 'clara.bittencourt@exemplo.com', 'Interessada em protocolo estético completo.', 'active'],
        ['Eduardo Albuquerque', '1979-11-03', '(11) 99812-3003', 'eduardo.albuquerque@exemplo.com', 'Acompanhamento semestral de implantes.', 'active'],
        ['Sofia Valença', '1995-02-18', '(11) 99812-3004', 'sofia.valenca@exemplo.com', 'Paciente em uso de alinhadores digitais.', 'active'],
        ['Lívia Mendonça', '1988-07-30', '(11) 99812-3005', 'livia.mendonca@exemplo.com', 'Sensibilidade leve — protocolo suave.', 'active'],
        ['Gustavo Cavalcanti', '1983-12-09', '(11) 99812-3006', 'gustavo.cavalcanti@exemplo.com', 'Executivo com agenda flexível às sextas.', 'active'],
        ['Mariana Ferraz', '1993-05-25', '(11) 99812-3007', 'mariana.ferraz@exemplo.com', 'Retorno anual de clareamento.', 'active'],
        ['Felipe Santoro', '1976-08-11', '(11) 99812-3008', 'felipe.santoro@exemplo.com', 'Planejamento de prótese em zircônia.', 'active'],
        ['Isabela Moura', '1990-01-19', '(11) 99812-3009', 'isabela.moura@exemplo.com', 'Harmonização orofacial em acompanhamento.', 'active'],
        ['Rodrigo Tavares', '1984-06-07', '(11) 99812-3010', 'rodrigo.tavares@exemplo.com', 'Avaliação inicial concluída.', 'active'],
    ];
    $stmtPat = $pdo->prepare('INSERT INTO patients (name, birth_date, phone, email, notes, status) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($patients as $pt) {
        $stmtPat->execute($pt);
    }

    // 6. Categorias Financeiras
    $finCats = [
        ['Procedimentos Estéticos', 'revenue'],
        ['Reabilitação & Implantes', 'revenue'],
        ['Ortodontia Digital', 'revenue'],
        ['Odontologia Preventiva & Clínica', 'revenue'],
        ['Laboratório de Prótese & Cerâmica', 'expense'],
        ['Insumos & Materiais Clínicos', 'expense'],
        ['Infraestrutura & Concierge', 'expense'],
        ['Tecnologia & Equipamentos', 'expense'],
        ['Marketing & Experiência', 'expense'],
    ];
    $stmtFc = $pdo->prepare('INSERT INTO financial_categories (name, type) VALUES (?, ?)');
    foreach ($finCats as $fc) {
        $stmtFc->execute($fc);
    }

    // 7. Agendamentos coerentes em torno da data atual
    $today = new DateTimeImmutable('today');
    $dMinus10 = $today->modify('-10 days')->format('Y-m-d');
    $dMinus5  = $today->modify('-5 days')->format('Y-m-d');
    $dMinus2  = $today->modify('-2 days')->format('Y-m-d');
    $dToday   = $today->format('Y-m-d');
    $dPlus1   = $today->modify('+1 day')->format('Y-m-d');
    $dPlus2   = $today->modify('+2 days')->format('Y-m-d');
    $dPlus4   = $today->modify('+4 days')->format('Y-m-d');

    $appointments = [
        // Passado recente (concluídos / ausência / cancelado)
        [1, 1, 8,  $dMinus10, '09:00', '10:30', 90, 'completed', 'admin', 'Prova de mock-up e registro fotográfico.'],
        [3, 2, 11, $dMinus10, '10:30', '12:00', 90, 'completed', 'admin', 'Instalação guiada concluída sem intercorrências.'],
        [4, 3, 5,  $dMinus5,  '14:00', '15:00', 60, 'completed', 'admin', 'Entrega do primeiro lote de alinhadores.'],
        [5, 5, 2,  $dMinus5,  '11:00', '11:45', 45, 'completed', 'website', 'Profilaxia ultrassônica.'],
        [7, 1, 10, $dMinus2,  '15:00', '16:00', 60, 'no_show',   'admin', 'Paciente avisou imprevisto após horário.'],
        [6, 4, 16, $dMinus2,  '16:30', '17:30', 60, 'cancelled', 'admin', 'Remarcado a pedido do paciente.'],

        // Hoje
        [2, 1, 9,  $dToday, '09:00', '10:30', 90, 'confirmed', 'admin', 'Moldagem digital para facetas cerâmicas.'],
        [8, 2, 12, $dToday, '11:00', '12:00', 60, 'confirmed', 'admin', 'Prova de estrutura em zircônia.'],
        [9, 4, 16, $dToday, '15:00', '16:00', 60, 'confirmed', 'website', 'Sessão de bioestimulador.'],
        [10, 5, 1, $dToday, '16:30', '17:30', 60, 'pending',   'website', 'Aguardando confirmação final por WhatsApp.'],

        // Próximos dias
        [1, 1, 8,  $dPlus1, '10:00', '11:30', 90, 'confirmed', 'admin', 'Cimentação definitiva das lentes dentais.'],
        [4, 3, 5,  $dPlus1, '14:30', '15:30', 60, 'confirmed', 'admin', 'Revisão ortodôntica mensal.'],
        [6, 5, 2,  $dPlus2, '09:30', '10:15', 45, 'confirmed', 'admin', 'Manutenção preventiva semestral.'],
        [2, 1, 10, $dPlus4, '11:00', '12:00', 60, 'pending',   'admin', 'Sessão de clareamento complementar.'],
    ];

    $stmtAppt = $pdo->prepare(
        'INSERT INTO appointments (patient_id, professional_id, procedure_id, appointment_date, start_time, end_time, duration_minutes, status, source, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($appointments as $ap) {
        $stmtAppt->execute($ap);
    }

    // 8. Bloqueios de Agenda
    $stmtBlock = $pdo->prepare('INSERT INTO schedule_blocks (professional_id, block_date, start_time, end_time, reason) VALUES (?, ?, ?, ?, ?)');
    $stmtBlock->execute([1, $dToday, '14:00', '15:00', 'Reunião Clínica & Revisão de Casos Cerâmicos']);
    $stmtBlock->execute([null, $dPlus2, '12:00', '13:30', 'Manutenção Preventiva do Scanner Intraoral 3D']);

    // 9. Solicitações do Site (Pendentes para o avaliador testar aprovação/conflito!)
    $stmtReq = $pdo->prepare(
        'INSERT INTO appointment_requests (request_code, procedure_id, preferred_professional_id, patient_name, patient_phone, patient_email, preferred_date, preferred_time, notes, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtReq->execute(['SM-9041A2', 8, 1, 'Valentina Rezende', '(11) 99741-2201', 'valentina.rezende@exemplo.com', $dPlus1, '15:30', 'Gostaria de avaliação para lentes dentais ultrafinas.', 'pending']);
    $stmtReq->execute(['SM-9041B8', 5, 3, 'Lucas Andrade', '(11) 99741-2202', 'lucas.andrade@exemplo.com', $dPlus2, '10:30', 'Interesse em alinhadores transparentes.', 'pending']);
    $stmtReq->execute(['SM-9041C4', 1, null, 'Camille Laurent', '(11) 99741-2203', 'camille.laurent@exemplo.com', $dPlus4, '09:30', 'Primeira consulta de avaliação 3D.', 'pending']);

    // 10. Contratos Financeiros + Pagamentos (Incluindo exemplo exato R$ 8.000 -> R$ 2.000 + R$ 1.500 = R$ 3.500 recebido / R$ 4.500 pendente)
    $m0 = $today->format('Y-m-d');
    $m1 = $today->modify('-1 month')->format('Y-m-d');
    $m2 = $today->modify('-2 months')->format('Y-m-d');
    $m3 = $today->modify('-3 months')->format('Y-m-d');

    // Caso de referência exato do enunciado: R$ 8.000,00 com dois pagamentos parciais (R$ 2.000 + R$ 1.500)
    $c1 = FinancialService::createContract([
        'patient_id' => 1,
        'appointment_id' => 1,
        'procedure_id' => 8,
        'category_id' => 1,
        'description' => 'Lentes Dentais em Porcelana — Protocolo Superior',
        'contracted_amount' => 8000.00,
        'payment_method_planned' => 'pix',
        'installments_count' => 4,
        'contract_date' => $dMinus10,
        'notes' => 'Tratamento em execução — parcelamento acordado em 4 etapas.',
        'initial_payment' => 0,
    ]);
    FinancialService::recordPayment($c1, 2000.00, $dMinus10, 'pix', null, 'Primeiro pagamento (sinal de planejamento 3D)');
    FinancialService::recordPayment($c1, 1500.00, $dMinus2, 'card', null, 'Segundo pagamento (etapa de mock-up)');

    // Outros contratos reais ao longo dos últimos meses
    $c2 = FinancialService::createContract([
        'patient_id' => 3,
        'appointment_id' => 2,
        'procedure_id' => 11,
        'category_id' => 2,
        'description' => 'Implantes Guiados 3D — Reabilitação Bilateral',
        'contracted_amount' => 11600.00,
        'payment_method_planned' => 'transfer',
        'installments_count' => 4,
        'contract_date' => $m1,
        'initial_payment' => 5800.00,
    ]);
    FinancialService::recordPayment($c2, 2900.00, $dMinus5, 'transfer', null, 'Parcela intermediária recebida');

    $c3 = FinancialService::createContract([
        'patient_id' => 4,
        'appointment_id' => 3,
        'procedure_id' => 5,
        'category_id' => 3,
        'description' => 'Alinhadores Transparentes — Plano Completo',
        'contracted_amount' => 11500.00,
        'payment_method_planned' => 'card',
        'installments_count' => 6,
        'contract_date' => $m2,
        'initial_payment' => 11500.00,
    ]);

    FinancialService::createContract([
        'patient_id' => 2,
        'appointment_id' => 7,
        'procedure_id' => 9,
        'category_id' => 1,
        'description' => 'Facetas Cerâmicas Artesanais — 6 elementos',
        'contracted_amount' => 6400.00,
        'payment_method_planned' => 'pix',
        'installments_count' => 2,
        'contract_date' => $dToday,
        'initial_payment' => 3200.00,
    ]);

    FinancialService::createContract([
        'patient_id' => 5,
        'appointment_id' => 4,
        'procedure_id' => 2,
        'category_id' => 4,
        'description' => 'Profilaxia Ultrassônica & Diagnóstico',
        'contracted_amount' => 520.00,
        'payment_method_planned' => 'pix',
        'installments_count' => 1,
        'contract_date' => $dMinus5,
        'initial_payment' => 520.00,
    ]);

    FinancialService::createContract([
        'patient_id' => 7,
        'procedure_id' => 10,
        'category_id' => 1,
        'description' => 'Clareamento Dental Signature',
        'contracted_amount' => 2200.00,
        'payment_method_planned' => 'card',
        'installments_count' => 2,
        'contract_date' => $m3,
        'initial_payment' => 2200.00,
    ]);

    // 11. Despesas (Pagas e A Pagar)
    $expenses = [
        [5, 'Laboratório Cerâmico — Lote Lentes & Facetas', $dMinus5, $dMinus5, 2450.00, 'transfer', 'paid', $dMinus5, 'Nota fiscal demonstrativa #401'],
        [6, 'Insumos Estéreis & Resinas Nano-Híbridas', $dMinus2, $dMinus2, 1380.00, 'card', 'paid', $dMinus2, 'Reposição mensal'],
        [7, 'Concierge, Café Especial & Amenidades', $dToday, $dToday, 640.00, 'pix', 'paid', $dToday, 'Experiência do lounge'],
        [7, 'Locação & Condomínio Jardins (Mês Atual)', $m0, $today->modify('+5 days')->format('Y-m-d'), 6800.00, 'transfer', 'pending', null, 'Vencimento programado'],
        [8, 'Calibração Anual Tomógrafo & Scanner 3D', $m1, $m1, 3100.00, 'transfer', 'paid', $m1, 'Manutenção preventiva'],
        [5, 'Componentes Protéticos em Titânio & Zircônia', $m1, $m1, 2900.00, 'pix', 'paid', $m1, 'Pedido cirúrgico'],
        [9, 'Editorial Fotográfico & Presença Digital', $m2, $m2, 2600.00, 'card', 'paid', $m2, 'Campanha institucional'],
        [7, 'Infraestrutura Clínica Jardins (Mês -2)', $m2, $m2, 6800.00, 'transfer', 'paid', $m2, 'Despesa fixa'],
        [6, 'Materiais Cirúrgicos & Esterilização (Mês -3)', $m3, $m3, 1950.00, 'pix', 'paid', $m3, 'Reposição trimestral'],
        [8, 'Licenças Software Planejamento 3D (A Pagar)', $dToday, $today->modify('+10 days')->format('Y-m-d'), 1250.00, 'card', 'pending', null, 'Renovação mensal'],
    ];

    $stmtExp = $pdo->prepare(
        'INSERT INTO expenses (category_id, description, expense_date, due_date, amount, payment_method, status, paid_at, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($expenses as $ex) {
        $stmtExp->execute($ex);
    }

    // 12. Harmonização orofacial (HOF) — mesmos 5 protocolos do banco populado
    $ensureHof();

    // 13. Cliente demonstrativo da área Minha Consulta
    $ensureClientDemo();
};
