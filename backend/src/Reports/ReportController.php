<?php
declare(strict_types=1);

namespace App\Reports;

use App\Http\JsonResponse;
use App\Security\SecretEncryption;
use App\Matching\MatchingService;
use App\Communications\WhatsAppShareMessage;
use DateTimeImmutable;
use PDO;
use Throwable;

final class ReportController
{
    public static function categories(PDO $pdo): void
    {
        $statement = $pdo->query(
            'SELECT id, name
             FROM item_categories
             WHERE is_active = 1
             ORDER BY name ASC'
        );

        JsonResponse::send([
            'success' => true,
            'data' => ['categories' => $statement->fetchAll()],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $user
     */
    public static function create(PDO $pdo, array $input, array $user): void
    {
        $reportType = $input['report_type'] ?? null;
        $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT);
        $itemName = self::stringValue($input, 'item_name');
        $description = self::stringValue($input, 'description');
        $incidentDate = self::stringValue($input, 'incident_date');
        $location = self::stringValue($input, 'location');
        $ownershipClue = self::stringValue($input, 'ownership_clue', false);
        $colour = self::optionalString($input, 'colour');
        $brandModel = self::optionalString($input, 'brand_model');
        $distinctiveFeatures = self::optionalString($input, 'distinctive_features');
        $approximateTime = self::optionalString($input, 'approximate_time');
        $custodyLocation = self::optionalString($input, 'custody_location');

        if (!in_array($reportType, ['lost', 'found'], true)
            || $categoryId === false || $categoryId < 1
            || $itemName === null || $description === null
            || $incidentDate === null || $location === null
            || $colour === false || $brandModel === false
            || $distinctiveFeatures === false || $approximateTime === false
            || $custodyLocation === false || $ownershipClue === false) {
            self::validationError('Taarifa za report haziko kwenye muundo sahihi.');
        }

        if (mb_strlen($itemName) < 2 || mb_strlen($itemName) > 120
            || mb_strlen($description) < 5 || mb_strlen($description) > 5000
            || mb_strlen($location) < 2 || mb_strlen($location) > 180
            || ($colour !== null && mb_strlen($colour) > 60)
            || ($brandModel !== null && mb_strlen($brandModel) > 120)
            || ($distinctiveFeatures !== null && mb_strlen($distinctiveFeatures) > 2000)
            || ($custodyLocation !== null && mb_strlen($custodyLocation) > 180)) {
            self::validationError('Baadhi ya taarifa zimezidi au hazijafikia urefu unaoruhusiwa.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $incidentDate);
        $dateErrors = DateTimeImmutable::getLastErrors();

        if (!$date || ($dateErrors !== false
            && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $incidentDate) {
            self::validationError('Tarehe ya tukio lazima iwe kwenye muundo wa YYYY-MM-DD.');
        }

        if ($approximateTime !== null
            && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $approximateTime)) {
            self::validationError('Muda lazima uwe kwenye muundo wa HH:MM au HH:MM:SS.');
        }

        if ($reportType === 'lost' && ($ownershipClue === null || trim($ownershipClue) === '')) {
            self::validationError('Weka siri ya uthibitisho wa umiliki. Taarifa hii itawekwa kwa usiri.');
        }

        if ($reportType === 'found' && ($custodyLocation === null || trim($custodyLocation) === '')) {
            self::validationError('Taja mahali ambapo kitu kilichopatikana kimehifadhiwa.');
        }

        if ($ownershipClue !== null && mb_strlen($ownershipClue) > 2000) {
            self::validationError('Siri ya umiliki imezidi urefu unaoruhusiwa.');
        }

        $categoryStatement = $pdo->prepare(
            'SELECT id FROM item_categories WHERE id = :id AND is_active = 1 LIMIT 1'
        );
        $categoryStatement->execute(['id' => $categoryId]);

        if ($categoryStatement->fetchColumn() === false) {
            self::validationError('Aina ya kitu haipatikani au haijaruhusiwa.');
        }

        $encryptedClue = null;

        if ($reportType === 'lost') {
            try {
                $encryptedClue = SecretEncryption::encrypt(trim((string) $ownershipClue));
            } catch (Throwable $exception) {
                error_log('Ownership clue encryption unavailable: ' . $exception->getMessage());

                JsonResponse::send([
                    'success' => false,
                    'message' => 'Usajili wa report haupatikani kwa sasa. Wasiliana na msimamizi.',
                ], 503);
            }
        }

        $referenceCode = 'LF-' . strtoupper(bin2hex(random_bytes(6)));

        try {
            $pdo->beginTransaction();

            $insertReport = $pdo->prepare(
                'INSERT INTO reports (
                    reference_code, user_id, category_id, report_type, item_name,
                    description, colour, brand_model, distinctive_features,
                    incident_date, approximate_time, location, custody_location
                 ) VALUES (
                    :reference_code, :user_id, :category_id, :report_type, :item_name,
                    :description, :colour, :brand_model, :distinctive_features,
                    :incident_date, :approximate_time, :location, :custody_location
                 )'
            );
            $insertReport->execute([
                'reference_code' => $referenceCode,
                'user_id' => $user['id'],
                'category_id' => $categoryId,
                'report_type' => $reportType,
                'item_name' => trim($itemName),
                'description' => trim($description),
                'colour' => self::nullableTrim($colour),
                'brand_model' => self::nullableTrim($brandModel),
                'distinctive_features' => self::nullableTrim($distinctiveFeatures),
                'incident_date' => $incidentDate,
                'approximate_time' => $approximateTime,
                'location' => trim($location),
                'custody_location' => self::nullableTrim($custodyLocation),
            ]);

            $reportId = (int) $pdo->lastInsertId();

            // Distribute every new report into all active internal groups.
            // Matching itself remains global and compares reports across every group.
            $groupFeed = $pdo->prepare(
                'INSERT IGNORE INTO platform_group_reports (group_id, report_id)
                 SELECT id, :report_id FROM platform_groups WHERE is_active = 1'
            );
            $groupFeed->execute(['report_id' => $reportId]);

            if ($encryptedClue !== null) {
                $insertClue = $pdo->prepare(
                    'INSERT INTO private_ownership_clues (lost_report_id, clue_ciphertext)
                     VALUES (:report_id, :clue_ciphertext)'
                );
                $insertClue->execute([
                    'report_id' => $reportId,
                    'clue_ciphertext' => $encryptedClue,
                ]);
            }

            try {
                MatchingService::generateForReport($pdo, $reportId);
            } catch (Throwable $matchingException) {
                // Reporting must remain available even if matching is temporarily unavailable.
                error_log('Automatic matching failed for report ' . $reportId . ': ' . $matchingException->getMessage());
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Report creation failed: ' . $exception->getMessage());

            JsonResponse::send([
                'success' => false,
                'message' => 'Report haijahifadhiwa. Tafadhali jaribu tena.',
            ], 500);
        }

        // Only public report fields are shared; private ownership clues are never loaded here.
        $shareMessage = WhatsAppShareMessage::build([
            'report_type' => $reportType,
            'item_name' => trim($itemName),
            'description' => trim($description),
            'location' => trim($location),
            'incident_date' => $incidentDate,
            'reference_code' => $referenceCode,
        ]);

        JsonResponse::send([
            'success' => true,
            'message' => 'Report imepokelewa kikamilifu.',
            'data' => [
                'id' => $reportId,
                'reference_code' => $referenceCode,
                'report_type' => $reportType,
                'status' => 'submitted',
                'whatsapp_message' => $shareMessage,
                'whatsapp_share_url' => WhatsAppShareMessage::shareUrl($shareMessage),
                'whatsapp_delivery_status' => 'manual_share_required',
            ],
        ], 201);
    }


    /**
     * Update a report owned by the signed-in member.
     * Existing confidential evidence is preserved unless a replacement is supplied.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $user
     */
    public static function update(PDO $pdo, int $reportId, array $input, array $user): void
    {
        $currentStatement = $pdo->prepare(
            'SELECT id, user_id, report_type, status
             FROM reports
             WHERE id = :id
             LIMIT 1'
        );
        $currentStatement->execute(['id' => $reportId]);
        $current = $currentStatement->fetch(PDO::FETCH_ASSOC);

        if (!$current || (int) $current['user_id'] !== (int) $user['id']) {
            JsonResponse::send(['success' => false, 'message' => 'Ripoti haipatikani.'], 404);
        }

        if (!in_array($current['status'], ['submitted', 'under_review', 'possible_match'], true)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Ripoti hii haiwezi kuhaririwa baada ya hatua ya uhakiki kuanza.',
            ], 409);
        }

        $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT);
        $itemName = self::stringValue($input, 'item_name');
        $description = self::stringValue($input, 'description');
        $incidentDate = self::stringValue($input, 'incident_date');
        $location = self::stringValue($input, 'location');
        $colour = self::optionalString($input, 'colour');
        $brandModel = self::optionalString($input, 'brand_model');
        $distinctiveFeatures = self::optionalString($input, 'distinctive_features');
        $approximateTime = self::optionalString($input, 'approximate_time');
        $custodyLocation = self::optionalString($input, 'custody_location');
        $ownershipClue = self::optionalString($input, 'ownership_clue');

        if ($categoryId === false || $categoryId < 1
            || $itemName === null || $description === null
            || $incidentDate === null || $location === null
            || $colour === false || $brandModel === false
            || $distinctiveFeatures === false || $approximateTime === false
            || $custodyLocation === false || $ownershipClue === false) {
            self::validationError('Taarifa za ripoti haziko kwenye muundo sahihi.');
        }

        if (mb_strlen($itemName) < 2 || mb_strlen($itemName) > 120
            || mb_strlen($description) < 5 || mb_strlen($description) > 5000
            || mb_strlen($location) < 2 || mb_strlen($location) > 180
            || ($colour !== null && mb_strlen($colour) > 60)
            || ($brandModel !== null && mb_strlen($brandModel) > 120)
            || ($distinctiveFeatures !== null && mb_strlen($distinctiveFeatures) > 2000)
            || ($custodyLocation !== null && mb_strlen($custodyLocation) > 180)
            || ($ownershipClue !== null && mb_strlen($ownershipClue) > 2000)) {
            self::validationError('Baadhi ya taarifa zimezidi urefu unaoruhusiwa.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $incidentDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (!$date || ($dateErrors !== false
            && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $incidentDate) {
            self::validationError('Tarehe lazima iwe kwenye muundo wa YYYY-MM-DD.');
        }

        if ($approximateTime !== null
            && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $approximateTime)) {
            self::validationError('Muda lazima uwe kwenye muundo wa HH:MM au HH:MM:SS.');
        }

        if ($current['report_type'] === 'lost' && $ownershipClue !== null && trim($ownershipClue) === '') {
            self::validationError('Siri ya umiliki haiwezi kuwa tupu.');
        }
        if ($current['report_type'] === 'found' && ($custodyLocation === null || trim($custodyLocation) === '')) {
            self::validationError('Taja mahali ambapo kitu kilichopatikana kimehifadhiwa.');
        }

        $categoryStatement = $pdo->prepare(
            'SELECT id FROM item_categories WHERE id = :id AND is_active = 1 LIMIT 1'
        );
        $categoryStatement->execute(['id' => $categoryId]);
        if ($categoryStatement->fetchColumn() === false) {
            self::validationError('Aina ya kitu haipatikani au haijaruhusiwa.');
        }

        $encryptedClue = null;
        if ($current['report_type'] === 'lost' && $ownershipClue !== null) {
            try {
                $encryptedClue = SecretEncryption::encrypt(trim($ownershipClue));
            } catch (Throwable $exception) {
                error_log('Ownership clue update encryption failed: ' . $exception->getMessage());
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Taarifa ya siri haikuweza kulindwa. Hakuna mabadiliko yaliyohifadhiwa.',
                ], 503);
            }
        }

