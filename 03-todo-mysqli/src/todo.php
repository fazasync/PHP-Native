<?php
declare(strict_types=1);

function todo_counts(mysqli $conn, int $userId): array
{
    $sql = "SELECT
        COUNT(*) AS total,
        SUM(status = 'belum') AS active_count,
        SUM(status = 'selesai') AS done_count
        FROM todos WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    $counts = ['total' => 0, 'active' => 0, 'done' => 0];
    if ($stmt === false) {
        return $counts;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if ($row) {
        $counts['total'] = (int) ($row['total'] ?? 0);
        $counts['active'] = (int) ($row['active_count'] ?? 0);
        $counts['done'] = (int) ($row['done_count'] ?? 0);
    }
    return $counts;
}

function todos_list(mysqli $conn, int $userId, string $filter): array
{
    $where = 'user_id = ?';
    $types = 'i';
    $params = [$userId];

    if ($filter === 'active') {
        $where .= " AND status = 'belum'";
    } elseif ($filter === 'done') {
        $where .= " AND status = 'selesai'";
    }

    $sql = "SELECT id, title, description, due_date, status, created_at, updated_at
            FROM todos WHERE $where
            ORDER BY (status = 'selesai') ASC,
                     CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC,
                     due_date ASC,
                     created_at DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        return [];
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function todo_find(mysqli $conn, int $userId, int $id): ?array
{
    $sql = 'SELECT id, title, description, due_date, status FROM todos WHERE id = ? AND user_id = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function valid_filter(string $filter): string
{
    return in_array($filter, ['all', 'active', 'done'], true) ? $filter : 'all';
}

function dashboard_url(string $filter = 'all', int $edit = 0): string
{
    $filter = valid_filter($filter);
    $url = 'index.php?page=dashboard&filter=' . rawurlencode($filter);
    if ($edit > 0) {
        $url .= '&edit=' . $edit;
    }
    return $url;
}

function todo_create(mysqli $conn, int $userId): void
{
    $title = str_clean($_POST['title'] ?? '');
    $description = str_clean($_POST['description'] ?? '');
    $dueDate = str_clean($_POST['due_date'] ?? '');
    $filter = valid_filter(str_clean($_POST['filter'] ?? 'all'));

    old_set(['title' => $title, 'description' => $description, 'due_date' => $dueDate]);

    $errors = [];
    if ($title === '' || str_len($title) < 3) {
        $errors[] = 'Judul tugas minimal 3 karakter.';
    }
    if (str_len($title) > 120) {
        $errors[] = 'Judul tugas maksimal 120 karakter.';
    }
    if (str_len($description) > 1000) {
        $errors[] = 'Deskripsi terlalu panjang (maks 1000 karakter).';
    }
    $due = null;
    if ($dueDate !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $dueDate);
        $errs = DateTime::getLastErrors();
        if (!$dt || ($errs !== false && ($errs['warning_count'] > 0 || $errs['error_count'] > 0))) {
            $errors[] = 'Format tanggal jatuh tempo tidak valid.';
        } else {
            $due = $dt->format('Y-m-d');
        }
    }

    if ($errors) {
        flash_set('error', implode(' ', $errors));
        redirect(dashboard_url($filter));
    }

    $sql = 'INSERT INTO todos (user_id, title, description, due_date, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, "belum", NOW(), NOW())';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        flash_set('error', 'Gagal menyiapkan query.');
        redirect(dashboard_url($filter));
    }
    $desc = $description !== '' ? $description : null;
    $stmt->bind_param('isss', $userId, $title, $desc, $due);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        flash_set('error', 'Gagal menambah tugas.');
        redirect(dashboard_url($filter));
    }

    old_clear();
    flash_set('success', 'Tugas ditambahkan.');
    redirect(dashboard_url($filter));
}

function todo_update(mysqli $conn, int $userId): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $title = str_clean($_POST['title'] ?? '');
    $description = str_clean($_POST['description'] ?? '');
    $dueDate = str_clean($_POST['due_date'] ?? '');
    $status = str_clean($_POST['status'] ?? 'belum');
    $filter = valid_filter(str_clean($_POST['filter'] ?? 'all'));

    $errors = [];
    if ($id <= 0 || !todo_find($conn, $userId, $id)) {
        $errors[] = 'Tugas tidak ditemukan.';
    }
    if ($title === '' || str_len($title) < 3) {
        $errors[] = 'Judul tugas minimal 3 karakter.';
    }
    if (str_len($title) > 120) {
        $errors[] = 'Judul tugas maksimal 120 karakter.';
    }
    if (str_len($description) > 1000) {
        $errors[] = 'Deskripsi terlalu panjang.';
    }
    if (!in_array($status, ['belum', 'selesai'], true)) {
        $errors[] = 'Status tidak valid.';
    }
    $due = null;
    if ($dueDate !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $dueDate);
        $errs = DateTime::getLastErrors();
        if (!$dt || ($errs !== false && ($errs['warning_count'] > 0 || $errs['error_count'] > 0))) {
            $errors[] = 'Format tanggal jatuh tempo tidak valid.';
        } else {
            $due = $dt->format('Y-m-d');
        }
    }

    if ($errors) {
        flash_set('error', implode(' ', $errors));
        redirect(dashboard_url($filter, $id > 0 ? $id : 0));
    }

    $sql = 'UPDATE todos SET title = ?, description = ?, due_date = ?, status = ?, updated_at = NOW()
            WHERE id = ? AND user_id = ?';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        flash_set('error', 'Gagal menyiapkan query.');
        redirect(dashboard_url($filter, $id));
    }
    $desc = $description !== '' ? $description : null;
    $stmt->bind_param('ssssii', $title, $desc, $due, $status, $id, $userId);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        flash_set('error', 'Gagal memperbarui tugas.');
        redirect(dashboard_url($filter, $id));
    }

    flash_set('success', 'Tugas diperbarui.');
    redirect(dashboard_url($filter));
}

function todo_toggle(mysqli $conn, int $userId): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $filter = valid_filter(str_clean($_POST['filter'] ?? 'all'));
    $todo = todo_find($conn, $userId, $id);
    if (!$todo) {
        flash_set('error', 'Tugas tidak ditemukan.');
        redirect(dashboard_url($filter));
    }
    $new = $todo['status'] === 'selesai' ? 'belum' : 'selesai';
    $sql = 'UPDATE todos SET status = ?, updated_at = NOW() WHERE id = ? AND user_id = ?';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        flash_set('error', 'Gagal menyiapkan query.');
        redirect(dashboard_url($filter));
    }
    $stmt->bind_param('sii', $new, $id, $userId);
    $stmt->execute();
    $stmt->close();
    flash_set('success', $new === 'selesai' ? 'Tugas ditandai selesai.' : 'Tugas dibuka kembali.');
    redirect(dashboard_url($filter));
}

function todo_delete(mysqli $conn, int $userId): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $filter = valid_filter(str_clean($_POST['filter'] ?? 'all'));
    $sql = 'DELETE FROM todos WHERE id = ? AND user_id = ?';
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        flash_set('error', 'Gagal menyiapkan query.');
        redirect(dashboard_url($filter));
    }
    $stmt->bind_param('ii', $id, $userId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    if ($affected < 1) {
        flash_set('error', 'Tugas tidak ditemukan.');
    } else {
        flash_set('success', 'Tugas dihapus.');
    }
    redirect(dashboard_url($filter));
}

