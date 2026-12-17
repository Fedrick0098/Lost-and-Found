<?php
declare(strict_types=1);

namespace App\Matching;

use InvalidArgumentException;
use PDO;

final class MatchingSettings
{
    /**
     * Weights total 100 so every configured score remains on a 0–100 scale.
     *
     * @return array{minimum_score: float, candidate_window_days: int, candidate_limit: int, weights: array<string, float>}
     */
    public static function defaults(): array
    {
        return [
            'minimum_score' => 30.0,
            'candidate_window_days' => 90,
            'candidate_limit' => 200,
            'weights' => [
                'category_base' => 5.0,
                'item_name' => 20.0,
                'brand_model' => 15.0,
                'colour' => 10.0,
                'distinctive_features' => 15.0,
                'description' => 10.0,
                'location' => 10.0,
                'incident_date' => 10.0,
                'approximate_time' => 5.0,
            ],
        ];
    }

    /**
     * @return array{minimum_score: float, candidate_window_days: int, candidate_limit: int, weights: array<string, float>}
     */
    public static function load(PDO $pdo): array
    {
        $statement = $pdo->prepare(
            'SELECT setting_value FROM system_settings WHERE setting_key = :setting_key LIMIT 1'
        );
        $statement->execute(['setting_key' => 'matching']);
        $stored = $statement->fetchColumn();

        if (!is_string($stored) || $stored === '') {
            return self::defaults();
        }

        try {
            $decoded = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                return self::defaults();
            }

            return self::validate($decoded);
        } catch (\Throwable $exception) {
            error_log('Matching settings are invalid; safe defaults are being used: ' . $exception->getMessage());
            return self::defaults();
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{minimum_score: float, candidate_window_days: int, candidate_limit: int, weights: array<string, float>}
     */
    public static function validate(array $input): array
    {
        $defaults = self::defaults();
        $minimumScore = filter_var($input['minimum_score'] ?? null, FILTER_VALIDATE_FLOAT);
        $windowDays = filter_var($input['candidate_window_days'] ?? null, FILTER_VALIDATE_INT);
        $candidateLimit = filter_var($input['candidate_limit'] ?? null, FILTER_VALIDATE_INT);
        $weightsInput = $input['weights'] ?? null;
        // Request::json() decodes the top-level JSON object to an array,
        // while nested JSON objects (such as weights) remain stdClass.
        if ($weightsInput instanceof \\stdClass) {
            $weightsInput = get_object_vars($weightsInput);
        }

        if ($minimumScore === false || $minimumScore < 0 || $minimumScore > 100) {
            throw new InvalidArgumentException('Kiwango cha chini cha match lazima kiwe kati ya 0 na 100.');
        }
        if ($windowDays === false || $windowDays < 1 || $windowDays > 365) {
            throw new InvalidArgumentException('Dirisha la siku lazima liwe kati ya 1 na 365.');
        }
        if ($candidateLimit === false || $candidateLimit < 1 || $candidateLimit > 500) {
            throw new InvalidArgumentException('Idadi ya candidates lazima iwe kati ya 1 na 500.');
        }
        if (!is_array($weightsInput)) {
            throw new InvalidArgumentException('Uzito wa vigezo haujatumwa kwa usahihi.');
        }

        $weights = [];
        foreach ($defaults['weights'] as $key => $defaultWeight) {
            $weight = filter_var($weightsInput[$key] ?? null, FILTER_VALIDATE_FLOAT);
            if ($weight === false || $weight < 0 || $weight > 100) {
                throw new InvalidArgumentException('Uzito wa kila kigezo lazima uwe kati ya 0 na 100.');
            }
            $weights[$key] = round((float) $weight, 2);
        }

        if (count($weightsInput) !== count($defaults['weights'])) {
            throw new InvalidArgumentException('Muundo wa uzito una vigezo visivyotambulika.');
        }

        if (abs(array_sum($weights) - 100.0) > 0.01) {
            throw new InvalidArgumentException('Jumla ya uzito wa vigezo lazima iwe 100%.');
        }

        return [
            'minimum_score' => round((float) $minimumScore, 2),
            'candidate_window_days' => $windowDays,
            'candidate_limit' => $candidateLimit,
            'weights' => $weights,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{minimum_score: float, candidate_window_days: int, candidate_limit: int, weights: array<string, float>}
     */
    public static function save(PDO $pdo, int $adminId, array $input): array
    {
        $settings = self::validate($input);
        $json = json_encode($settings, JSON_THROW_ON_ERROR);

        $statement = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES (:setting_key, :setting_value, :updated_by)
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_by = VALUES(updated_by),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'setting_key' => 'matching',
            'setting_value' => $json,
            'updated_by' => $adminId,
        ]);

        return $settings;
    }
}
