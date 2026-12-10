-- Polling / Voting — skema database
-- Import lewat phpMyAdmin atau: mysql -u root < database/schema.sql

CREATE DATABASE IF NOT EXISTS polling_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE polling_db;

DROP TABLE IF EXISTS votes;
DROP TABLE IF EXISTS poll_options;
DROP TABLE IF EXISTS polls;

CREATE TABLE polls (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  question    VARCHAR(200) NOT NULL,
  description VARCHAR(500) NOT NULL DEFAULT '',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE poll_options (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  poll_id  INT UNSIGNED NOT NULL,
  label    VARCHAR(120) NOT NULL,
  PRIMARY KEY (id),
  KEY poll_id (poll_id),
  CONSTRAINT fk_option_poll FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE votes (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  poll_id     INT UNSIGNED NOT NULL,
  option_id   INT UNSIGNED NOT NULL,
  voter_hash  CHAR(64) NOT NULL,
  ip_hash     CHAR(64) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY poll_id (poll_id),
  KEY option_id (option_id),
  KEY voter_lookup (poll_id, voter_hash),
  KEY ip_lookup (poll_id, ip_hash),
  CONSTRAINT fk_vote_poll FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE,
  CONSTRAINT fk_vote_option FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed: satu polling dengan tiga opsi.
INSERT INTO polls (question, description)
VALUES ('Teknologi apa yang paling kamu nantikan tahun ini?',
        'Pilih satu. Hasil dihitung real-time dari suara yang masuk.');

INSERT INTO poll_options (poll_id, label) VALUES
  (1, 'AI generatif'),
  (1, 'WebAssembly'),
  (1, 'Komputasi kuantum');
