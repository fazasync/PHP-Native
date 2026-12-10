-- Arsip Surat Masuk/Keluar — skema database
-- Import: mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS surat_menyurat_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE surat_menyurat_db;

DROP TABLE IF EXISTS attachments;
DROP TABLE IF EXISTS letters;

CREATE TABLE letters (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nomor_surat      VARCHAR(100) NOT NULL,
  jenis            ENUM('masuk','keluar') NOT NULL,
  perihal          VARCHAR(200) NOT NULL,
  pengirim_tujuan  VARCHAR(150) NOT NULL,
  tanggal_surat    DATE NOT NULL,
  ringkasan        TEXT NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_letters_jenis (jenis),
  KEY idx_letters_tanggal (tanggal_surat),
  KEY idx_letters_nomor (nomor_surat)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attachments (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  letter_id     INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name   VARCHAR(255) NOT NULL,
  mime_type     VARCHAR(100) NOT NULL,
  size_bytes    INT UNSIGNED NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attachments_letter (letter_id),
  CONSTRAINT fk_attachments_letter FOREIGN KEY (letter_id) REFERENCES letters (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contoh arsip awal
INSERT INTO letters (nomor_surat, jenis, perihal, pengirim_tujuan, tanggal_surat, ringkasan) VALUES
  ('001/UND/DPK/2026', 'masuk', 'Undangan Rapat Koordinasi Kearsipan', 'Dinas Perpustakaan dan Kearsipan Kota', '2026-01-08', 'Undangan rapat koordinasi penyusunan program kearsipan tahun 2026 di aula dinas.'),
  ('002/SK/DPK/2026', 'masuk', 'Permohonan Salinan Dokumen Arsip', 'Bagian Umum Sekretariat Daerah', '2026-01-15', 'Permohonan salinan dokumen arsip kegiatan tahun 2025 untuk keperluan pemeriksaan.'),
  ('045/OUT/ARS/2026', 'keluar', 'Jawaban Permohonan Salinan Arsip', 'Bagian Umum Sekretariat Daerah', '2026-01-20', 'Salinan dokumen arsip yang dimohonkan telah disiapkan dan diserahkan melalui petugas arsip.'),
  ('046/OUT/ARS/2026', 'keluar', 'Laporan Rekapitulasi Surat Bulan Januari', 'Kepala Dinas Perpustakaan dan Kearsipan Kota', '2026-02-02', 'Rekapitulasi surat masuk dan keluar bulan Januari 2026 beserta rekomendasi penataan berkas.');
