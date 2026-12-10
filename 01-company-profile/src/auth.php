<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_name('company_profile_session');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Akun demo: admin / admin123 */
const ADMIN_USERNAME = 'admin';
const ADMIN_PASSWORD_HASH = '$2y$12$ZGVwUlFtV/lxONqHWnygCOwd26AftLc8Uhr7//X3KmrdKryzPIxnG';

function auth_attempt(string $username, string $password): bool
{
    if (!hash_equals(ADMIN_USERNAME, trim($username))) {
        return false;
    }
    if (!password_verify($password, ADMIN_PASSWORD_HASH)) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['admin'] = [
        'username' => ADMIN_USERNAME,
        'login_at' => time(),
    ];
    return true;
}

function auth_user(): ?array
{
    return $_SESSION['admin'] ?? null;
}

function auth_check(): bool
{
    return auth_user() !== null;
}

function auth_logout(): void
{
    unset($_SESSION['admin']);
    session_regenerate_id(true);
}

function require_admin(): void
{
    if (!auth_check()) {
        flash_set('error', 'Silakan masuk untuk membuka inbox.');
        redirect('?page=login');
    }
}
