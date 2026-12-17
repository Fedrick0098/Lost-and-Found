<?php
declare(strict_types=1);

namespace App\Msimamizi;

use App\Http\JsonResponse;
use App\Security\SecretEncryption;
use PDO;
use Throwable;

final class MsimamiziClaimController
{
    public static function index(PDO $pdo): void
    {
        $status = $_GET['status'] ?? null;
        $allowed = ['pending', 'more_information_required', 'approved', 'rejected'];

        if ($status !== null && (!is_string($status) || !in_array($status, $allowed, true))) {
            self::error('Hali ya claim haikubaliki.');
        }

        $where = $status === null ? '' : 'WHERE c.status = :status';
        $statement = $pdo->prepare(
            "SELECT c.id, c.match_id, c.message, c.status, c.created_at,
                    u.id AS claimant_user_id, u.full_name AS claimant_name,
                    u.email AS claimant_email,
                    m.score AS match_score,
                    lost.id AS lost_report_id, lost.reference_code AS lost_reference_code,
                    lost.item_name AS lost_item_name,
                    found.id AS found_report_id, found.reference_code AS found_reference_code,
                    found.item_name AS found_item_name
             FROM claims c
             INNER JOIN users u ON u.id = c.claimant_user_id
             INNER JOIN matches m ON m.id = c.match_id
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             {$where}
             ORDER BY c.created_at ASC"
        );

        if ($status !== null) {
            $statement->execute(['status' => $status]);
        } else {
            $statement->execute();
        }

        JsonResponse::send([
            'success' => true,
            'data' => ['claims' => $statement->fetchAll()],
        ]);
    }

