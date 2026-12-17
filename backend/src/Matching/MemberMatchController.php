<?php
declare(strict_types=1);

namespace App\Matching;

use App\Http\JsonResponse;
use PDO;

final class MemberMatchController
{
    public static function mine(PDO $pdo, int $userId): void
    {
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);

        if ($page === false || $page < 1 || $page > 10000) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Namba ya ukurasa si sahihi.',
            ], 422);
        }

        $pageSize = 20;
        $offset = ($page - 1) * $pageSize;

        $count = $pdo->prepare(
            "SELECT COUNT(*)
             FROM matches m
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             WHERE lost.user_id = :user_id
               AND m.review_status IN ('suggested', 'officer_review')
               AND lost.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')
               AND found.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')"
        );
        $count->execute(['user_id' => $userId]);
        $total = (int) $count->fetchColumn();

        $statement = $pdo->prepare(
            "SELECT m.id, m.score, m.reasons, m.review_status, m.created_at,
                    lost.id AS lost_report_id,
                    lost.reference_code AS lost_reference_code,
                    lost.item_name AS lost_item_name,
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
                    found.custody_location,\n                    (SELECT JSON_ARRAYAGG(JSON_OBJECT('id', a.id)) FROM report_attachments a WHERE a.report_id = found.id) AS found_attachments,\n                    category.name AS category
             FROM matches m
             INNER JOIN reports lost ON lost.id = m.lost_report_id
             INNER JOIN reports found ON found.id = m.found_report_id
             INNER JOIN item_categories category ON category.id = lost.category_id
             WHERE lost.user_id = :user_id
               AND m.review_status IN ('suggested', 'officer_review')
               AND lost.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')
               AND found.status NOT IN ('claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived')
             ORDER BY m.score DESC, m.created_at DESC
             LIMIT :limit OFFSET :offset"
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $matches = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($matches as &$match) {
            $decoded = json_decode((string) $match['reasons'], true);
            $match['reasons'] = is_array($decoded) ? $decoded : [];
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
}
