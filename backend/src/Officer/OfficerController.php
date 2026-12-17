<?php
declare(strict_types=1);

namespace App\Officer;

use App\Http\JsonResponse;
use App\Security\SecretEncryption;
use PDO;
use Throwable;

final class OfficerController
{
    private const REVIEWABLE_STATUSES = [
        'under_review',
        'possible_match',
        'verification_required',
        'rejected',
        'archived',
    ];

    public static function reports(PDO $pdo): void
    {
        $type = $_GET['type'] ?? null;
        $status = $_GET['status'] ?? null;
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $pageSize = 20;

        if ($page === false || $page < 1 || $page > 10000) {
            self::validationError('Namba ya ukurasa si sahihi.');
        }

        if ($type !== null && !in_array($type, ['lost', 'found'], true)) {
            self::validationError('Aina ya report hairuhusiwi.');
        }

        $allowedStatuses = [
            'submitted', 'under_review', 'possible_match', 'claim_pending',
            'verification_required', 'approved_for_handover', 'returned',
            'rejected', 'archived',
        ];

        if ($status !== null && !in_array($status, $allowedStatuses, true)) {
            self::validationError('Hali ya report hairuhusiwi.');
        }

        $conditions = [];
        $parameters = [];

        if ($type !== null) {
            $conditions[] = 'r.report_type = :report_type';
            $parameters['report_type'] = $type;
        }

        if ($status !== null) {
            $conditions[] = 'r.status = :status';
            $parameters['status'] = $status;
        }

        $whereClause = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $offset = ($page - 1) * $pageSize;

        $countStatement = $pdo->prepare(
            "SELECT COUNT(*) FROM reports r {$whereClause}"
        );
        $countStatement->execute($parameters);
        $total = (int) $countStatement->fetchColumn();

        $statement = $pdo->prepare(
            "SELECT r.id, r.reference_code, r.report_type, r.item_name,
                    r.description, r.colour, r.brand_model, r.distinctive_features,
                    r.incident_date, r.approximate_time, r.location,
                    r.custody_location, r.status, r.created_at,
                    c.name AS category, u.full_name AS reporter_name,
                    (SELECT JSON_ARRAYAGG(JSON_OBJECT(\'id\', a.id)) FROM report_attachments a WHERE a.report_id = r.id) AS attachments
             FROM reports r
             INNER JOIN item_categories c ON c.id = r.category_id
             INNER JOIN users u ON u.id = r.user_id
             {$whereClause}
             ORDER BY r.created_at DESC
             LIMIT :limit OFFSET :offset"
        );

        foreach ($parameters as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }

        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        JsonResponse::send([
            'success' => true,
            'data' => [
                'reports' => $statement->fetchAll(),
                'pagination' => [
                    'page' => $page,
                    'page_size' => $pageSize,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $pageSize),
                ],
            ],
        ]);
    }

    public static function show(PDO $pdo, int $reportId): void
    {
        $statement = $pdo->prepare(
            "SELECT r.id, r.reference_code, r.report_type, r.item_name,
                    r.description, r.colour, r.brand_model, r.distinctive_features,
                    r.incident_date, r.approximate_time, r.location,
                    r.custody_location, r.status, r.created_at, r.updated_at,
                    c.name AS category, u.full_name AS reporter_name,
                    u.email AS reporter_email, u.phone AS reporter_phone,
                    (SELECT JSON_ARRAYAGG(JSON_OBJECT('id', a.id)) FROM report_attachments a WHERE a.report_id = r.id) AS attachments
             FROM reports r
             INNER JOIN item_categories c ON c.id = r.category_id
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.id = :report_id
             LIMIT 1"
        );
        $statement->execute(['report_id' => $reportId]);
        $report = $statement->fetch();

        if (!$report) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Report haijapatikana.',
            ], 404);
        }

        $clueStatement = $pdo->prepare(
            'SELECT clue_ciphertext
             FROM private_ownership_clues
             WHERE lost_report_id = :report_id
             LIMIT 1'
        );
        $clueStatement->execute(['report_id' => $reportId]);
        $encryptedClue = $clueStatement->fetchColumn();

        $report['ownership_clue'] = null;

