-- Buku Tamu Digital — skema database
-- Import lewat phpMyAdmin atau: mysql -u root < database/schema.sql

CREATE DATABASE IF NOT EXISTS guestbook_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE guestbook_db;

CREATE TABLE IF NOT EXISTS guestbook_entries (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(60) NOT NULL,
    email VARCHAR(120) NULL DEFAULT NULL,
    message VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
