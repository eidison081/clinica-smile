-- 004: janelas de rate limit persistentes e concorrentes (contato e
-- Minha Consulta). Uma linha por chave: bucket_key e o SHA-256 de
-- "scope|identificador" (IP, e-mail ou codigo de acompanhamento nunca
-- sao gravados em texto). Janela fixa: window_started_at marca o inicio
-- e attempt_count conta as tentativas dentro dela, com upsert atomico
-- (INSERT ... ON DUPLICATE KEY UPDATE) em RateLimitService.
CREATE TABLE IF NOT EXISTS rate_limit_windows (
    bucket_key CHAR(64) NOT NULL PRIMARY KEY,
    scope VARCHAR(40) NOT NULL,
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_rate_limit_scope_window (scope, window_started_at),
    INDEX idx_rate_limit_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