        try {
            $pdo->beginTransaction();

            // Re-check the report state under a row lock to prevent an edit racing
            // with claim submission or Admin verification.
            $lockedReport = $pdo->prepare(
                'SELECT user_id, status FROM reports WHERE id = :id LIMIT 1 FOR UPDATE'
            );
            $lockedReport->execute(['id' => $reportId]);
            $locked = $lockedReport->fetch(PDO::FETCH_ASSOC);

            if (!$locked || (int) $locked['user_id'] !== (int) $user['id']) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Ripoti haipatikani.'], 404);
            }

            if (!in_array($locked['status'], ['submitted', 'under_review', 'possible_match'], true)) {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Ripoti hii haiwezi kuhaririwa baada ya hatua ya uhakiki kuanza.',
                ], 409);
            }

            $update = $pdo->prepare(
                'UPDATE reports
                 SET category_id = :category_id, item_name = :item_name,
                     description = :description, colour = :colour,
                     brand_model = :brand_model, distinctive_features = :distinctive_features,
                     incident_date = :incident_date, approximate_time = :approximate_time,
                     location = :location, custody_location = :custody_location
                 WHERE id = :id AND user_id = :user_id'
            );
            $update->execute([
                'category_id' => $categoryId,
                'item_name' => trim($itemName),
                'description' => trim($description),
                'colour' => self::nullableTrim($colour),
                'brand_model' => self::nullableTrim($brandModel),
                'distinctive_features' => self::nullableTrim($distinctiveFeatures),
                'incident_date' => $incidentDate,
                'approximate_time' => $approximateTime,
                'location' => trim($location),
                'custody_location' => self::nullableTrim($custodyLocation),
                'id' => $reportId,
                'user_id' => $user['id'],
            ]);

            if ($encryptedClue !== null) {
                $clueUpdate = $pdo->prepare(
                    'INSERT INTO private_ownership_clues (lost_report_id, clue_ciphertext)
                     VALUES (:report_id, :clue)
                     ON DUPLICATE KEY UPDATE clue_ciphertext = VALUES(clue_ciphertext)'
                );
                $clueUpdate->execute(['report_id' => $reportId, 'clue' => $encryptedClue]);
            }

            // Only unreviewed suggestions are recalculated. Claims and officer decisions
            // are never silently removed or overwritten by an owner editing a report.
            $deleteSuggestions = $pdo->prepare(
                "DELETE FROM matches
                 WHERE review_status = 'suggested'
                   AND (lost_report_id = :lost_id OR found_report_id = :found_id)"
            );
            $deleteSuggestions->execute(['lost_id' => $reportId, 'found_id' => $reportId]);

            $activity = $pdo->prepare(
                'INSERT INTO case_activity_logs (report_id, actor_user_id, action, details)
                 VALUES (:report_id, :actor_id, :action, :details)'
            );
            $activity->execute([
                'report_id' => $reportId,
                'actor_id' => $user['id'],
                'action' => 'report_updated',
                'details' => 'Mmiliki amesasisha taarifa za ripoti.',
            ]);

            try {
                MatchingService::generateForReport($pdo, $reportId);
            } catch (Throwable $matchingException) {
                error_log('Matching refresh failed for updated report ' . $reportId . ': ' . $matchingException->getMessage());
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Report update failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Mabadiliko hayakuhifadhiwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Ripoti imesasishwa na matching imefanyiwa tathmini upya.',
        ]);
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function mine(PDO $pdo, array $user): void
    {
        $statement = $pdo->prepare(
            "SELECT r.id, r.reference_code, r.report_type, r.category_id, r.item_name,
                    r.description, r.colour, r.brand_model, r.incident_date,
                    r.approximate_time, r.location,
                    r.status, r.created_at, c.name AS category,
                    (SELECT JSON_ARRAYAGG(JSON_OBJECT('id', a.id)) FROM report_attachments a WHERE a.report_id = r.id) AS attachments
             FROM reports r
             INNER JOIN item_categories c ON c.id = r.category_id
             WHERE r.user_id = :user_id
             ORDER BY r.created_at DESC"
        );
        $statement->execute(['user_id' => $user['id']]);

        JsonResponse::send([
            'success' => true,
            'data' => ['reports' => $statement->fetchAll()],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function stringValue(array $input, string $key, bool $required = true): string|false|null
    {
        if (!array_key_exists($key, $input) || $input[$key] === null) {
            return $required ? null : null;
        }

        return is_string($input[$key]) ? trim($input[$key]) : false;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function optionalString(array $input, string $key): string|false|null
    {
        if (!array_key_exists($key, $input) || $input[$key] === null || $input[$key] === '') {
            return null;
        }

        return is_string($input[$key]) ? trim($input[$key]) : false;
    }

    private static function nullableTrim(?string $value): ?string
    {
        return $value === null || $value === '' ? null : trim($value);
    }

    private static function validationError(string $message): void
    {
        JsonResponse::send([
            'success' => false,
            'message' => $message,
        ], 422);
    }
}
