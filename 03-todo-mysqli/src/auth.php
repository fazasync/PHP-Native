<?php
declare(strict_types=1);

function find_user_by_identifier(mysqli $conn, string $identifier): ?array
{
    $sql = 'SELECT id, name, username, email, password_hash FROM users WHERE username = ? OR email = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('ss', $identifier, $identifier);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function find_user_by_username(mysqli $conn, string $username): ?array
{
    $sql = 'SELECT id FROM users WHERE username = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function find_user_by_email(mysqli $conn, string $email): ?array
{
    $sql = 'SELECT id FROM users WHERE email = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function handle_register(mysqli $conn): void
{
    $name = str_clean($_POST['name'] ?? '');
    $username = str_clean($_POST['username'] ?? '');
    $email = strtolower(str_clean($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    old_set(['name' => $name, 'username' => $username, 'email' => $email]);

    $errors = [];
    if ($name === '' || str_len($name) < 2) {
        $errors[] = 'Nama minimal 2 karakter.';
    }
    if ($username === '' || !preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $errors[] = 'Username 3-30 karakter, hanya huruf/angka/underscore.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email tidak valid.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }
    if (!$errors && find_user_by_username($conn, $username)) {
        $errors[] = 'Username sudah dipakai.';
    }
    if (!$errors && find_user_by_email($conn, $email)) {
        $errors[] = 'Email sudah dipakai.';
    }

    if ($errors) {
        flash_set('error', implode(' ', $errors));
        redirect('index.php?page=register');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = 'INSERT INTO users (name, username, email, password_hash, created_at) VALUES (?, ?, ?, ?, NOW())';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        flash_set('error', 'Gagal menyiapkan query.');
        redirect('index.php?page=register');
    }
    $stmt->bind_param('ssss', $name, $username, $email, $hash);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        flash_set('error', 'Registrasi gagal. Coba lagi.');
        redirect('index.php?page=register');
    }

    old_clear();
    flash_set('success', 'Akun berhasil dibuat. Silakan login.');
    redirect('index.php?page=login');
}

function handle_login(mysqli $conn): void
{
    $identifier = str_clean($_POST['identifier'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    old_set(['identifier' => $identifier]);

    if ($identifier === '' || $password === '') {
        flash_set('error', 'Username/email dan password wajib diisi.');
        redirect('index.php?page=login');
    }

    $user = find_user_by_identifier($conn, $identifier);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        flash_set('error', 'Kredensial tidak cocok.');
        redirect('index.php?page=login');
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => (string) $user['name'],
        'username' => (string) $user['username'],
        'email' => (string) $user['email'],
    ];
    unset($_SESSION['_old']);
    flash_set('success', 'Selamat datang kembali, ' . $user['name'] . '.');
    redirect('index.php?page=dashboard');
}

function handle_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
    session_start();
    flash_set('success', 'Anda sudah logout.');
    redirect('index.php?page=login');
}

