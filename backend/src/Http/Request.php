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
        $rawBody = file_get_contents('php://input');

        if ($rawBody === false || trim($rawBody) === '') {
            return [];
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
