<?php
declare(strict_types=1);

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function load_config(): array
{
    $paths = [
        __DIR__ . '/../../config.php',
        __DIR__ . '/config.local.php',
    ];

    foreach ($paths as $path) {
        if (!is_file($path)) {
            continue;
        }

        $config = require $path;
        if (!is_array($config)) {
            throw new RuntimeException('Database config must return an array.');
        }
        return $config;
    }

    json_out([
        'error' => 'Database config is missing. Copy api/config.local.example.php to api/config.local.php.',
    ], 500);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = load_config();
    foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $key) {
        if (!array_key_exists($key, $config)) {
            throw new RuntimeException('Database config is missing the ' . $key . ' setting.');
        }
    }

    $dsn = 'mysql:host=' . $config['db_host']
        . ';dbname=' . $config['db_name']
        . ';charset=utf8mb4';

    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function json_in(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_out(['error' => 'Request body must be valid JSON.'], 400);
    }

    return $data;
}

set_exception_handler(static function (Throwable $exception): void {
    error_log(
        $exception->getMessage()
        . ' in ' . $exception->getFile()
        . ':' . $exception->getLine()
    );
    json_out(['error' => 'Server error. Check the PHP error log for details.'], 500);
});
