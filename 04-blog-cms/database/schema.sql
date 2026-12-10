-- Blog CMS sederhana — skema database
-- Import: mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS blog_cms_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE blog_cms_db;

DROP TABLE IF EXISTS posts;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE posts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  title        VARCHAR(200) NOT NULL,
  slug         VARCHAR(220) NOT NULL,
  excerpt      VARCHAR(300) NOT NULL DEFAULT '',
  content      LONGTEXT NOT NULL,
  status       ENUM('draft','published') NOT NULL DEFAULT 'draft',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  published_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_posts_slug (slug),
  KEY idx_posts_status_published (status, published_at),
  KEY idx_posts_user (user_id),
  CONSTRAINT fk_posts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Akun demo: admin@local.test / admin123
INSERT INTO users (name, email, password_hash) VALUES
  ('Admin Redaksi', 'admin@local.test', '$2y$12$6r1FkNf5a8qAXt/LDOABsuo9.yi8WXi5ndqEM9z9ID92ErrgZYfay');

INSERT INTO posts (user_id, title, slug, excerpt, content, status, published_at) VALUES
  (1,
   'Kenapa Majalah Cetak Masih Layak Dibaca',
   'kenapa-majalah-cetak-masih-layak-dibaca',
   'Di tengah banjir notifikasi, halaman yang tercetak menawarkan sesuatu yang makin langka: akhir yang jelas.',
   'Di tengah banjir notifikasi, halaman yang tercetak menawarkan sesuatu yang makin langka: akhir yang jelas.\n\nSebuah artikel majalah punya awal, tengah, dan akhir. Ia tidak mengejar klik, tidak menyela dengan pop-up, dan tidak menghitung berapa detik mata berhenti.\n\nMembaca di atas kertas adalah latihan kesabaran. Dan kesabaran, seperti kata seorang editor tua, adalah bentuk lain dari rasa hormat kepada pembaca.',
   'published',
   NOW()),
  (1,
   'Ruang Kerja yang Tenang, Tulisan yang Tajam',
   'ruang-kerja-yang-tenang-tulisan-yang-tajam',
   'Meja yang rapi bukan soal estetika. Ia soal mengurangi gesekan antara pikiran dan kalimat.',
   'Meja yang rapi bukan soal estetika. Ia soal mengurangi gesekan antara pikiran dan kalimat.\n\nMulailah dari yang paling sederhana: satu layar, satu berkas, satu tujuan. Sisanya bisa menunggu.\n\nTulisan yang tajam lahir dari perhatian yang tidak terbelah.',
   'draft',
   NULL);
