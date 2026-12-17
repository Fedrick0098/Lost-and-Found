<?php
declare(strict_types=1);

namespace App\Matching;

use DateTimeImmutable;
use PDO;
use Throwable;

final class MatchingService
{
    private const MINIMUM_SCORE = 30.0;
    private const CANDIDATE_WINDOW_DAYS = 30;
    private const CANDIDATE_LIMIT = 100;

    /**
     * Generate suggestions for a newly submitted report.
     * Confidential ownership clues are intentionally never selected or scored.
     */
    public static function generateForReport(PDO $pdo, int $reportId): int
    {
        $sourceStatement = $pdo->prepare(
            'SELECT id, user_id, reference_code, category_id, report_type, item_name, description,
                    colour, brand_model, distinctive_features, incident_date,
                    approximate_time, location
             FROM reports
             WHERE id = :report_id
             LIMIT 1'
        );
        $sourceStatement->execute(['report_id' => $reportId]);
        $source = $sourceStatement->fetch(PDO::FETCH_ASSOC);

        if (!$source) {
            return 0;
        }

        $oppositeType = $source['report_type'] === 'lost' ? 'found' : 'lost';
        $date = new DateTimeImmutable($source['incident_date']);
        $dateFrom = $date->modify('-' . self::CANDIDATE_WINDOW_DAYS . ' days')->format('Y-m-d');
        $dateTo = $date->modify('+' . self::CANDIDATE_WINDOW_DAYS . ' days')->format('Y-m-d');

        // Cross-group matching is intentional: search the central reports table without group/course filters.
        $candidateStatement = $pdo->prepare(
            "SELECT id, user_id, reference_code, category_id, report_type, item_name, description,
                    colour, brand_model, distinctive_features, incident_date,
                    approximate_time, location
             FROM reports
             WHERE report_type = :report_type
               AND category_id = :category_id
               AND incident_date BETWEEN :date_from AND :date_to
               AND status NOT IN (
                   'rejected', 'archived', 'approved_for_handover', 'returned'
               )
             ORDER BY incident_date DESC
             LIMIT " . self::CANDIDATE_LIMIT
        );
        $candidateStatement->execute([
            'report_type' => $oppositeType,
            'category_id' => $source['category_id'],
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ]);

        $insertMatch = $pdo->prepare(
            'INSERT INTO matches (lost_report_id, found_report_id, score, reasons)
             VALUES (:lost_report_id, :found_report_id, :score, :reasons)
             ON DUPLICATE KEY UPDATE
                score = IF(review_status = \'suggested\', VALUES(score), score),
                reasons = IF(review_status = \'suggested\', VALUES(reasons), reasons)'
        );

        $saved = 0;

        foreach ($candidateStatement->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
            $result = self::score($source, $candidate);

            if ($result['score'] < self::MINIMUM_SCORE) {
                continue;
            }

            $lostReportId = $source['report_type'] === 'lost'
                ? (int) $source['id']
                : (int) $candidate['id'];
            $foundReportId = $source['report_type'] === 'found'
                ? (int) $source['id']
                : (int) $candidate['id'];

            $insertMatch->execute([
                'lost_report_id' => $lostReportId,
                'found_report_id' => $foundReportId,
                'score' => $result['score'],
                'reasons' => json_encode($result['reasons'], JSON_THROW_ON_ERROR),
            ]);

            // Notify the owner only when this pair is first created. Updating an
            // existing suggestion must not generate repeated notifications.
            if ($insertMatch->rowCount() === 1) {
                $lostReport = $source['report_type'] === 'lost' ? $source : $candidate;
                $foundReport = $source['report_type'] === 'found' ? $source : $candidate;

                $notification = $pdo->prepare(
                    'INSERT INTO notifications (
                        user_id, event_type, title, message, related_report_id
                     ) VALUES (
                        :user_id, :event_type, :title, :message, :related_report_id
                     )'
                );
                $notification->execute([
                    'user_id' => (int) $lostReport['user_id'],
                    'event_type' => 'possible_match',
                    'title' => 'Kuna kitu kinachoweza kufanana na ripoti yako',
                    'message' => 'Kitu kipya kilichopatikana kinaweza kufanana na taarifa yako. Reference: '
                        . $foundReport['reference_code']
                        . '. Ingia kwenye mfumo uangalie pendekezo na uwasilishe claim ikiwa unakitambua.',
                    'related_report_id' => $foundReportId,
                ]);
            }

            $saved += $insertMatch->rowCount() > 0 ? 1 : 0;
        }

        return $saved;
    }

    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     * @return array{score: float, reasons: list<string>}
     */
    public static function score(array $first, array $second): array
    {
        if ((int) ($first['category_id'] ?? 0) !== (int) ($second['category_id'] ?? 0)) {
            return ['score' => 0.0, 'reasons' => []];
        }

        $score = 5.0;
        $reasons = ['Aina ya kitu inafanana.'];

        self::addTextScore($score, $reasons, $first, $second, 'item_name', 20.0, 'Majina ya kitu yanafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'brand_model', 15.0, 'Brand au model inafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'colour', 10.0, 'Rangi inafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'distinctive_features', 15.0, 'Sifa zinazoonekana zinafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'description', 10.0, 'Maelezo ya vitu yanafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'location', 10.0, 'Eneo lililotajwa linafanana.');

        $daysApart = self::daysApart(
            (string) ($first['incident_date'] ?? ''),
            (string) ($second['incident_date'] ?? '')
        );

        if ($daysApart !== null) {
            $score += max(0.0, 1.0 - ($daysApart / 31.0)) * 10.0;

            if ($daysApart <= 7) {
                $reasons[] = 'Tarehe za tukio ziko karibu.';
            }
        }

        $timeSimilarity = self::similarity(
            (string) ($first['approximate_time'] ?? ''),
            (string) ($second['approximate_time'] ?? '')
        );

        if ($timeSimilarity > 0.0) {
            $score += $timeSimilarity * 5.0;

            if ($timeSimilarity >= 0.5) {
                $reasons[] = 'Muda uliokadiriwa unafanana.';
            }
        }

        return [
            'score' => round(min(100.0, $score), 2),
            'reasons' => $reasons,
        ];
    }

    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     * @param list<string> $reasons
     */
    private static function addTextScore(
        float &$score,
        array &$reasons,
        array $first,
        array $second,
        string $field,
        float $weight,
        string $reason
    ): void {
        $similarity = self::similarity(
            (string) ($first[$field] ?? ''),
            (string) ($second[$field] ?? '')
        );

        $score += $similarity * $weight;

        if ($similarity >= 0.35) {
            $reasons[] = $reason;
        }
    }

    private static function similarity(string $first, string $second): float
    {
        $firstTokens = self::tokens($first);
        $secondTokens = self::tokens($second);

        if ($firstTokens === [] || $secondTokens === []) {
            return 0.0;
        }

        $intersection = count(array_intersect($firstTokens, $secondTokens));
        $union = count(array_unique(array_merge($firstTokens, $secondTokens)));

        return $union === 0 ? 0.0 : $intersection / $union;
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $value): array
    {
        $normalized = mb_strtolower(trim($value), 'UTF-8');
        $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized) ?? '';
        $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($parts));
    }

    private static function daysApart(string $first, string $second): ?int
    {
        if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $first)
            || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $second)) {
            return null;
        }

        try {
            $firstDate = DateTimeImmutable::createFromFormat('!Y-m-d', $first);
            $firstErrors = DateTimeImmutable::getLastErrors();
            $secondDate = DateTimeImmutable::createFromFormat('!Y-m-d', $second);
            $secondErrors = DateTimeImmutable::getLastErrors();

            if (!$firstDate || !$secondDate
                || ($firstErrors !== false
                    && ($firstErrors['warning_count'] > 0 || $firstErrors['error_count'] > 0))
                || ($secondErrors !== false
                    && ($secondErrors['warning_count'] > 0 || $secondErrors['error_count'] > 0))
                || $firstDate->format('Y-m-d') !== $first
                || $secondDate->format('Y-m-d') !== $second) {
                return null;
            }

            return (int) $firstDate->diff($secondDate)->days;
        } catch (Throwable $exception) {
            return null;
        }
    }
}
