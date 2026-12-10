-- Kasir Mini — skema database
-- Impor: mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS kasir_mini_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE kasir_mini_db;

DROP TABLE IF EXISTS transaction_items;
DROP TABLE IF EXISTS transactions;
DROP TABLE IF EXISTS products;

CREATE TABLE products (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama        VARCHAR(150) NOT NULL,
    harga       INT UNSIGNED NOT NULL DEFAULT 0,
    stok        INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_products_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE transactions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode        VARCHAR(30)  NOT NULL,
    total       INT UNSIGNED NOT NULL,
    bayar       INT UNSIGNED NOT NULL,
    kembali     INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transactions_kode (kode),
    KEY idx_transactions_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE transaction_items (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transaction_id  INT UNSIGNED NOT NULL,
    product_id      INT UNSIGNED NOT NULL,
    nama_produk     VARCHAR(150) NOT NULL,
    harga           INT UNSIGNED NOT NULL,
    qty             INT UNSIGNED NOT NULL,
    subtotal        INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_items_transaction (transaction_id),
    KEY idx_items_product (product_id),
    CONSTRAINT fk_items_transaction FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE CASCADE,
    CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
    CONSTRAINT chk_items_qty CHECK (qty > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed produk contoh
INSERT INTO products (nama, harga, stok) VALUES
('Kopi Susu Gula Aren',      18000, 42),
('Americano Dingin',         15000, 35),
('Teh Melati Botol',          5000, 60),
('Air Mineral 600 ml',        4000, 80),
('Roti Bakar Keju',          15000, 18),
('Indomie Goreng Spesial',   14000, 30),
('Nasi Goreng Kampung',      25000, 15),
('Ayam Geprek + Nasi',       27000, 12),
('Kentang Goreng',           12000, 24),
('Pisang Goreng (4 pcs)',    10000,  9),
('Keripik Singkong',          8000,  6),
('Cokelat Batang',            7000,  4);
