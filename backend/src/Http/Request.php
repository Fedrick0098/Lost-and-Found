<?php
declare(strict_types=1);

namespace App\Http;

final class Request
{
    /**
     * Read a JSON object request body.
     *
     * @return array<string, mixed>
     */
    public static function json(): array
    {
        // Read at most one byte beyond the limit so oversized JSON bodies
        // are rejected without loading an unbounded request into memory.
        $stream = fopen('php://input', 'rb');
        if ($stream === false) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Unable to read request body.',
            ], 400);
        }

        try {
            $rawBody = stream_get_contents($stream, 65537);
        } finally {
            fclose($stream);
        }

        if ($rawBody === false) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Unable to read request body.',
            ], 400);
        }

        if (strlen($rawBody) > 65536) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Request body is too large.',
            ], 413);
        }

        try {
            $data = json_decode($rawBody, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Request body must contain valid JSON.',
            ], 400);
        }

        if (!$data instanceof \stdClass) {
            JsonResponse::send([
                'success' => false,
                'message' => 'JSON body must be an object.',
            ], 400);
        }

        return get_object_vars($data);
    }
}
