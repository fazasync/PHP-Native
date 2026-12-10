-- Inventory Barang — skema database
-- Impor: mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS inventory_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE inventory_db;

DROP TABLE IF EXISTS stock_movements;
DROP TABLE IF EXISTS items;

CREATE TABLE items (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode          VARCHAR(30)  NOT NULL,
    nama          VARCHAR(150) NOT NULL,
    satuan        VARCHAR(20)  NOT NULL,
    stok          INT UNSIGNED NOT NULL DEFAULT 0,
    stok_minimum  INT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_items_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_movements (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id     INT UNSIGNED NOT NULL,
    type        ENUM('masuk','keluar') NOT NULL,
    quantity    INT UNSIGNED NOT NULL,
    note        VARCHAR(255) NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_movements_item (item_id),
    KEY idx_movements_type (type),
    KEY idx_movements_date (created_at),
    CONSTRAINT fk_movements_item FOREIGN KEY (item_id) REFERENCES items (id) ON DELETE RESTRICT,
    CONSTRAINT chk_movements_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed data contoh
INSERT INTO items (kode, nama, satuan, stok, stok_minimum) VALUES
('BRG-001', 'Baut Hex M10 x 50 mm',            'pcs',  480, 200),
('BRG-002', 'Mur Hex M10',                     'pcs',  610, 200),
('BRG-003', 'Bearing 6204 ZZ',                 'pcs',   34,  20),
('BRG-004', 'Belt V-Type A-42',                'pcs',    8,  15),
('BRG-005', 'Oli Hidrolik ISO VG 46 (20L)',    'jerigen', 12,  5),
('BRG-006', 'Sarung Tangan Safety Kevlar',     'pasang', 45,  30),
('BRG-007', 'Helm Safety Proyek',              'pcs',    3,  10),
('BRG-008', 'Kawat Las 2.6 mm (5 kg)',         'roll',   22,   8),
('BRG-009', 'Mata Gerinda Potong 4 inci',      'pcs',   120,  50),
('BRG-010', 'Selang Angin 8 mm (per meter)',   'meter', 0,   25);

INSERT INTO stock_movements (item_id, type, quantity, note, created_at) VALUES
(1, 'masuk',  500, 'Pembelian awal dari supplier',              NOW() - INTERVAL 9 DAY),
(1, 'keluar',  20, 'Pemakaian lini perakitan A',                NOW() - INTERVAL 6 DAY),
(2, 'masuk',  600, 'Pembelian awal dari supplier',              NOW() - INTERVAL 9 DAY),
(2, 'keluar',  90, 'Perakitan rangka mesin',                    NOW() - INTERVAL 4 DAY),
(3, 'masuk',   40, 'Restock bearing',                           NOW() - INTERVAL 7 DAY),
(3, 'keluar',   6, 'Penggantian bearing conveyor',              NOW() - INTERVAL 2 DAY),
(4, 'masuk',   20, 'Restock belt',                              NOW() - INTERVAL 8 DAY),
(4, 'keluar',  12, 'Maintenance kompresor',                     NOW() - INTERVAL 3 DAY),
(5, 'masuk',   15, 'Restock oli hidrolik',                      NOW() - INTERVAL 5 DAY),
(6, 'masuk',   60, 'Pengadaan APD bulanan',                     NOW() - INTERVAL 10 DAY),
(6, 'keluar',  15, 'Distribusi ke tim produksi',                NOW() - INTERVAL 1 DAY),
(7, 'keluar',   7, 'Distribusi ke tim proyek lapangan',          NOW() - INTERVAL 2 DAY),
(8, 'masuk',   30, 'Restock kawat las',                         NOW() - INTERVAL 6 DAY),
(8, 'keluar',   8, 'Pemakaian fabrikasi',                       NOW() - INTERVAL 1 DAY),
(9, 'masuk',  150, 'Restock mata gerinda',                      NOW() - INTERVAL 7 DAY),
(9, 'keluar',  30, 'Pemakaian workshop',                        NOW() - INTERVAL 3 DAY),
(10, 'keluar', 10, 'Pemakaian terakhir sebelum habis',          NOW() - INTERVAL 5 DAY);
