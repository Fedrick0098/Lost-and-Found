<?php
declare(strict_types=1);

namespace App\Matching;

use DateTimeImmutable;
use PDO;
use Throwable;

final class MatchingService
{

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

        $settings = MatchingSettings::load($pdo);
        $oppositeType = $source['report_type'] === 'lost' ? 'found' : 'lost';
        $date = new DateTimeImmutable($source['incident_date']);
        $dateFrom = $date->modify('-' . $settings['candidate_window_days'] . ' days')->format('Y-m-d');
        $dateTo = $date->modify('+' . $settings['candidate_window_days'] . ' days')->format('Y-m-d');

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
                   'claim_pending', 'rejected', 'archived', 'approved_for_handover', 'returned'
               )
             ORDER BY incident_date DESC
             LIMIT " . $settings['candidate_limit']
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
            $result = self::score($source, $candidate, $settings);

            if ($result['score'] < $settings['minimum_score']) {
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

                // Alert every active Admin as well; the match still requires human review.
                $adminNotification = $pdo->prepare(
                    "INSERT INTO notifications (
                        user_id, event_type, title, message, related_report_id
                     )
                     SELECT u.id, :event_type, :title, :message, :related_report_id
                     FROM users u
                     INNER JOIN roles r ON r.id = u.role_id
                     WHERE r.name = 'admin' AND u.account_status = 'active'"
                );
                $adminNotification->execute([
                    'event_type' => 'possible_match_admin',
                    'title' => 'Match mpya inahitaji ukaguzi',
                    'message' => 'Matching Engine imegundua taarifa zinazoweza kufanana. Ripoti iliyopotea: '
                        . $lostReport['reference_code']
                        . '; ripoti iliyopatikana: ' . $foundReport['reference_code']
                        . '; kiwango cha ulinganifu: ' . round((float) $result['score']) . '%. '
                        . 'Kagua sababu na uthibitishe kabla ya kuruhusu claim au makabidhiano.',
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
    public static function score(array $first, array $second, ?array $settings = null): array
    {
        $settings = $settings === null
            ? MatchingSettings::defaults()
            : MatchingSettings::validate($settings);
        $weights = $settings['weights'];
        if ((int) ($first['category_id'] ?? 0) !== (int) ($second['category_id'] ?? 0)) {
            return ['score' => 0.0, 'reasons' => []];
        }

        $score = $weights['category_base'];
        $reasons = ['Aina ya kitu inafanana.'];

        self::addTextScore($score, $reasons, $first, $second, 'item_name', $weights['item_name'], 'Majina ya kitu yanafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'brand_model', $weights['brand_model'], 'Brand au model inafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'colour', $weights['colour'], 'Rangi inafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'distinctive_features', $weights['distinctive_features'], 'Sifa zinazoonekana zinafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'description', $weights['description'], 'Maelezo ya vitu yanafanana.');
        self::addTextScore($score, $reasons, $first, $second, 'location', $weights['location'], 'Eneo lililotajwa linafanana.');

        $daysApart = self::daysApart(
            (string) ($first['incident_date'] ?? ''),
            (string) ($second['incident_date'] ?? '')
        );

        if ($daysApart !== null) {
            $score += max(0.0, 1.0 - ($daysApart / 31.0)) * $weights['incident_date'];

            if ($daysApart <= 7) {
                $reasons[] = 'Tarehe za tukio ziko karibu.';
            }
        }

        $timeSimilarity = self::timeSimilarity(
            (string) ($first['approximate_time'] ?? ''),
            (string) ($second['approximate_time'] ?? '')
        );

        if ($timeSimilarity > 0.0) {
            $score += $timeSimilarity * $weights['approximate_time'];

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

    /**
     * Hybrid lexical similarity: bilingual normalization, Dice overlap and
     * containment. It tolerates short/long descriptions and common synonyms.
     */
    private static function similarity(string $first, string $second): float
    {
        $firstTokens = self::tokens($first);
        $secondTokens = self::tokens($second);

        if ($firstTokens === [] || $secondTokens === []) {
            return 0.0;
        }

        $intersection = count(array_intersect($firstTokens, $secondTokens));
        $firstCount = count($firstTokens);
        $secondCount = count($secondTokens);
        $dice = (2.0 * $intersection) / ($firstCount + $secondCount);
        $containment = $intersection / min($firstCount, $secondCount);

        return min(1.0, (0.7 * $dice) + (0.3 * $containment));
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $value): array
    {
        $normalized = mb_strtolower(trim($value), 'UTF-8');
        $normalized = strtr($normalized, [
            'á' => 'a', 'à' => 'a', 'é' => 'e', 'è' => 'e',
            'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o',
            'ú' => 'u', 'ù' => 'u',
        ]);
        $normalized = preg_replace('/[^\\p{L}\\p{N}]+/u', ' ', $normalized) ?? '';
        $parts = preg_split('/\\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $synonyms = [
            'simu' => 'phone', 'mobile' => 'phone', 'handset' => 'phone',
            'mkononi' => 'phone', 'cellphone' => 'phone', 'smartphone' => 'phone',
            'nyeusi' => 'black', 'meusi' => 'black',
            'nyeupe' => 'white', 'eupe' => 'white',
            'nyekundu' => 'red', 'kikokotoo' => 'calculator',
            'mkoba' => 'bag', 'begi' => 'bag', 'mfuko' => 'bag',
            'kompyuta' => 'computer', 'tarakilishi' => 'computer',
            'daftari' => 'notebook', 'madaftari' => 'notebook',
            'kalamu' => 'pen', 'peni' => 'pen',
            'funguo' => 'keys', 'ufunguo' => 'keys',
            'viatu' => 'shoes', 'kiatu' => 'shoes',
            'chupa' => 'bottle', 'maji' => 'water',
            'redio' => 'radio', 'saa' => 'watch',
        ];
        $stopWords = [
            'ya', 'wa', 'za', 'kwa', 'na', 'katika', 'kwenye', 'ni', 'la',
            'the', 'a', 'an', 'and', 'or', 'of', 'at', 'in', 'on', 'with',
            'my', 'i', 'was', 'is', 'to', 'from', 'near', 'after', 'before',
            'found', 'lost', 'imepotea', 'nimepoteza', 'imepatikana',
        ];

        $tokens = [];
        foreach ($parts as $part) {
            if (in_array($part, $stopWords, true)) {
                continue;
            }
            $token = $synonyms[$part] ?? $part;
            $tokens[] = $token;
        }

        return array_values(array_unique($tokens));
    }

    private static function timeSimilarity(string $first, string $second): float
    {
        $firstMinutes = self::minutesOfDay($first);
        $secondMinutes = self::minutesOfDay($second);

        if ($firstMinutes === null || $secondMinutes === null) {
            return 0.0;
        }

        $difference = abs($firstMinutes - $secondMinutes);
        $difference = min($difference, 1440 - $difference);

        return max(0.0, 1.0 - ($difference / 180.0));
    }

    private static function minutesOfDay(string $time): ?int
    {
        if (!preg_match('/^([01]\\d|2[0-3]):([0-5]\\d)(?::[0-5]\\d)?$/', trim($time), $matches)) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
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
