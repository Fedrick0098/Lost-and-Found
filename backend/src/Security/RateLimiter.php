<?php
declare(strict_types=1);

namespace App\Security;

use InvalidArgumentException;
use PDO;

/**
 * Atomic MySQL-backed fixed-window rate limiter.
 *
 * Only a SHA-256 bucket key is stored; the raw client identifier (normally
 * REMOTE_ADDR plus an authenticated user ID) is never persisted.
 */
final class RateLimiter
{
    /**
     * @return array{allowed: bool, attempts: int, retry_after: int}
     */
    public static function consume(
        PDO $pdo,
        string $scope,
        string $identifier,
        int $limit,
        int $windowSeconds
    ): array {
        if ($scope === '' || strlen($scope) > 60 || $identifier === ''
            || $limit < 1 || $windowSeconds < 1) {
            throw new InvalidArgumentException('Invalid rate-limit configuration.');
        }

        $bucketKey = hash('sha256', $scope . "\0" . $identifier);
        $statement = $pdo->prepare(
            'INSERT INTO rate_limit_buckets
                (bucket_key, scope, window_started_at, attempts)
             VALUES (:bucket_key, :scope, UTC_TIMESTAMP(), 1)
             ON DUPLICATE KEY UPDATE
                attempts = IF(
                    TIMESTAMPDIFF(SECOND, window_started_at, UTC_TIMESTAMP()) >= :reset_after,
                    1,
                    attempts + 1
                ),
                window_started_at = IF(
                    TIMESTAMPDIFF(SECOND, window_started_at, UTC_TIMESTAMP()) >= :start_after,
                    UTC_TIMESTAMP(),
                    window_started_at
                )'
        );
        $statement->execute([
            'bucket_key' => $bucketKey,
            'scope' => $scope,
            'reset_after' => $windowSeconds,
            'start_after' => $windowSeconds,
        ]);

        $lookup = $pdo->prepare(
            'SELECT attempts,
                    GREATEST(
                        0,
                        :window_seconds - TIMESTAMPDIFF(SECOND, window_started_at, UTC_TIMESTAMP())
                    ) AS retry_after
             FROM rate_limit_buckets
             WHERE bucket_key = :bucket_key
             LIMIT 1'
        );
        $lookup->execute([
            'window_seconds' => $windowSeconds,
            'bucket_key' => $bucketKey,
        ]);
        $bucket = $lookup->fetch(PDO::FETCH_ASSOC);

        if (!is_array($bucket)) {
            throw new \RuntimeException('Rate-limit bucket could not be read after update.');
        }

        $attempts = (int) $bucket['attempts'];

        // Opportunistic cleanup keeps expired anonymous IP buckets from accumulating.
        if (random_int(1, 100) === 1) {
            $pdo->exec(
                'DELETE FROM rate_limit_buckets
                 WHERE window_started_at < UTC_TIMESTAMP() - INTERVAL 2 DAY'
            );
        }

        return [
            'allowed' => $attempts <= $limit,
            'attempts' => $attempts,
            'retry_after' => max(1, (int) $bucket['retry_after']),
        ];
    }
}
