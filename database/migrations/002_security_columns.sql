-- ============================================================
-- PRESTIGE MOTORS — Security Column Migration
-- Topic: Fake Data Prevention with Conventional Cryptotools
--
-- Run ONCE against ecommerce_db.
-- Safe to re-run: all statements use IF NOT EXISTS / IGNORE.
-- No existing columns are removed or modified.
-- ============================================================

-- 1. DIGITAL SIGNATURE COLUMN
--    Stores the HMAC-SHA256 hex digest (64 chars) that seals
--    order_id, user_id, total, and created_at at placement time.
--    NULL means the order was created before this migration.
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS signature VARCHAR(64) NULL DEFAULT NULL
        COMMENT 'HMAC-SHA256 order integrity signature';

-- 2. ENCRYPTED SHIPPING ADDRESS  (AES-256-CBC ciphertext, base64)
--    Sensitive personally-identifiable data is never stored as
--    plaintext.  TEXT is used because base64 of a long address
--    can exceed 255 chars.
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS shipping_address_encrypted TEXT NULL DEFAULT NULL
        COMMENT 'AES-256-CBC encrypted shipping address (base64)';

-- 3. INITIALISATION VECTOR for AES-256-CBC
--    16 random bytes base64-encoded = 24 chars; VARCHAR(64) is safe.
--    The IV is not secret but must be stored alongside the ciphertext.
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS shipping_iv VARCHAR(64) NULL DEFAULT NULL
        COMMENT 'AES-256-CBC IV for shipping_address_encrypted (base64)';

-- ── Verification query (optional, run to confirm columns exist) ──
-- SHOW COLUMNS FROM orders;
