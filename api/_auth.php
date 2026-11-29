<?php
// _auth.php - HELPER: login session + role checks. Never called directly.
require_once __DIR__ . '/_db.php';

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

// Returns the logged-in user (loaded fresh from the database) or null.
// Deactivated or deleted users are logged out automatically.
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, name, email, role, status FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active') {
        $_SESSION = [];
        return null;
    }
    return $user;
}

// 401 if nobody is logged in.
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        fail(401, 'Please log in first');
    }
    return $user;
}

// 401 if not logged in, 403 if logged in but not a director.
function require_director(): array
{
    $user = require_login();
    if ($user['role'] !== 'director') {
        fail(403, 'Directors only');
    }
    return $user;
}

// 403 unless the user is a cast member (used for entering own unavailable times).
function require_cast(array $user): void
{
    if ($user['role'] !== 'cast') {
        fail(403, 'Only cast members can do this');
    }
}

function log_in(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

function log_out(): void
{
    $_SESSION = [];
    session_destroy();
}