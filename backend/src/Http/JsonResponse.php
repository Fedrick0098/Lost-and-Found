<?php
declare(strict_types=1);

namespace App\Http;

final class JsonResponse
{
    /**
     * Send a JSON response and stop the current request.
     *
     * @param array<string, mixed> $data
     */
    public static function send(array $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');

        echo json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        exit;
    }
}
