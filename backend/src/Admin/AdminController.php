<?php
declare(strict_types=1);

namespace App\Admin;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class AdminController
{
    public static function activity(PDO $pdo): void
    {
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1 || $page > 10000) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Namba ya ukurasa si sahihi.',
            ], 422);
        }

        $pageSize = 50;
        $offset = ($page - 1) * $pageSize;
        $statement = $pdo->prepare(
            'SELECT l.id, l.action, l.details, l.created_at,
                    actor.full_name AS actor_name,
                    target.full_name AS target_name
             FROM admin_activity_logs l
             INNER JOIN users actor ON actor.id = l.actor_user_id
             INNER JOIN users target ON target.id = l.target_user_id
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $count = (int) $pdo->query('SELECT COUNT(*) FROM admin_activity_logs')->fetchColumn();

        JsonResponse::send([
            'success' => true,
            'data' => [
                'activities' => $statement->fetchAll(),
                'pagination' => [
                    'page' => $page,
                    'page_size' => $pageSize,
                    'total' => $count,
                    'total_pages' => (int) ceil($count / $pageSize),
                ],
            ],
        ]);
    }

    public static function officers(PDO $pdo): void
    {
        $statement = $pdo->query(
            "SELECT u.id, u.full_name, u.email, u.phone, u.account_status, u.created_at
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE r.name = 'officer'
             ORDER BY u.account_status ASC, u.full_name ASC"
        );

        JsonResponse::send([
            'success' => true,
            'data' => ['officers' => $statement->fetchAll()],
        ]);
    }
    public static function pendingUsers(PDO $pdo): void
    {
        $statement = $pdo->query(
            "SELECT u.id, u.full_name, u.email, u.phone, u.account_status, u.created_at, r.name AS role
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
     * Assign or revoke the Officer role. Administrator privileges cannot be
     * granted through this endpoint; the first administrator stays CLI-managed.
     *
     * @param array<string, mixed> $input
     */
    public static function updateUserRole(
        PDO $pdo,
        int $targetUserId,
        int $adminId,
        array $input
    ): void {
        $roleName = $input['role'] ?? null;

        if (!is_string($roleName) || !in_array($roleName, ['student', 'officer'], true)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Role inayoruhusiwa ni student au officer.',
            ], 422);
        }

        if ($targetUserId < 1 || $targetUserId === $adminId) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Huwezi kubadilisha role ya akaunti hii.',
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

            if ($target['role'] === 'admin') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Role ya Administrator haiwezi kubadilishwa kupitia API hii.',
                ], 403);
            }

            if ($target['account_status'] !== 'active') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Akaunti lazima iwe active kabla ya kupewa role.',
                ], 409);
            }

            $roleStatement = $pdo->prepare(
                'SELECT id FROM roles WHERE name = :role LIMIT 1'
            );
            $roleStatement->execute(['role' => $roleName]);
            $roleId = $roleStatement->fetchColumn();

            if ($roleId === false) {
                throw new \RuntimeException('Configured role was not found.');
            }

            $updateStatement = $pdo->prepare(
                'UPDATE users SET role_id = :role_id WHERE id = :user_id'
            );
            $updateStatement->execute([
                'role_id' => $roleId,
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
                'action' => 'user_role_changed',
                'details' => json_encode([
                    'previous_role' => $target['role'],
                    'new_role' => $roleName,
                ], JSON_THROW_ON_ERROR),
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Admin role update failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Role haikubadilishwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Role ya mtumiaji imesasishwa.',
            'data' => [
                'user_id' => $targetUserId,
                'role' => $roleName,
            ],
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
        $requestedRole = $input['role'] ?? null;

        if (!is_string($status) || !in_array($status, ['active', 'suspended'], true)
            || ($requestedRole !== null
                && (!is_string($requestedRole)
                    || !in_array($requestedRole, ['student', 'officer'], true)
                    || $status !== 'active'))) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Hali au role ya akaunti si sahihi.',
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

            if ($requestedRole !== null && $target['account_status'] !== 'pending') {
                $pdo->rollBack();
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Role inaweza kuchaguliwa wakati wa kuidhinisha akaunti inayosubiri pekee.',
                ], 409);
            }

            $roleId = null;
            if ($requestedRole !== null) {
                $roleStatement = $pdo->prepare(
                    'SELECT id FROM roles WHERE name = :role LIMIT 1'
                );
                $roleStatement->execute(['role' => $requestedRole]);
                $roleId = $roleStatement->fetchColumn();

                if ($roleId === false) {
                    throw new \RuntimeException('Configured role was not found.');
                }
            }

            $updateStatement = $pdo->prepare(
                'UPDATE users
                 SET account_status = :status,
                     role_id = COALESCE(:role_id, role_id)
                 WHERE id = :user_id'
            );
            $updateStatement->execute([
                'status' => $status,
                'role_id' => $roleId,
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
                    'assigned_role' => $requestedRole,
                ], JSON_THROW_ON_ERROR),
            ]);

            if ($requestedRole !== null && $target['role'] !== $requestedRole) {
                $roleLog = $pdo->prepare(
                    'INSERT INTO admin_activity_logs
                        (actor_user_id, target_user_id, action, details)
                     VALUES (:actor_id, :target_id, \'user_role_changed\', :details)'
                );
                $roleLog->execute([
                    'actor_id' => $adminId,
                    'target_id' => $targetUserId,
                    'details' => json_encode([
                        'previous_role' => $target['role'],
                        'new_role' => $requestedRole,
                    ], JSON_THROW_ON_ERROR),
                ]);
            }

            if ($target['account_status'] === 'pending' && $status === 'active') {
                $notify = $pdo->prepare(
                    'INSERT INTO notifications (user_id, event_type, title, message)
                     VALUES (:user_id, \'account_approved\', :title, :message)'
                );
                $notify->execute([
                    'user_id' => $targetUserId,
                    'title' => 'Akaunti imeidhinishwa',
                    'message' => $requestedRole === 'officer'
                        ? 'Akaunti yako imeidhinishwa na umepewa nafasi ya Officer.'
                        : 'Akaunti yako imeidhinishwa. Sasa unaweza kuingia kwenye mfumo.',
                ]);
            }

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
                'role' => $requestedRole,
            ],
        ]);
    }
}
