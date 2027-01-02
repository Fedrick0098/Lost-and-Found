<?php
declare(strict_types=1);

namespace App\Security;

use App\Http\JsonResponse;
use PDO;

final class AuthGuard
{
    /**
     * Returns the authenticated user when their role is allowed.
     *
     * @param list<string> $allowedRoles
     * @return array<string, mixed>
     */
    public static function requireRole(PDO $pdo, array $allowedRoles): array
    {
        $userId = $_SESSION['user_id'] ?? null;

        if (!is_int($userId) || $userId < 1) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Unahitaji kuingia kwenye akaunti kwanza.',
            ], 401);
        }

        $statement = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.course_id, u.account_status, r.name AS role
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :user_id
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $user = $statement->fetch();

        if (!$user || $user['account_status'] !== 'active') {
            SessionManager::clearAuthentication();

            JsonResponse::send([
                'success' => false,
                'message' => 'Akaunti haipatikani au haijaidhinishwa.',
            ], 401);
        }

        // Legacy Officer accounts are treated as Admin; the migration also consolidates their database role.
        if ($user['role'] === 'officer') {
            $user['role'] = 'admin';
        }

        if (!in_array($user['role'], $allowedRoles, true)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Huna ruhusa ya kufanya kitendo hiki.',
            ], 403);
        }

        return $user;
    }
}
