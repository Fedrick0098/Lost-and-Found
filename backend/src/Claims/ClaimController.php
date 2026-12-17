<?php
declare(strict_types=1);

namespace App\Claims;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class ClaimController
{
    public static function create(PDO $pdo, int $userId, array $input): void
    {
        $matchId = filter_var($input['match_id'] ?? null, FILTER_VALIDATE_INT);
        $message = $input['message'] ?? null;

        if ($matchId === false || $matchId < 1
            || ($message !== null && (!is_string($message) || mb_strlen($message) > 2000))) {
            self::error('Taarifa za claim haziko sahihi.');
        }

        try {
            $pdo->beginTransaction();

            $matchStatement = $pdo->prepare(
                'SELECT m.id, m.review_status, lost.id AS lost_report_id,
                        lost.user_id AS lost_owner_id, lost.status AS lost_status,
                        found.id AS found_report_id, found.user_id AS found_owner_id,
                        found.status AS found_status
                 FROM matches m
                 INNER JOIN reports lost ON lost.id = m.lost_report_id
                 INNER JOIN reports found ON found.id = m.found_report_id
                 WHERE m.id = :match_id
                 FOR UPDATE'
            );
            $matchStatement->execute(['match_id' => $matchId]);
            $match = $matchStatement->fetch();

            if (!$match) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Match haijapatikana.'], 404);
            }

            if ((int) $match['lost_owner_id'] !== $userId) {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Claim inaweza kufunguliwa na aliyejisajili kwenye report ya kitu kilichopotea pekee.',
                ], 403);
            }

            if (!in_array($match['review_status'], ['suggested', 'officer_review'], true)
                || in_array($match['lost_status'], ['claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived'], true)
                || in_array($match['found_status'], ['claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived'], true)) {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Match hii haiwezi kupokea claim kwa sasa.',
                ], 409);
            }

            $activeClaimStatement = $pdo->prepare(
                "SELECT id FROM claims
                 WHERE match_id = :match_id
                   AND status IN ('pending', 'more_information_required', 'approved')
                 LIMIT 1"
            );
            $activeClaimStatement->execute(['match_id' => $matchId]);

            if ($activeClaimStatement->fetchColumn() !== false) {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Tayari kuna claim inayoendelea kwa match hii.',
                ], 409);
            }

            $insert = $pdo->prepare(
                'INSERT INTO claims (match_id, claimant_user_id, message)
                 VALUES (:match_id, :claimant_user_id, :message)'
            );
            $insert->execute([
                'match_id' => $matchId,
                'claimant_user_id' => $userId,
                'message' => $message === null ? null : trim($message),
            ]);
            $claimId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "UPDATE matches SET review_status = 'officer_review' WHERE id = :match_id"
            )->execute(['match_id' => $matchId]);

            $pdo->prepare(
                "UPDATE reports
                 SET status = 'claim_pending'
                 WHERE id IN (:lost_report_id, :found_report_id)
                   AND status IN ('submitted', 'under_review', 'possible_match', 'verification_required')"
            )->execute([
                'lost_report_id' => $match['lost_report_id'],
                'found_report_id' => $match['found_report_id'],
            ]);

            $notifyOfficers = $pdo->prepare(
                "INSERT INTO notifications (user_id, event_type, title, message, related_report_id, related_claim_id)
                 SELECT u.id, 'claim_submitted', 'Claim mpya inasubiri ukaguzi',
                        'Kuna claim mpya inayohitaji uhakiki wa Officer.', :report_id, :claim_id
                 FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE r.name = 'officer' AND u.account_status = 'active'"
            );
            $notifyOfficers->execute([
                'report_id' => $match['lost_report_id'],
                'claim_id' => $claimId,
            ]);

            // Keep the student who submitted the found-item report informed,
            // without disclosing the claimant's personal details.
            if ((int) $match['found_owner_id'] !== $userId) {
                $notifyFinder = $pdo->prepare(
                    "INSERT INTO notifications
                        (user_id, event_type, title, message, related_report_id, related_claim_id)
                     VALUES
                        (:user_id, 'claim_submitted', 'Claim inafanyiwa uhakiki',
                         'Mtu amewasilisha claim kuhusu kitu ulichoripoti kuwa umekipata. Officer anahakiki taarifa.',
                         :report_id, :claim_id)"
                );
                $notifyFinder->execute([
                    'user_id' => $match['found_owner_id'],
                    'report_id' => $match['found_report_id'],
                    'claim_id' => $claimId,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Claim creation failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Claim haikufunguliwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Claim imetumwa kwa Officer kwa ajili ya uhakiki.',
            'data' => ['claim_id' => $claimId, 'status' => 'pending'],
        ], 201);
    }

    public static function respond(PDO $pdo, int $claimId, int $userId, array $input): void
    {
        $response = $input['message'] ?? null;

        if (!is_string($response) || mb_strlen(trim($response)) < 5 || mb_strlen($response) > 2000) {
            self::error('Jibu lazima liwe na herufi 5 hadi 2,000.');
        }

        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'SELECT c.id, c.match_id, c.claimant_user_id, c.status,
                        m.lost_report_id
                 FROM claims c
                 INNER JOIN matches m ON m.id = c.match_id
                 WHERE c.id = :claim_id
                 FOR UPDATE'
            );
            $statement->execute(['claim_id' => $claimId]);
            $claim = $statement->fetch();

            if (!$claim) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Claim haijapatikana.'], 404);
            }

            if ((int) $claim['claimant_user_id'] !== $userId) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Huna ruhusa ya kujibu claim hii.'], 403);
            }

            if ($claim['status'] !== 'more_information_required') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Jibu linaweza kutumwa pale Officer anapoomba taarifa zaidi.',
                ], 409);
            }

            $update = $pdo->prepare(
                "UPDATE claims SET message = :message, status = 'pending' WHERE id = :claim_id"
            );
            $update->execute([
                'message' => trim($response),
                'claim_id' => $claimId,
            ]);

            $log = $pdo->prepare(
                'INSERT INTO case_activity_logs (report_id, actor_user_id, action, details)
                 VALUES (:report_id, :actor_id, :action, :details)'
            );
            $log->execute([
                'report_id' => $claim['lost_report_id'],
                'actor_id' => $userId,
                'action' => 'claimant_response',
                'details' => json_encode(['claim_id' => $claimId], JSON_THROW_ON_ERROR),
            ]);

            $notify = $pdo->prepare(
                "INSERT INTO notifications (user_id, event_type, title, message, related_report_id, related_claim_id)
                 SELECT u.id, 'claimant_response', 'Jibu la claim limepokelewa',
                        'Mwanafunzi ametuma taarifa za ziada kwa claim inayosubiri uhakiki.',
                        :report_id, :claim_id
                 FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE r.name = 'officer' AND u.account_status = 'active'"
            );
            $notify->execute([
                'report_id' => $claim['lost_report_id'],
                'claim_id' => $claimId,
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Claim response failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Jibu halikuhifadhiwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Taarifa za ziada zimetumwa kwa Officer.',
            'data' => ['claim_id' => $claimId, 'status' => 'pending'],
        ]);
    }

    public static function mine(PDO $pdo, int $userId): void
    {
        $statement = $pdo->prepare(
            'SELECT c.id, c.match_id, c.message, c.status, c.decision_reason,
                    c.reviewed_at, c.created_at,
                    m.score AS match_score,
                    lost.reference_code AS lost_reference_code,
                    lost.item_name AS lost_item_name,
                    found.reference_code AS found_reference_code,
                    found.item_name AS found_item_name
             FROM claims c
             INNER JOIN matches m ON m.id = c.match_id
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             WHERE c.claimant_user_id = :user_id
             ORDER BY c.created_at DESC'
        );
        $statement->execute(['user_id' => $userId]);

        JsonResponse::send([
            'success' => true,
            'data' => ['claims' => $statement->fetchAll()],
        ]);
    }

    private static function error(string $message): void
    {
        JsonResponse::send(['success' => false, 'message' => $message], 422);
    }
}
