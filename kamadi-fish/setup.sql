-- ============================================================
-- SETUP SQL - PT Kamadi Fish Farm
-- Jalankan sekali di phpMyAdmin → kamadi_fish → tab SQL
-- ============================================================

-- ── 1. Buat tabel admins (terpisah dari users) ───────────────
CREATE TABLE IF NOT EXISTS admins (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    phone      VARCHAR(20),
    avatar     VARCHAR(255) DEFAULT NULL,
    is_active  TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── 2. Pindahkan data admin dari tabel users ke admins ────────
INSERT IGNORE INTO admins (id, name, email, password, phone, is_active, created_at)
SELECT id, name, email, password, phone, is_active, created_at
FROM users WHERE role = 'admin';

-- ── 3. Update FK payments.verified_by tetap reference users tapi
--        kita biarkan karena admin_id di admins sama dengan user_id lama
--        (data dipindah dengan id yang sama)

-- ── 4. Hapus admin dari tabel users (opsional, bisa skip dulu) ─
-- DELETE FROM users WHERE role = 'admin';
-- ALTER TABLE users DROP COLUMN role;

-- ── 5. Hapus order_items dari pesanan Midtrans ───────────────
DELETE FROM order_items
WHERE order_id IN (
    SELECT id FROM orders WHERE payment_method = 'midtrans'
);

-- ── 6. Hapus payments dari pesanan Midtrans ──────────────────
DELETE FROM payments
WHERE order_id IN (
    SELECT id FROM orders WHERE payment_method = 'midtrans'
);

-- ── 7. Hapus stock_logs dari pesanan Midtrans ────────────────
DELETE sl FROM stock_logs sl
WHERE sl.note IN (
    SELECT CONCAT('Penjualan Order #', order_number)
    FROM orders WHERE payment_method = 'midtrans'
);

-- ── 8. Hapus orders Midtrans ─────────────────────────────────
DELETE FROM orders WHERE payment_method = 'midtrans';

-- ── 9. Update enum payment_status ────────────────────────────
ALTER TABLE orders
    MODIFY COLUMN payment_status
        ENUM('pending','uploaded','verified','rejected','cancelled')
        DEFAULT 'pending';

-- ── 10. Update enum order_status ─────────────────────────────
ALTER TABLE orders
    MODIFY COLUMN order_status
        ENUM('pending','processing','ready','delivered','cancelled')
        DEFAULT 'pending';

-- ── 11. Update enum payment_method ───────────────────────────
ALTER TABLE orders
    MODIFY COLUMN payment_method
        ENUM('qris','transfer','cod')
        DEFAULT 'qris';

-- ── 12. Hapus kolom snap_token dari payments ──────────────────
ALTER TABLE payments
    DROP COLUMN IF EXISTS snap_token;

-- ── 13. Buat tabel ulasan pelanggan ──────────────────────────
CREATE TABLE IF NOT EXISTS reviews (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    order_id    INT NOT NULL,
    user_id     INT NOT NULL,
    product_id  INT,
    rating      TINYINT NOT NULL DEFAULT 5,
    comment     TEXT,
    is_approved TINYINT(1) DEFAULT 1,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)     ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)  ON DELETE SET NULL,
    UNIQUE KEY unique_review (order_id, user_id, product_id)
) ENGINE=InnoDB;

-- ── Selesai ───────────────────────────────────────────────────
