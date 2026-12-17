<?php
declare(strict_types=1);

namespace App\Admin;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class AdminController
{
    public static function pendingUsers(PDO $pdo): void
    {
        $statement = $pdo->query(
            "SELECT u.id, u.full_name, u.email, u.phone, u.created_at, r.name AS role
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.account_status = 'pending'
             ORDER BY u.created_at ASC"
        );

        JsonResponse::send([
            'success' => true,
            'data' => ['users' => $statement->fetchAll()],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function updateAccountStatus(
        PDO $pdo,
        int $targetUserId,
        int $adminId,
        array $input
    ): void {
        $status = $input['account_status'] ?? null;

        if (!is_string($status) || !in_array($status, ['active', 'suspended'], true)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Hali ya akaunti hairuhusiwi. Tumia active au suspended.',
            ], 422);
        }

        if ($targetUserId < 1 || $targetUserId === $adminId) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Kitendo hiki hakiwezi kufanyika kwa akaunti uliyoingia nayo.',
            ], 422);
        }

        try {
            $pdo->beginTransaction();

            $targetStatement = $pdo->prepare(
                'SELECT u.id, u.account_status, r.name AS role
                 FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE u.id = :user_id
                 FOR UPDATE'
            );
            $targetStatement->execute(['user_id' => $targetUserId]);
            $target = $targetStatement->fetch();

            if (!$target) {
                $pdo->rollBack();

                JsonResponse::send([
                    'success' => false,
                    'message' => 'Akaunti haijapatikana.',
                ], 404);
            }

            if ($target['role'] === 'admin' && $status === 'suspended') {
                $activeAdminsStatement = $pdo->query(
                    "SELECT u.id
                     FROM users u
                     INNER JOIN roles r ON r.id = u.role_id
                     WHERE r.name = 'admin' AND u.account_status = 'active'
                     FOR UPDATE"
                );

                if (count($activeAdminsStatement->fetchAll()) <= 1) {
                    $pdo->rollBack();

                    JsonResponse::send([
                        'success' => false,
                        'message' => 'Admin wa mwisho aliye hai hawezi kusimamishwa.',
                    ], 409);
                }
            }

            $updateStatement = $pdo->prepare(
                'UPDATE users SET account_status = :status WHERE id = :user_id'
            );
            $updateStatement->execute([
                'status' => $status,
                'user_id' => $targetUserId,
            ]);

            $logStatement = $pdo->prepare(
                'INSERT INTO admin_activity_logs
                    (actor_user_id, target_user_id, action, details)
                 VALUES (:actor_id, :target_id, :action, :details)'
            );
            $logStatement->execute([
                'actor_id' => $adminId,
                'target_id' => $targetUserId,
                'action' => $status === 'active' ? 'account_activated' : 'account_suspended',
                'details' => json_encode([
                    'previous_status' => $target['account_status'],
                    'new_status' => $status,
                ], JSON_THROW_ON_ERROR),
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Admin account update failed: ' . $exception->getMessage());

            JsonResponse::send([
                'success' => false,
                'message' => 'Mabadiliko hayakukamilika. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => $status === 'active'
                ? 'Akaunti imeidhinishwa.'
                : 'Akaunti imesimamishwa.',
            'data' => [
                'user_id' => $targetUserId,
                'account_status' => $status,
            ],
        ]);
    }
}
