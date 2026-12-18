-- 003: patients.birth_date passa a aceitar NULL (paciente criado via
-- solicitação online não tem data de nascimento conhecida; nada de
-- data fictícia). SQLite não altera nulidade com ALTER TABLE, então a
-- tabela é reconstruída preservando todos os dados e ids. As FKs de
-- outras tabelas referenciam "patients" pelo nome e voltam a resolver
-- para a nova tabela após o RENAME.
-- A reconstrução inteira roda numa única transação: se algo falhar no
-- meio (inclusive entre o DROP e o RENAME), o rollback mantém a
-- tabela patients original intacta — nunca fica tabela removida.
-- Convenção do runner (Database::runMigrations): arquivo que abre a
-- própria transação com BEGIN é executado como está, sem transação
-- externa, para o PRAGMA valer antes do BEGIN.
PRAGMA foreign_keys = OFF;

BEGIN IMMEDIATE;

DROP TABLE IF EXISTS patients_birth_date_nullable_new;

CREATE TABLE patients_birth_date_nullable_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    birth_date TEXT NULL,
    phone TEXT NOT NULL,
    email TEXT NOT NULL,
    notes TEXT DEFAULT '',
    status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'inactive')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO patients_birth_date_nullable_new (id, name, birth_date, phone, email, notes, status, created_at, updated_at)
SELECT id, name, birth_date, phone, email, notes, status, created_at, updated_at FROM patients;

DROP TABLE patients;

ALTER TABLE patients_birth_date_nullable_new RENAME TO patients;

COMMIT;

PRAGMA foreign_keys = ON;
