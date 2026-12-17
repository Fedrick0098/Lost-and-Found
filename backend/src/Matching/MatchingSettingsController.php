<?php
declare(strict_types=1);

namespace App\Matching;

use App\Http\JsonResponse;
use PDO;
use Throwable;
use InvalidArgumentException;

final class MatchingSettingsController
{
    public static function show(PDO $pdo): void
    {
        JsonResponse::send([
            'success' => true,
            'data' => ['settings' => MatchingSettings::load($pdo)],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function update(PDO $pdo, int $adminId, array $input): void
    {
        try {
            $pdo->beginTransaction();
            $settings = MatchingSettings::save($pdo, $adminId, $input);

            $log = $pdo->prepare(
                'INSERT INTO admin_activity_logs
                    (actor_user_id, target_user_id, action, details)
                 VALUES (:actor_id, :target_id, :action, :details)'
            );
            $log->execute([
                'actor_id' => $adminId,
                'target_id' => $adminId,
                'action' => 'matching_settings_updated',
                'details' => json_encode([
                    'minimum_score' => $settings['minimum_score'],
                    'candidate_window_days' => $settings['candidate_window_days'],
                    'candidate_limit' => $settings['candidate_limit'],
                ], JSON_THROW_ON_ERROR),
            ]);

            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            JsonResponse::send([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Matching settings update failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Mipangilio ya Matching Engine haijahifadhiwa. Jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Mipangilio ya Matching Engine imehifadhiwa.',
            'data' => ['settings' => $settings],
        ]);
    }
}
