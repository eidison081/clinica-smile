-- 004: janelas de rate limit persistentes e concorrentes (contato e
-- Minha Consulta). Uma linha por chave: bucket_key e o SHA-256 de
-- "scope|identificador" (IP, e-mail ou codigo de acompanhamento nunca
-- sao gravados em texto). Janela fixa: window_started_at marca o inicio
-- e attempt_count conta as tentativas dentro dela, com upsert atomico
-- (INSERT ... ON CONFLICT) em RateLimitService.
CREATE TABLE IF NOT EXISTS rate_limit_windows (
    bucket_key TEXT NOT NULL PRIMARY KEY,
    scope TEXT NOT NULL,
    attempt_count INTEGER NOT NULL DEFAULT 0 CHECK (attempt_count >= 0),
    window_started_at TEXT NOT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rate_limit_scope_window ON rate_limit_windows(scope, window_started_at);
CREATE INDEX IF NOT EXISTS idx_rate_limit_window ON rate_limit_windows(window_started_at);
