-- 005: FKs e indices das tabelas auxiliares da area do cliente
-- (client_*) para appointment_requests, compativel com bancos ja
-- existentes e reexecutavel apos falha parcial (DDL no MySQL faz
-- commit implicito, entao cada passo confere information_schema
-- antes de alterar). Linhas orfas (request_id sem solicitacao
-- correspondente, inalcancaveis pela aplicacao) sao removidas antes
-- da FK. request_id antigo era BIGINT UNSIGNED e a FK exige o mesmo
-- tipo de appointment_requests.id, INT UNSIGNED, dai o MODIFY
-- condicional. Sem servidor MySQL neste ambiente: SQL revisado
-- manualmente.

CREATE TABLE IF NOT EXISTS client_treatment_steps (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL, description TEXT NULL, scheduled_date DATE NULL, scheduled_time VARCHAR(5) NULL, professional_name VARCHAR(190) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'pending', sort_order INT NOT NULL DEFAULT 0, approved_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cts_request (request_id, sort_order), CONSTRAINT fk_cts_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DELETE orphan FROM client_treatment_steps orphan LEFT JOIN appointment_requests req ON req.id = orphan.request_id WHERE req.id IS NULL;
SET @needs = (SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'client_treatment_steps' AND c.COLUMN_NAME = 'request_id' AND c.COLUMN_TYPE NOT IN ('int unsigned', 'int(10) unsigned') AND NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_treatment_steps' AND tc.CONSTRAINT_NAME = 'fk_cts_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY'));
SET @sql = IF(@needs > 0, 'ALTER TABLE client_treatment_steps MODIFY request_id INT UNSIGNED NOT NULL', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME = 'client_treatment_steps' AND s.INDEX_NAME = 'idx_cts_request');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_treatment_steps ADD INDEX idx_cts_request (request_id, sort_order)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_treatment_steps' AND tc.CONSTRAINT_NAME = 'fk_cts_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_treatment_steps ADD CONSTRAINT fk_cts_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS client_documents (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, verification_code VARCHAR(60) NOT NULL UNIQUE, issued_date DATE NOT NULL, professional_name VARCHAR(190) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cd_request (request_id), CONSTRAINT fk_cd_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DELETE orphan FROM client_documents orphan LEFT JOIN appointment_requests req ON req.id = orphan.request_id WHERE req.id IS NULL;
SET @needs = (SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'client_documents' AND c.COLUMN_NAME = 'request_id' AND c.COLUMN_TYPE NOT IN ('int unsigned', 'int(10) unsigned') AND NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_documents' AND tc.CONSTRAINT_NAME = 'fk_cd_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY'));
SET @sql = IF(@needs > 0, 'ALTER TABLE client_documents MODIFY request_id INT UNSIGNED NOT NULL', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME = 'client_documents' AND s.INDEX_NAME = 'idx_cd_request');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_documents ADD INDEX idx_cd_request (request_id)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_documents' AND tc.CONSTRAINT_NAME = 'fk_cd_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_documents ADD CONSTRAINT fk_cd_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS client_checklist_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, item_key VARCHAR(60) NOT NULL, label VARCHAR(255) NOT NULL, done TINYINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_cci (request_id, item_key), INDEX idx_cci_request (request_id), CONSTRAINT fk_cci_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DELETE orphan FROM client_checklist_items orphan LEFT JOIN appointment_requests req ON req.id = orphan.request_id WHERE req.id IS NULL;
SET @needs = (SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'client_checklist_items' AND c.COLUMN_NAME = 'request_id' AND c.COLUMN_TYPE NOT IN ('int unsigned', 'int(10) unsigned') AND NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_checklist_items' AND tc.CONSTRAINT_NAME = 'fk_cci_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY'));
SET @sql = IF(@needs > 0, 'ALTER TABLE client_checklist_items MODIFY request_id INT UNSIGNED NOT NULL', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME = 'client_checklist_items' AND s.INDEX_NAME = 'idx_cci_request');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_checklist_items ADD INDEX idx_cci_request (request_id)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_checklist_items' AND tc.CONSTRAINT_NAME = 'fk_cci_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_checklist_items ADD CONSTRAINT fk_cci_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS client_reviews (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL, rating INT NOT NULL, comment TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_cr_request (request_id), CONSTRAINT fk_cr_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DELETE orphan FROM client_reviews orphan LEFT JOIN appointment_requests req ON req.id = orphan.request_id WHERE req.id IS NULL;
SET @needs = (SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'client_reviews' AND c.COLUMN_NAME = 'request_id' AND c.COLUMN_TYPE NOT IN ('int unsigned', 'int(10) unsigned') AND NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_reviews' AND tc.CONSTRAINT_NAME = 'fk_cr_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY'));
SET @sql = IF(@needs > 0, 'ALTER TABLE client_reviews MODIFY request_id INT UNSIGNED NOT NULL', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME = 'client_reviews' AND s.INDEX_NAME = 'idx_cr_request');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_reviews ADD INDEX idx_cr_request (request_id)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @needs = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = 'client_reviews' AND tc.CONSTRAINT_NAME = 'fk_cr_request' AND tc.CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql = IF(@needs = 0, 'ALTER TABLE client_reviews ADD CONSTRAINT fk_cr_request FOREIGN KEY (request_id) REFERENCES appointment_requests(id) ON DELETE CASCADE ON UPDATE CASCADE', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
