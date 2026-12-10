-- SIPERU - Sistem Peminjaman Ruangan
-- Import sekali melalui phpMyAdmin atau:
--   mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS booking_ruangan_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE booking_ruangan_db;

CREATE TABLE IF NOT EXISTS rooms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama VARCHAR(100) NOT NULL,
  kapasitas INT UNSIGNED NOT NULL DEFAULT 0,
  lokasi VARCHAR(120) NOT NULL,
  fasilitas VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  PRIMARY KEY (id),
  KEY idx_rooms_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_id INT UNSIGNED NOT NULL,
  nama_peminjam VARCHAR(100) NOT NULL,
  tanggal DATE NOT NULL,
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NOT NULL,
  keperluan VARCHAR(500) NOT NULL,
  status ENUM('pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bookings_room_date (room_id, tanggal, status),
  KEY idx_bookings_status (status),
  CONSTRAINT fk_bookings_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO rooms (nama, kapasitas, lokasi, fasilitas) VALUES
('Ruang Garuda', 24, 'Gedung A - Lantai 2', 'Proyektor, AC, Whiteboard, Sound system'),
('Ruang Cendana', 12, 'Gedung A - Lantai 1', 'AC, TV 55 inci, Whiteboard'),
('Ruang Melati', 8, 'Gedung B - Lantai 1', 'AC, Meja bundar, Whiteboard'),
('Ruang Samudra', 40, 'Gedung B - Lantai 3', 'Proyektor, AC, Podium, Sound system, Video conference'),
('Ruang Pustaka', 16, 'Gedung C - Lantai 2', 'AC, Rak referensi, Meja panjang, Colokan listrik'),
('Ruang Workshop', 30, 'Gedung C - Lantai 1', 'AC, Layar proyektor, Meja modular, Papan tulis');
