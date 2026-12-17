<?php
declare(strict_types=1);

namespace App\Notifications;

use App\Http\JsonResponse;
use PDO;

final class NotificationController
{
    public static function index(PDO $pdo, int $userId): void
    {
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);

        if ($page === false || $page < 1 || $page > 10000) {
            self::error('Namba ya ukurasa si sahihi.');
        }

        $pageSize = 20;
        $offset = ($page - 1) * $pageSize;

        $count = $pdo->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id'
        );
        $count->execute(['user_id' => $userId]);
        $total = (int) $count->fetchColumn();

        $unread = $pdo->prepare(
            'SELECT COUNT(*) FROM notifications
             WHERE user_id = :user_id AND read_at IS NULL'
        );
        $unread->execute(['user_id' => $userId]);
        $unreadCount = (int) $unread->fetchColumn();

        $statement = $pdo->prepare(
            'SELECT id, event_type, title, message, related_report_id,
                    related_claim_id, read_at, created_at
             FROM notifications
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        JsonResponse::send([
            'success' => true,
            'data' => [
                'notifications' => $statement->fetchAll(),
                'unread_count' => $unreadCount,
                'pagination' => [
                    'page' => $page,
                    'page_size' => $pageSize,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $pageSize),
                ],
            ],
        ]);
    }

    public static function markRead(PDO $pdo, int $userId, int $notificationId): void
    {
        $statement = $pdo->prepare(
            'UPDATE notifications
             SET read_at = COALESCE(read_at, NOW())
             WHERE id = :notification_id AND user_id = :user_id'
        );
        $statement->execute([
            'notification_id' => $notificationId,
            'user_id' => $userId,
        ]);

        if ($statement->rowCount() === 0) {
            $exists = $pdo->prepare(
                'SELECT id FROM notifications
                 WHERE id = :notification_id AND user_id = :user_id'
            );
            $exists->execute([
                'notification_id' => $notificationId,
                'user_id' => $userId,
            ]);

            if ($exists->fetchColumn() === false) {
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Notification haijapatikana.',
                ], 404);
            }
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Notification imewekewa alama ya kusomwa.',
            'data' => ['notification_id' => $notificationId, 'read' => true],
        ]);
    }

    public static function markAllRead(PDO $pdo, int $userId): void
    {
        $statement = $pdo->prepare(
            'UPDATE notifications SET read_at = NOW()
             WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['user_id' => $userId]);

        JsonResponse::send([
            'success' => true,
            'message' => 'Notifications zote zimewekewa alama ya kusomwa.',
            'data' => ['updated_count' => $statement->rowCount()],
        ]);
    }

    private static function error(string $message): void
    {
        JsonResponse::send([
            'success' => false,
            'message' => $message,
        ], 422);
    }
}
