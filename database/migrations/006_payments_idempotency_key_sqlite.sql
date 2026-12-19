-- 006: chave de idempotencia do pagamento. Reenvio do mesmo formulario
-- (duplo clique, refresh, retry) nao duplica o lancamento: a chave e
-- unica quando presente; pagamentos antigos/sem chave ficam NULL.
ALTER TABLE payments ADD COLUMN idempotency_key TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS uq_payments_idempotency_key
    ON payments(idempotency_key) WHERE idempotency_key IS NOT NULL;
