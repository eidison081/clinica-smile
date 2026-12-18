-- 005: FKs e indices das tabelas auxiliares da area do cliente
-- (client_*) para appointment_requests. SQLite nao adiciona FK com
-- ALTER TABLE, entao cada tabela e reconstruida preservando ids e
-- dados. Linhas orfas (request_id sem solicitacao correspondente,
-- inalcancaveis pela aplicacao) sao descartadas na copia, pois
-- impediriam a FK. Tudo numa unica transacao: falha no meio desfaz
-- tudo e nenhuma tabela fica removida. Reexecutavel sem dano.
-- Convencao do runner (Database::runMigrations): arquivo que abre a
-- propria transacao com BEGIN e executado como esta, sem transacao
-- externa, para os PRAGMAs valerem antes do BEGIN.
PRAGMA foreign_keys = OFF;

BEGIN IMMEDIATE;

CREATE TABLE IF NOT EXISTS client_treatment_steps (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    description TEXT DEFAULT '',
    scheduled_date TEXT NULL,
    scheduled_time TEXT NULL,
    professional_name TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('done', 'current', 'pending')),
    sort_order INTEGER NOT NULL DEFAULT 0,
    approved_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cts_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

DROP TABLE IF EXISTS client_treatment_steps_fk_new;

CREATE TABLE client_treatment_steps_fk_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    description TEXT DEFAULT '',
    scheduled_date TEXT NULL,
    scheduled_time TEXT NULL,
    professional_name TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('done', 'current', 'pending')),
    sort_order INTEGER NOT NULL DEFAULT 0,
    approved_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cts_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO client_treatment_steps_fk_new (id, request_id, title, description, scheduled_date, scheduled_time, professional_name, status, sort_order, approved_at, created_at)
SELECT id, request_id, title, description, scheduled_date, scheduled_time, professional_name, status, sort_order, approved_at, created_at
FROM client_treatment_steps
WHERE EXISTS (SELECT 1 FROM appointment_requests WHERE appointment_requests.id = client_treatment_steps.request_id);

DROP TABLE client_treatment_steps;

ALTER TABLE client_treatment_steps_fk_new RENAME TO client_treatment_steps;

CREATE INDEX IF NOT EXISTS idx_cts_request ON client_treatment_steps(request_id, sort_order);

CREATE TABLE IF NOT EXISTS client_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    type TEXT NOT NULL,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    verification_code TEXT NOT NULL UNIQUE,
    issued_date TEXT NOT NULL,
    professional_name TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cd_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

DROP TABLE IF EXISTS client_documents_fk_new;

CREATE TABLE client_documents_fk_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    type TEXT NOT NULL,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    verification_code TEXT NOT NULL UNIQUE,
    issued_date TEXT NOT NULL,
    professional_name TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cd_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO client_documents_fk_new (id, request_id, type, title, body, verification_code, issued_date, professional_name, created_at)
SELECT id, request_id, type, title, body, verification_code, issued_date, professional_name, created_at
FROM client_documents
WHERE EXISTS (SELECT 1 FROM appointment_requests WHERE appointment_requests.id = client_documents.request_id);

DROP TABLE client_documents;

ALTER TABLE client_documents_fk_new RENAME TO client_documents;

CREATE INDEX IF NOT EXISTS idx_cd_request ON client_documents(request_id);

CREATE TABLE IF NOT EXISTS client_checklist_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    item_key TEXT NOT NULL,
    label TEXT NOT NULL,
    done INTEGER NOT NULL DEFAULT 0 CHECK (done IN (0, 1)),
    sort_order INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(request_id, item_key),
    CONSTRAINT fk_cci_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

DROP TABLE IF EXISTS client_checklist_items_fk_new;

CREATE TABLE client_checklist_items_fk_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    item_key TEXT NOT NULL,
    label TEXT NOT NULL,
    done INTEGER NOT NULL DEFAULT 0 CHECK (done IN (0, 1)),
    sort_order INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(request_id, item_key),
    CONSTRAINT fk_cci_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO client_checklist_items_fk_new (id, request_id, item_key, label, done, sort_order, updated_at)
SELECT id, request_id, item_key, label, done, sort_order, updated_at
FROM client_checklist_items
WHERE EXISTS (SELECT 1 FROM appointment_requests WHERE appointment_requests.id = client_checklist_items.request_id);

DROP TABLE client_checklist_items;

ALTER TABLE client_checklist_items_fk_new RENAME TO client_checklist_items;

CREATE INDEX IF NOT EXISTS idx_cci_request ON client_checklist_items(request_id);

CREATE TABLE IF NOT EXISTS client_reviews (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cr_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

DROP TABLE IF EXISTS client_reviews_fk_new;

CREATE TABLE client_reviews_fk_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id INTEGER NOT NULL,
    rating INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cr_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE
);

INSERT INTO client_reviews_fk_new (id, request_id, rating, comment, created_at)
SELECT id, request_id, rating, comment, created_at
FROM client_reviews
WHERE EXISTS (SELECT 1 FROM appointment_requests WHERE appointment_requests.id = client_reviews.request_id);

DROP TABLE client_reviews;

ALTER TABLE client_reviews_fk_new RENAME TO client_reviews;

CREATE INDEX IF NOT EXISTS idx_cr_request ON client_reviews(request_id);

COMMIT;

PRAGMA foreign_keys = ON;
