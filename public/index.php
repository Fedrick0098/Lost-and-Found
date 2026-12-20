<?php
declare(strict_types=1);

/*
 * Shared-hosting front controller.
 *
 * EthioDeploy serves the repository's top-level public/ directory. Serve its
 * own app shell at the site root, then delegate API routing to the backend.
 */
if (PHP_SAPI === 'cli-server' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($requestPath === '/') {
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/index.html');
        exit;
    }
}

require __DIR__ . '/../backend/public/index.php';
