<?php
declare(strict_types=1);

const ADMIN_USERNAME = 'admin';
// password_hash('admin123', PASSWORD_DEFAULT)
const ADMIN_PASSWORD_HASH = '$2y$12$pr7vPbm/nBx/fzc.nJFrWOIcrPGjs.dZa0wWOw9kpsokQTyAAqEx.';

function is_admin(): bool
{
    return ($_SESSION['is_admin'] ?? false) === true;
}

function require_admin(): void
{
    if (!is_admin()) {
        flash('error', 'Silakan masuk sebagai admin terlebih dahulu.');
        redirect('index.php?page=admin');
    }
}

function admin_login(string $username, string $password): bool
{
    if (!hash_equals(ADMIN_USERNAME, $username)) {
        return false;
    }

    if (!password_verify($password, ADMIN_PASSWORD_HASH)) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['is_admin'] = true;

    return true;
}

function admin_logout(): void
{
    unset($_SESSION['is_admin']);
    session_regenerate_id(true);
}
