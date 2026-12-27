<?php
declare(strict_types=1);

namespace App\Officer;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class MatchController
{
    public static function index(PDO $pdo): void
    {
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $pageSize = 20;

        if ($page === false || $page < 1 || $page > 10000) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Namba ya ukurasa si sahihi.',
            ], 422);
        }

        $offset = ($page - 1) * $pageSize;

        $countStatement = $pdo->query(
            "SELECT COUNT(*)
             FROM matches m
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             WHERE m.review_status IN ('suggested', 'officer_review')
               AND lost.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')
               AND found.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')"
        );
        $total = (int) $countStatement->fetchColumn();

        $statement = $pdo->prepare(
            "SELECT m.id, m.score, m.reasons, m.review_status, m.created_at,
                    lost.id AS lost_report_id,
                    lost.reference_code AS lost_reference_code,
                    lost.item_name AS lost_item_name,
                    lost.description AS lost_description,
                    lost.colour AS lost_colour,
                    lost.brand_model AS lost_brand_model,
                    lost.incident_date AS lost_incident_date,
                    lost.location AS lost_location,
                    found.id AS found_report_id,
                    found.reference_code AS found_reference_code,
                    found.item_name AS found_item_name,
                    found.description AS found_description,
                    found.colour AS found_colour,
                    found.brand_model AS found_brand_model,
                    found.incident_date AS found_incident_date,
                    found.location AS found_location,
                    category.name AS category
             FROM matches m
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             INNER JOIN item_categories category ON category.id = lost.category_id
             WHERE m.review_status IN ('suggested', 'officer_review')
               AND lost.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')
               AND found.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')
             ORDER BY m.score DESC, m.created_at DESC
             LIMIT :limit OFFSET :offset"
        );
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $matches = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($matches as &$match) {
            $decodedReasons = json_decode((string) $match['reasons'], true);
            $match['reasons'] = is_array($decodedReasons) ? $decodedReasons : [];
        }
        unset($match);

        JsonResponse::send([
            'success' => true,
            'data' => [
                'matches' => $matches,
                'pagination' => [
                    'page' => $page,
                    'page_size' => $pageSize,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $pageSize),
                ],
            ],
        ]);
    }
    public static function decide(PDO $pdo, int $matchId, int $adminId, array $input): void
    {
        $decision = $input['decision'] ?? null;
        $reason = $input['reason'] ?? null;

        if (!in_array($decision, ['confirmed', 'dismissed'], true)
            || ($reason !== null && (!is_string($reason) || mb_strlen(trim($reason)) > 2000))
            || ($decision === 'dismissed' && (!is_string($reason) || mb_strlen(trim($reason)) < 5))) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Chagua kuthibitisha au kukataa match; ukiikataa, eleza sababu.',
            ], 422);
        }

        try {
            $pdo->beginTransaction();

            $lookup = $pdo->prepare(
                "SELECT m.review_status, m.lost_report_id, m.found_report_id,
                        lost.user_id AS lost_owner_id, lost.reference_code AS lost_reference_code,
                        lost.status AS lost_status,
                        found.reference_code AS found_reference_code,
                        found.status AS found_status
                 FROM matches m
                 INNER JOIN reports lost ON lost.id = m.lost_report_id
                 INNER JOIN reports found ON found.id = m.found_report_id
                 WHERE m.id = :match_id
                 FOR UPDATE"
            );
            $lookup->execute(['match_id' => $matchId]);
            $match = $lookup->fetch(PDO::FETCH_ASSOC);

            if (!$match) {
                $pdo->rollBack();
                JsonResponse::send(['success' => false, 'message' => 'Match haijapatikana.'], 404);
            }

            if ($match['review_status'] !== 'officer_review') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Match lazima ianze kukaguliwa kabla ya uamuzi.',
                ], 409);
            }

            $blockedReportStatuses = [
                'claim_pending',
                'approved_for_handover',
                'returned',
                'rejected',
                'archived',
            ];
            if (in_array($match['lost_status'], $blockedReportStatuses, true)
                || in_array($match['found_status'], $blockedReportStatuses, true)) {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Ripoti mojawapo tayari iko kwenye hatua inayozuia uamuzi wa match.',
                ], 409);
            }

            $update = $pdo->prepare(
                'UPDATE matches SET review_status = :decision WHERE id = :match_id'
            );
            $update->execute(['decision' => $decision, 'match_id' => $matchId]);

            $title = $decision === 'confirmed'
                ? 'Ulinganifu umethibitishwa na Msimamizi'
                : 'Ulinganifu haujathibitishwa';
            $message = $decision === 'confirmed'
                ? 'Msimamizi amethibitisha kuwa taarifa ya kitu kilichopatikana inaweza kuhusiana na ripoti yako '
                    . $match['lost_reference_code']
                    . '. Sasa unaweza kuwasilisha claim ili umiliki uhakikiwe.'
                : 'Baada ya ukaguzi, Msimamizi ameamua kuwa taarifa hii haiwezi kuthibitishwa kuwa inahusiana na ripoti yako '
                    . $match['lost_reference_code'] . '. Sababu: ' . trim((string) $reason);

            $notification = $pdo->prepare(
                "INSERT INTO notifications
                    (user_id, event_type, title, message, related_report_id)
                 VALUES
                    (:user_id, :event_type, :title, :message, :related_report_id)"
            );
            $notification->execute([
                'user_id' => (int) $match['lost_owner_id'],
                'event_type' => $decision === 'confirmed' ? 'match_confirmed' : 'match_dismissed',
                'title' => $title,
                'message' => $message,
                'related_report_id' => (int) $match['found_report_id'],
            ]);

            $activity = $pdo->prepare(
                'INSERT INTO case_activity_logs (report_id, actor_user_id, action, details)
                 VALUES (:report_id, :actor_id, :action, :details)'
            );
            $activityDetails = json_encode([
                'match_id' => $matchId,
                'decision' => $decision,
                'reason' => $reason === null ? null : trim((string) $reason),
                'related_report_id' => (int) $match['found_report_id'],
            ], JSON_THROW_ON_ERROR);

            foreach ([(int) $match['lost_report_id'], (int) $match['found_report_id']] as $reportId) {
                $activity->execute([
                    'report_id' => $reportId,
                    'actor_id' => $adminId,
                    'action' => 'match_decision',
                    'details' => $activityDetails,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Match decision failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Uamuzi haukuhifadhiwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => $decision === 'confirmed'
                ? 'Match imethibitishwa. Mwanafunzi amearifiwa.'
                : 'Match imekataliwa. Mwanafunzi amearifiwa.',
            'data' => ['match_id' => $matchId, 'review_status' => $decision],
        ]);
    }

    public static function markForReview(PDO $pdo, int $matchId): void
    {
        $lookup = $pdo->prepare(
            "SELECT m.review_status, m.found_report_id, lost.user_id, lost.reference_code,
                    lost.status AS lost_status, found.status AS found_status
             FROM matches m
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             WHERE m.id = :match_id
             LIMIT 1"
        );
        $lookup->execute(['match_id' => $matchId]);
        $match = $lookup->fetch(PDO::FETCH_ASSOC);

        if (!$match) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Match haijapatikana.',
            ], 404);
        }

        $blockedReportStatuses = [
            'claim_pending',
            'approved_for_handover',
            'returned',
            'rejected',
            'archived',
        ];
        if (in_array($match['lost_status'], $blockedReportStatuses, true)
            || in_array($match['found_status'], $blockedReportStatuses, true)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Ripoti mojawapo tayari iko kwenye hatua inayozuia ukaguzi wa match.',
            ], 409);
        }

        if ($match['review_status'] === 'suggested') {
            $update = $pdo->prepare(
                "UPDATE matches
                 SET review_status = 'officer_review'
                 WHERE id = :match_id AND review_status = 'suggested'"
            );
            $update->execute(['match_id' => $matchId]);

            if ($update->rowCount() === 1) {
                $notification = $pdo->prepare(
                    "INSERT INTO notifications (
                        user_id, event_type, title, message, related_report_id
                     ) VALUES (
                        :user_id, 'match_under_review', :title, :message, :related_report_id
                     )"
                );
                $notification->execute([
                    'user_id' => (int) $match['user_id'],
                    'title' => 'Msimamizi anakagua ulinganifu',
                    'message' => 'Msimamizi ameanza kukagua taarifa inayoweza kufanana na ripoti yako '
                        . $match['reference_code']
                        . '. Utapokea taarifa nyingine baada ya hatua inayofuata.',
                    'related_report_id' => (int) $match['found_report_id'],
                ]);
            }
        } elseif ($match['review_status'] !== 'officer_review') {
            JsonResponse::send([
                'success' => false,
                'message' => 'Match hii haiwezi kupelekwa kwenye ukaguzi katika hatua yake ya sasa.',
            ], 409);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Match imewekwa kwenye ukaguzi wa msimamizi.',
            'data' => ['match_id' => $matchId, 'review_status' => 'officer_review'],
        ]);
    }

}
