<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/*
 * Autentikasi admin sederhana.
 * Akun demo: admin / admin123 (hash di bawah).
 * Ganti hash ini dengan password_hash('password-baru', PASSWORD_DEFAULT) untuk produksi.
 */
const ADMIN_USER = 'admin';
const ADMIN_PASS_HASH = '$2y$12$ny7YJuF8Bj.A8P.ZiHt/de3B72XyQhDW1ADoOOlmrtTb5zcgGzv5e';

function admin_user(): ?string
{
    return $_SESSION['admin_user'] ?? null;
}

function is_admin(): bool
{
    return admin_user() !== null;
}

/** Coba login admin. Mengembalikan true jika berhasil. */
function admin_login(string $user, string $pass): bool
{
    if (hash_equals(ADMIN_USER, $user) && password_verify($pass, ADMIN_PASS_HASH)) {
        $_SESSION['admin_user'] = ADMIN_USER;
        session_regenerate_id(true);
        return true;
    }
    return false;
}

function admin_logout(): void
{
    unset($_SESSION['admin_user']);
    session_regenerate_id(true);
}

/** Lindungi halaman/handler admin; redirect ke form login jika belum masuk. */
function require_admin(): void
{
    if (!is_admin()) {
        flash_set('error', 'Silakan masuk sebagai admin terlebih dahulu.');
        redirect('index.php?page=login');
    }
}
