<?php

declare(strict_types=1);

function fitness_config(): array
{
    static $config;
    if (isset($config)) {
        return $config;
    }

    $configPath = getenv('FITNESS_CONFIG_PATH') ?: __DIR__ . '/config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Backend configuration file is missing.');
    }

    $loadedConfig = require $configPath;
    if (!is_array($loadedConfig)) {
        throw new RuntimeException('Backend configuration is invalid.');
    }

    $requiredValues = [
        $loadedConfig['database']['dsn'] ?? null,
        $loadedConfig['database']['username'] ?? null,
        $loadedConfig['database']['password'] ?? null,
        $loadedConfig['admin']['username'] ?? null,
        $loadedConfig['admin']['password_hash'] ?? null,
    ];
    foreach ($requiredValues as $value) {
        if (!is_string($value) || $value === '' || str_starts_with($value, 'REPLACE_WITH_')) {
            throw new RuntimeException('Backend configuration is incomplete.');
        }
    }

    $config = $loadedConfig;
    return $config;
}

function fitness_database(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $database = fitness_config()['database'];
    $pdo = new PDO(
        $database['dsn'],
        $database['username'],
        $database['password'] ?? '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}

function fitness_post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function fitness_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fitness_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function fitness_verify_csrf(): bool
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    return is_string($submittedToken)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submittedToken);
}

function fitness_admin_headers(): void
{
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('Referrer-Policy: no-referrer');
}
