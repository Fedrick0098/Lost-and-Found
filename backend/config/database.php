<?php
declare(strict_types=1);

/**
 * Creates the shared PDO connection.
 * Local credentials belong in config/local.php (ignored by Git).
 * Hosted platforms may provide a standard mysql:// DATABASE_URL.
 */

$localConfig = __DIR__ . '/local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

$databaseUrl = getenv('DATABASE_URL');
$urlParts = null;

if (is_string($databaseUrl) && $databaseUrl !== '') {
    $urlParts = parse_url($databaseUrl);

    if (!is_array($urlParts)
        || !in_array(strtolower((string) ($urlParts['scheme'] ?? '')), ['mysql', 'mariadb'], true)
        || empty($urlParts['host'])
        || empty($urlParts['path'])
        || !isset($urlParts['user'], $urlParts['pass'])) {
        throw new RuntimeException('DATABASE_URL is invalid. Provide a mysql:// connection URL.');
    }
}

$host = defined('DB_HOST')
    ? DB_HOST
    : (getenv('DB_HOST') ?: ($urlParts['host'] ?? '127.0.0.1'));
$port = defined('DB_PORT')
    ? DB_PORT
    : (getenv('DB_PORT') ?: ($urlParts['port'] ?? '3306'));
$name = defined('DB_NAME')
    ? DB_NAME
    : (getenv('DB_NAME') ?: (isset($urlParts['path'])
        ? rawurldecode(ltrim($urlParts['path'], '/'))
        : 'lost_and_found'));
$user = defined('DB_USER')
    ? DB_USER
    : (getenv('DB_USER') ?: (isset($urlParts['user'])
        ? rawurldecode($urlParts['user'])
        : 'root'));
$pass = defined('DB_PASS')
    ? DB_PASS
    : (getenv('DB_PASS') !== false
        ? getenv('DB_PASS')
        : (isset($urlParts['pass']) ? rawurldecode($urlParts['pass']) : ''));

$dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";

try {
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    throw new RuntimeException('Database connection is unavailable.');
}
