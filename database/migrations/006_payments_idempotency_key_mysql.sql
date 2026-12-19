-- 006: chave de idempotencia do pagamento (ver versao SQLite).
-- Guarda de information_schema: reexecutar nao falha se a coluna ja
-- existir (DDL no MySQL faz commit implicito antes do registro).
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'idempotency_key');
SET @sql := IF(@col = 0, 'ALTER TABLE payments ADD COLUMN idempotency_key VARCHAR(64) NULL, ADD UNIQUE INDEX uq_payments_idempotency_key (idempotency_key)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
