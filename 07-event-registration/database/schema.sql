-- Festiva — Pendaftaran Event
-- Import: mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS event_registration_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE event_registration_db;

DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS events;

CREATE TABLE events (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug        VARCHAR(120) NOT NULL,
    title       VARCHAR(180) NOT NULL,
    category    VARCHAR(80)  NOT NULL,
    tagline     VARCHAR(255) NOT NULL,
    description TEXT         NOT NULL,
    location    VARCHAR(180) NOT NULL,
    event_date  DATETIME     NOT NULL,
    quota       INT UNSIGNED NOT NULL,
    price       INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_events_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registrations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id    INT UNSIGNED NOT NULL,
    ticket_code VARCHAR(24)  NOT NULL,
    name        VARCHAR(120) NOT NULL,
    email       VARCHAR(180) NOT NULL,
    phone       VARCHAR(32)  NOT NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_ticket_code (ticket_code),
    UNIQUE KEY uniq_event_email (event_id, email),
    KEY idx_registrations_event (event_id),
    CONSTRAINT fk_registrations_event
        FOREIGN KEY (event_id) REFERENCES events (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO events (slug, title, category, tagline, description, location, event_date, quota, price) VALUES
('suara-kota-2026', 'Suara Kota 2026', 'Musik & Komunitas',
 'Satu panggung, satu kota, satu malam yang tidak ingin kamu lewatkan.',
 'Festival musik tahunan yang mempertemukan band lokal, musisi independen, dan komunitas kreatif Bandung. Tiga panggung, pasar kuliner, serta sesi kolaborasi terbuka sepanjang malam.',
 'Lapangan Merdeka, Bandung', '2026-12-20 15:00:00', 250, 75000),
('karya-muda-market', 'Karya Muda Market', 'Kreatif & Bisnis',
 'Temukan karya, bangun kolaborasi, dan bawa pulang ide baru.',
 'Pasar karya kreatif untuk desainer, perajin, dan pelaku usaha muda. Diisi talk show singkat, lokakarya praktis, serta ruang pameran produk independen.',
 'Gedung Kreatif, Jakarta', '2027-01-17 10:00:00', 120, 0);