        if (is_string($encryptedClue)) {
            try {
                $report['ownership_clue'] = SecretEncryption::decrypt($encryptedClue);
            } catch (Throwable $exception) {
                error_log('Officer ownership clue decryption failed for report ' . $reportId);
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Taarifa ya siri haiwezi kufunguliwa kwa sasa.',
                ], 503);
            }
        }

        JsonResponse::send([
            'success' => true,
            'data' => ['report' => $report],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function updateStatus(
        PDO $pdo,
        int $reportId,
        int $officerId,
        array $input
    ): void {
        $newStatus = $input['status'] ?? null;
        $note = $input['note'] ?? null;

        if (!is_string($newStatus)
            || !in_array($newStatus, self::REVIEWABLE_STATUSES, true)) {
            self::validationError('Hali mpya ya report hairuhusiwi.');
        }

        if ($note !== null && (!is_string($note) || mb_strlen($note) > 1000)) {
            self::validationError('Maelezo ya mabadiliko si sahihi au ni marefu sana.');
        }

        try {
            $pdo->beginTransaction();

            $reportStatement = $pdo->prepare(
                'SELECT id, status, user_id, item_name
                 FROM reports
                 WHERE id = :report_id
                 FOR UPDATE'
            );
            $reportStatement->execute(['report_id' => $reportId]);
            $report = $reportStatement->fetch();

            if (!$report) {
                $pdo->rollBack();

                JsonResponse::send([
                    'success' => false,
                    'message' => 'Report haijapatikana.',
                ], 404);
            }

            $transitions = [
                'submitted' => ['under_review', 'rejected'],
                'under_review' => ['possible_match', 'verification_required', 'rejected'],
                'possible_match' => ['under_review', 'verification_required', 'rejected'],
                'claim_pending' => [],
                'verification_required' => ['under_review', 'rejected'],
                'rejected' => ['under_review', 'archived'],
                'archived' => [],
                'approved_for_handover' => [],
                'returned' => [],
            ];

            $currentStatus = $report['status'];
            $allowedNextStatuses = $transitions[$currentStatus] ?? [];

            if (!in_array($newStatus, $allowedNextStatuses, true)) {
                $pdo->rollBack();

                JsonResponse::send([
                    'success' => false,
                    'message' => 'Mabadiliko haya ya hali hayaruhusiwi kutoka hatua ya sasa.',
                    'data' => ['current_status' => $currentStatus],
                ], 409);
            }

            $updateStatement = $pdo->prepare(
                'UPDATE reports SET status = :status WHERE id = :report_id'
            );
            $updateStatement->execute([
                'status' => $newStatus,
                'report_id' => $reportId,
            ]);

            $logStatement = $pdo->prepare(
                'INSERT INTO case_activity_logs
                    (report_id, actor_user_id, action, details)
                 VALUES (:report_id, :actor_id, :action, :details)'
            );
            $logStatement->execute([
                'report_id' => $reportId,
                'actor_id' => $officerId,
                'action' => 'report_status_changed',
                'details' => json_encode([
                    'previous_status' => $currentStatus,
                    'new_status' => $newStatus,
                    'note' => $note,
                ], JSON_THROW_ON_ERROR),
            ]);

            $statusLabels = [
                'under_review' => 'Inakaguliwa',
                'possible_match' => 'Possible match imepatikana',
                'verification_required' => 'Uhakiki unahitajika',
                'rejected' => 'Imekataliwa',
                'archived' => 'Imehifadhiwa kwenye kumbukumbu',
            ];
            $notification = $pdo->prepare(
                "INSERT INTO notifications
                    (user_id, event_type, title, message, related_report_id)
                 VALUES (:user_id, 'report_status_updated', :title, :message, :report_id)"
            );
            $notification->execute([
                'user_id' => $report['user_id'],
                'title' => 'Taarifa ya kesi yako imesasishwa',
                'message' => 'Hali ya report yako (' . $report['item_name'] . ') sasa ni: '
                    . ($statusLabels[$newStatus] ?? $newStatus)
                    . ($note !== null && trim($note) !== '' ? ' Maelezo ya Officer: ' . trim($note) : ''),
                'report_id' => $reportId,
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Officer report status update failed: ' . $exception->getMessage());

            JsonResponse::send([
                'success' => false,
                'message' => 'Mabadiliko hayakuhifadhiwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Hali ya report imebadilishwa.',
            'data' => [
                'report_id' => $reportId,
                'status' => $newStatus,
            ],
        ]);
    }

    private static function validationError(string $message): void
    {
        JsonResponse::send([
            'success' => false,
            'message' => $message,
        ], 422);
    }
}
