<?php
// _db.php - HELPER: API bootstrap used by every endpoint. Never called directly.
// Builds on db.php (db(), json_out(), json_in(), load_config()) and adds:
//   api_start(), json_body(), fail(), send_json(), id_param(), method_not_allowed()
require_once __DIR__ . '/db.php';

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

// Call once at the top of every endpoint: session, JSON headers, CORS (local dev), OPTIONS.
function api_start(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');

    // Allow the React dev server (localhost / 127.0.0.1, any port) to send the session cookie.
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Vary: Origin');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// Send a JSON error: {"error": "...", ...extra} and stop.
function fail(int $status, string $message, array $extra = []): void
{
    json_out(array_merge(['error' => $message], $extra), $status);
}

// Alias of json_out (used by login.php).
function send_json($data, int $status = 200): void
{
    json_out($data, $status);
}

// Request body as an array. Empty body = []. Broken JSON = 400.
function json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        fail(400, 'Request body must be valid JSON (an object)');
    }
    return $data;
}

// ?id= as a positive int, null if missing, 400 if present but invalid.
function id_param(): ?int
{
    if (!isset($_GET['id']) || $_GET['id'] === '') {
        return null;
    }
    $n = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if ($n === false || $n < 1) {
        fail(400, 'Invalid id');
    }
    return $n;
}

function method_not_allowed(array $allowed): void
{
    header('Allow: ' . implode(', ', $allowed));
    fail(405, 'Method not allowed');
}