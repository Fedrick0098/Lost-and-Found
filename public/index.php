<?php
declare(strict_types=1);

header('Content-Security-Policy: default-src \'self\'; base-uri \'self\'; object-src \'none\'; frame-ancestors \'none\'; form-action \'self\'; script-src \'self\'; style-src \'self\' \'unsafe-inline\'; img-src \'self\' data: blob: https://images.unsplash.com; font-src \'self\' data:; connect-src \'self\'; manifest-src \'self\'; worker-src \'self\'');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Permitted-Cross-Domain-Policies: none');

/*
 * Shared-hosting front controller.
 *
 * The host serves this top-level public/ directory. Application assets live
 * in backend/public/, so resolve those files here before delegating API routes.
 */
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($requestPath) ? rawurldecode($requestPath) : '/';

if ($requestPath === '/' && ($method === 'GET' || $method === 'HEAD')) {
    header('Content-Type: text/html; charset=utf-8');

    if ($method === 'GET') {
        readfile(__DIR__ . '/index.html');
    }

    exit;
} elseif (($method === 'GET' || $method === 'HEAD') && !str_contains($requestPath, "\0")) {
    $publicRoot = realpath(__DIR__);
    $backendPublicRoot = realpath(__DIR__ . '/../backend/public');

    // Prefer files physically inside the configured document root.
    $localFile = realpath(__DIR__ . $requestPath);
    if ($publicRoot !== false && $localFile !== false
        && str_starts_with($localFile, $publicRoot . DIRECTORY_SEPARATOR)
        && is_file($localFile) && basename($localFile) !== 'index.php') {
        if (PHP_SAPI === 'cli-server') {
            return false;
        }
    }

    // The application bundle is maintained under backend/public/.
    $backendFile = $backendPublicRoot === false
        ? false
        : realpath($backendPublicRoot . $requestPath);

    if ($backendPublicRoot !== false && $backendFile !== false
        && str_starts_with($backendFile, $backendPublicRoot . DIRECTORY_SEPARATOR)
        && is_file($backendFile)) {
        $mimeType = match (strtolower(pathinfo($backendFile, PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'json', 'webmanifest' => 'application/manifest+json; charset=utf-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'ico' => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            default => 'application/octet-stream',
        };

        header('Content-Type: ' . $mimeType);
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . (string) filesize($backendFile));

        if ($method === 'GET') {
            readfile($backendFile);
        }
        exit;
    }
}

require __DIR__ . '/../backend/public/index.php';
