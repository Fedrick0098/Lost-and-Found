<?php
declare(strict_types=1);

use App\Http\JsonResponse;

require_once __DIR__ . '/../src/Http/JsonResponse.php';

header('X-Content-Type-Options: nosniff');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($requestPath) ? rtrim($requestPath, '/') : '/';

if ($path === '') {
    $path = '/';
}

if ($method === 'GET' && $path === '/api/health') {
    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $pdo->query('SELECT 1');

        JsonResponse::send([
            'success' => true,
            'message' => 'API and database are available.',
            'data' => [
                'api' => 'ok',
                'database' => 'ok',
            ],
        ]);
    } catch (Throwable $exception) {
        error_log('Health check failed: ' . $exception->getMessage());

        JsonResponse::send([
            'success' => false,
            'message' => 'The service is temporarily unavailable.',
            'data' => [
                'api' => 'ok',
                'database' => 'unavailable',
            ],
        ], 503);
    }
}

if ($path === '/api/health' && $method !== 'GET') {
    header('Allow: GET');

    JsonResponse::send([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

JsonResponse::send([
    'success' => false,
    'message' => 'API endpoint not found.',
], 404);
