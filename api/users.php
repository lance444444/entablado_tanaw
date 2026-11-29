<?php
// users.php - directors only: manage accounts (create cast members, deactivate, etc.)
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
api_start();

$me = require_director();
$id = id_param();

function fetch_user(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, name, email, role, status FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();   // password is never returned
    return $row ?: null;
}

function email_taken(string $email, ?int $exceptId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
    $stmt->execute([$email, $exceptId ?? 0]);
    return (bool) $stmt->fetchColumn();
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id !== null) {
            $u = fetch_user($id);
            if (!$u) {
                fail(404, 'User not found');
            }
            json_out($u);
        }
        $where = [];
        $params = [];
        if (isset($_GET['role'])) {
            if (!in_array($_GET['role'], USER_ROLES, true)) {
                fail(400, 'Invalid role');
            }
            $where[] = 'role = ?';
            $params[] = $_GET['role'];
        }
        if (isset($_GET['status'])) {
            if (!in_array($_GET['status'], USER_STATUSES, true)) {
                fail(400, 'Invalid status');
            }
            $where[] = 'status = ?';
            $params[] = $_GET['status'];
        }
        $q = as_text($_GET['q'] ?? '');
        if ($q !== '') {
            $where[] = '(name LIKE ? OR email LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $sql = 'SELECT id, name, email, role, status FROM users'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY name';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        json_out($stmt->fetchAll());

    case 'POST':
        $d = validate_user(json_body(), true);
        if (email_taken($d['email'], null)) {
            fail(409, 'Email is already used');
        }
        $stmt = db()->prepare('INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$d['name'], $d['email'], $d['password_hash'], $d['role'], $d['status']]);
        json_out(fetch_user((int) db()->lastInsertId()), 201);

    case 'PUT':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        $existing = fetch_user($id);
        if (!$existing) {
            fail(404, 'User not found');
        }
        $d = validate_user(json_body(), false, $existing);

        // Safety: a director cannot lock themselves out.
        if ($id === (int) $me['id'] && ($d['role'] !== 'director' || $d['status'] !== 'active')) {
            fail(409, 'You cannot remove your own director access or deactivate your own account');
        }
        if (email_taken($d['email'], $id)) {
            fail(409, 'Email is already used');
        }

        if ($d['password_hash'] !== null) {
            $stmt = db()->prepare('UPDATE users SET name = ?, email = ?, password = ?, role = ?, status = ? WHERE id = ?');
            $stmt->execute([$d['name'], $d['email'], $d['password_hash'], $d['role'], $d['status'], $id]);
        } else {
            $stmt = db()->prepare('UPDATE users SET name = ?, email = ?, role = ?, status = ? WHERE id = ?');
            $stmt->execute([$d['name'], $d['email'], $d['role'], $d['status'], $id]);
        }
        json_out(fetch_user($id));

    case 'DELETE':
        if ($id === null) {
            fail(400, 'Missing id (use ?id=)');
        }
        if ($id === (int) $me['id']) {
            fail(409, 'You cannot delete your own account');
        }
        if (!fetch_user($id)) {
            fail(404, 'User not found');
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        json_out(['ok' => true, 'message' => 'User deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}