<?php
declare(strict_types=1);

/**
 * Akun demo: admin / admin123
 * Ganti hash di bawah untuk mengubah kata sandi:
 *   php -r "echo password_hash('sandi-baru', PASSWORD_DEFAULT);"
 */
const ADMIN_USERNAME = 'admin';
const ADMIN_PASSWORD_HASH = '$2y$12$tAkf49dzcNgygQyTTx984.GG19b8ouGOZWPjG2R7i1Q3QyMgC0ya2';

function auth_attempt(string $username, string $password): bool
{
    $valid = hash_equals(ADMIN_USERNAME, $username)
        && password_verify($password, ADMIN_PASSWORD_HASH);

    if (!$valid) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'name' => 'Administrator Arsip',
        'username' => ADMIN_USERNAME,
    ];

    return true;
}

/** @return array{name:string,username:string}|null */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_admin(): void
{
    if (!current_user()) {
        flash('error', 'Silakan masuk terlebih dahulu untuk membuka arsip.');
        redirect('index.php?page=login');
    }
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
