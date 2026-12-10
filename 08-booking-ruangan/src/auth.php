<?php
declare(strict_types=1);

// Demo admin: admin / admin123
const ADMIN_USER = 'admin';
const ADMIN_PASS_HASH = '$2y$12$TRjHCzWTVNOGwYj06TzZS.8kPQzSXPtBAJUyQomwHqOlvy9IQv4Jy';

function admin_login(string $username, string $password): bool
{
    return hash_equals(ADMIN_USER, $username) && password_verify($password, ADMIN_PASS_HASH);
}

function admin_is(): bool
{
    return !empty($_SESSION['admin']);
}

function admin_user(): ?string
{
    return isset($_SESSION['admin']) && is_string($_SESSION['admin']) ? $_SESSION['admin'] : null;
}

function require_admin(): void
{
    if (!admin_is()) {
        flash('error', 'Silakan login sebagai admin terlebih dahulu.');
        redirect('index.php?page=login');
    }
}
