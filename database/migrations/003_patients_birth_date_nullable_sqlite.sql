-- 003: patients.birth_date passa a aceitar NULL (paciente criado via
-- solicitação online não tem data de nascimento conhecida; nada de
-- data fictícia). SQLite não altera nulidade com ALTER TABLE, então a
-- tabela é reconstruída preservando todos os dados e ids. As FKs de
-- outras tabelas referenciam "patients" pelo nome e voltam a resolver
-- para a nova tabela após o RENAME.
PRAGMA foreign_keys = OFF;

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

PRAGMA foreign_keys = ON;