    public static function show(PDO $pdo, int $claimId): void
    {
        $statement = $pdo->prepare(
            'SELECT c.id, c.match_id, c.message, c.status, c.decision_reason,
                    c.created_at, c.reviewed_at,
                    u.id AS claimant_user_id, u.full_name AS claimant_name,
                    u.email AS claimant_email, u.phone AS claimant_phone,
                    m.score AS match_score, m.reasons AS match_reasons,
                    lost.id AS lost_report_id, lost.reference_code AS lost_reference_code,
                    lost.item_name AS lost_item_name, lost.description AS lost_description,
                    lost.colour AS lost_colour, lost.brand_model AS lost_brand_model,
                    lost.distinctive_features AS lost_distinctive_features,
                    lost.incident_date AS lost_incident_date, lost.location AS lost_location,
                    found.id AS found_report_id, found.reference_code AS found_reference_code,
                    found.item_name AS found_item_name, found.description AS found_description,
                    found.colour AS found_colour, found.brand_model AS found_brand_model,
                    found.distinctive_features AS found_distinctive_features,
                    found.incident_date AS found_incident_date, found.location AS found_location,
                    found.custody_location
             FROM claims c
             INNER JOIN users u ON u.id = c.claimant_user_id
             INNER JOIN matches m ON m.id = c.match_id
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             WHERE c.id = :claim_id
             LIMIT 1'
        );
        $statement->execute(['claim_id' => $claimId]);
        $claim = $statement->fetch();

        if (!$claim) {
            JsonResponse::send(['success' => false, 'message' => 'Claim haijapatikana.'], 404);
        }

        $clueStatement = $pdo->prepare(
            'SELECT clue_ciphertext FROM private_ownership_clues
             WHERE lost_report_id = :report_id LIMIT 1'
        );
        $clueStatement->execute(['report_id' => $claim['lost_report_id']]);
        $ciphertext = $clueStatement->fetchColumn();
        $claim['ownership_clue'] = null;

        if (is_string($ciphertext)) {
            try {
                $claim['ownership_clue'] = SecretEncryption::decrypt($ciphertext);
            } catch (Throwable $exception) {
                error_log('Claim clue decryption failed for claim ' . $claimId);
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Siri ya umiliki haiwezi kufunguliwa kwa sasa.',
                ], 503);
            }
        }

        $decodedReasons = json_decode((string) $claim['match_reasons'], true);
        $claim['match_reasons'] = is_array($decodedReasons) ? $decodedReasons : [];

        JsonResponse::send([
            'success' => true,
            'data' => ['claim' => $claim],
        ]);
    }

    public static function decide(PDO $pdo, int $claimId, int $officerId, array $input): void
    {
        $status = $input['status'] ?? null;
        $reason = $input['decision_reason'] ?? null;

        if (!is_string($status)
            || !in_array($status, ['approved', 'rejected', 'more_information_required'], true)
            || ($reason !== null && (!is_string($reason) || mb_strlen($reason) > 2000))
            || (in_array($status, ['rejected', 'more_information_required'], true)
                && (!is_string($reason) || trim($reason) === ''))) {
            self::error('Uamuzi au sababu ya uamuzi si sahihi.');
        }

        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'SELECT c.id, c.match_id, c.claimant_user_id, c.status,
                        m.lost_report_id, m.found_report_id,
                        found.user_id AS found_owner_id
                 FROM claims c
                 INNER JOIN matches m ON m.id = c.match_id
                 INNER JOIN reports found ON found.id = m.found_report_id
                 WHERE c.id = :claim_id
                 FOR UPDATE'
            );
            $statement->execute(['claim_id' => $claimId]);
            $claim = $statement->fetch();

            if (!$claim) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Claim haijapatikana.'], 404);
            }

            if (!in_array($claim['status'], ['pending', 'more_information_required'], true)) {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Claim hii tayari imefanyiwa uamuzi wa mwisho.',
                ], 409);
            }

            $update = $pdo->prepare(
                'UPDATE claims
                 SET status = :status, decision_reason = :reason,
                     reviewed_by = :officer_id, reviewed_at = NOW()
                 WHERE id = :claim_id'
            );
            $update->execute([
                'status' => $status,
                'reason' => $reason === null ? null : trim($reason),
                'officer_id' => $officerId,
                'claim_id' => $claimId,
            ]);

            if ($status === 'rejected') {
                $pdo->prepare(
                    "UPDATE matches SET review_status = 'dismissed' WHERE id = :match_id"
                )->execute(['match_id' => $claim['match_id']]);
                $pdo->prepare(
                    "UPDATE reports SET status = 'under_review'
                     WHERE id IN (:lost_report_id, :found_report_id)
                       AND status = 'claim_pending'"
                )->execute([
                    'lost_report_id' => $claim['lost_report_id'],
                    'found_report_id' => $claim['found_report_id'],
                ]);
            }

            $title = $status === 'approved'
                ? 'Claim imeidhinishwa'
                : ($status === 'rejected' ? 'Claim imekataliwa' : 'Taarifa zaidi zinahitajika');
            $message = $status === 'approved'
                ? 'Claim yako imeidhinishwa. Wasiliana na ofisi kwa hatua ya makabidhiano.'
                : ($status === 'rejected'
                    ? 'Claim yako imekataliwa. Fungua taarifa za claim kuona sababu.'
                    : 'Msimamizi anahitaji taarifa zaidi. Fungua claim kuona maelekezo.');

            $notify = $pdo->prepare(
                "INSERT INTO notifications
                    (user_id, event_type, title, message, related_report_id, related_claim_id)
                 VALUES (:user_id, 'claim_decision', :title, :message, :report_id, :claim_id)"
            );
            $notify->execute([
                'user_id' => $claim['claimant_user_id'],
                'title' => $title,
                'message' => $message,
                'report_id' => $claim['lost_report_id'],
                'claim_id' => $claimId,
            ]);

            // Keep the student who reported the found item informed without
            // exposing the claimant's identity or private ownership evidence.
            if ((int) $claim['found_owner_id'] !== (int) $claim['claimant_user_id']) {
                $finderMessage = $status === 'approved'
                    ? 'Msimamizi amekamilisha uhakiki wa claim. Kesi inaelekea kwenye hatua ya makabidhiano.'
                    : ($status === 'rejected'
                        ? 'Claim iliyohusishwa na ripoti yako haikuidhinishwa baada ya uhakiki. Kesi itaendelea kusimamiwa na Msimamizi.'
                        : 'Msimamizi anaomba taarifa zaidi kabla ya kufanya uamuzi wa mwisho kuhusu claim inayohusiana na ripoti yako.');

                $notifyFinder = $pdo->prepare(
                    "INSERT INTO notifications
                        (user_id, event_type, title, message, related_report_id, related_claim_id)
                     VALUES
                        (:user_id, 'claim_decision', 'Taarifa ya uhakiki wa claim',
                         :message, :report_id, :claim_id)"
                );
                $notifyFinder->execute([
                    'user_id' => (int) $claim['found_owner_id'],
                    'message' => $finderMessage,
                    'report_id' => $claim['found_report_id'],
                    'claim_id' => $claimId,
                ]);
            }

            $log = $pdo->prepare(
                'INSERT INTO case_activity_logs (report_id, actor_user_id, action, details)
                 VALUES (:report_id, :actor_id, :action, :details)'
            );
            $log->execute([
                'report_id' => $claim['lost_report_id'],
                'actor_id' => $officerId,
                'action' => 'claim_decision',
                'details' => json_encode([
                    'claim_id' => $claimId,
                    'decision' => $status,
                    'reason' => $reason,
                ], JSON_THROW_ON_ERROR),
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Msimamizi claim decision failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Uamuzi haukuhifadhiwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Uamuzi wa claim umehifadhiwa.',
            'data' => ['claim_id' => $claimId, 'status' => $status],
        ]);
    }

    public static function handover(PDO $pdo, int $claimId, int $officerId, array $input): void
    {
        $notes = $input['notes'] ?? null;

        if ($notes !== null && (!is_string($notes) || mb_strlen($notes) > 2000)) {
            self::error('Maelezo ya makabidhiano si sahihi.');
        }

        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'SELECT c.id, c.match_id, c.claimant_user_id, c.status,
                        m.lost_report_id, m.found_report_id, m.review_status,
                        lost.status AS lost_status, found.status AS found_status,
                        found.user_id AS found_owner_id
                 FROM claims c
                 INNER JOIN matches m ON m.id = c.match_id
                 INNER JOIN reports lost ON lost.id = m.lost_report_id
                 INNER JOIN reports found ON found.id = m.found_report_id
                 WHERE c.id = :claim_id
                 FOR UPDATE'
            );
            $statement->execute(['claim_id' => $claimId]);
            $claim = $statement->fetch();

            if (!$claim) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Claim haijapatikana.'], 404);
            }

            if ($claim['status'] !== 'approved') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Claim lazima iwe imeidhinishwa kabla ya makabidhiano.',
                ], 409);
            }

            if ($claim['lost_status'] !== 'claim_pending'
                || $claim['found_status'] !== 'claim_pending') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Report zote mbili lazima ziwe kwenye hatua ya kusubiri makabidhiano.',
                ], 409);
            }

            $insert = $pdo->prepare(
                'INSERT INTO handovers
                    (claim_id, officer_id, recipient_user_id, handed_over_at, notes)
                 VALUES (:claim_id, :officer_id, :recipient_user_id, NOW(), :notes)'
            );
            $insert->execute([
                'claim_id' => $claimId,
                'officer_id' => $officerId,
                'recipient_user_id' => $claim['claimant_user_id'],
                'notes' => $notes === null ? null : trim($notes),
            ]);

            $pdo->prepare(
                "UPDATE reports SET status = 'returned'
                 WHERE id IN (:lost_report_id, :found_report_id)"
            )->execute([
                'lost_report_id' => $claim['lost_report_id'],
                'found_report_id' => $claim['found_report_id'],
            ]);

            $pdo->prepare(
                "UPDATE matches SET review_status = 'confirmed' WHERE id = :match_id"
            )->execute(['match_id' => $claim['match_id']]);

            $log = $pdo->prepare(
                'INSERT INTO case_activity_logs (report_id, actor_user_id, action, details)
                 VALUES (:report_id, :actor_id, :action, :details)'
            );

            foreach ([$claim['lost_report_id'], $claim['found_report_id']] as $reportId) {
                $log->execute([
                    'report_id' => $reportId,
                    'actor_id' => $officerId,
                    'action' => 'item_handed_over',
                    'details' => json_encode([
                        'claim_id' => $claimId,
                        'recipient_user_id' => (int) $claim['claimant_user_id'],
                    ], JSON_THROW_ON_ERROR),
                ]);
            }

            $notify = $pdo->prepare(
                "INSERT INTO notifications
                    (user_id, event_type, title, message, related_report_id, related_claim_id)
                 VALUES (:user_id, 'item_handed_over', 'Makabidhiano yamekamilika',
                         'Makabidhiano ya kitu chako yameandikishwa na Msimamizi.', :report_id, :claim_id)"
            );
            $notify->execute([
                'user_id' => $claim['claimant_user_id'],
                'report_id' => $claim['lost_report_id'],
                'claim_id' => $claimId,
            ]);

            // Notify the student who reported finding the item as well.
            if ((int) $claim['found_owner_id'] !== (int) $claim['claimant_user_id']) {
                $notifyFinder = $pdo->prepare(
                    "INSERT INTO notifications
                        (user_id, event_type, title, message, related_report_id, related_claim_id)
                     VALUES
                        (:user_id, 'item_handed_over', 'Kesi ya kitu ulichopata imefungwa',
                         'Msimamizi amekamilisha makabidhiano ya kitu ulichoripoti kukipata.',
                         :report_id, :claim_id)"
                );
                $notifyFinder->execute([
                    'user_id' => $claim['found_owner_id'],
                    'report_id' => $claim['found_report_id'],
                    'claim_id' => $claimId,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Handover recording failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Makabidhiano hayakuhifadhiwa. Hakikisha claim imeidhinishwa.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Makabidhiano halisi yamehifadhiwa na case imefungwa.',
            'data' => ['claim_id' => $claimId, 'status' => 'returned'],
        ]);
    }

    private static function error(string $message): void
    {
        JsonResponse::send(['success' => false, 'message' => $message], 422);
    }
}
