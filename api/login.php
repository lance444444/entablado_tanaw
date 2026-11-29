<?php
// login.php - POST = log in, GET = who am I, DELETE = log out
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_auth.php';
api_start();

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        send_json(require_login());

    case 'POST':
        $in = json_body();
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';
        if ($email === '' || $password === '') {
            fail(422, 'Email and password are required');
        }

        $stmt = db()->prepare('SELECT id, name, email, password, role, status FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Same message for wrong email or wrong password.
        if (!$user || !password_verify($password, $user['password'])) {
            fail(401, 'Invalid email or password');
        }
        // Only active users can log in.
        if ($user['status'] !== 'active') {
            fail(403, 'This account is inactive');
        }

        log_in((int) $user['id']);
        unset($user['password']);
        send_json($user);

    case 'DELETE':
        log_out();
        send_json(['message' => 'Logged out']);

    default:
        method_not_allowed(['GET', 'POST', 'DELETE']);


}