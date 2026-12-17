<?php
declare(strict_types=1);

namespace App\\Communications;

use App\\Http\\JsonResponse;
use PDO;
use Throwable;

final class CommunicationController
{
    public static function courses(PDO $pdo): void
    {
        $statement = $pdo->query(
            'SELECT id, code, name, faculty FROM courses ORDER BY code ASC'
        );

        JsonResponse::send([
            'success' => true,
            'data' => ['courses' => $statement->fetchAll()],
        ]);
    }

    public static function announcements(PDO $pdo, array $user): void
    {
        if ($user['role'] === 'admin') {
            $statement = $pdo->query(
                'SELECT a.id, a.title, a.message, a.created_at,
                        c.code AS course_code, c.name AS course_name,
                        u.full_name AS author_name
                 FROM announcements a
                 INNER JOIN users u ON u.id = a.author_user_id
                 LEFT JOIN courses c ON c.id = a.course_id
                 ORDER BY a.created_at DESC, a.id DESC
                 LIMIT 100'
            );
        } else {
            $statement = $pdo->prepare(
                'SELECT a.id, a.title, a.message, a.created_at,
                        c.code AS course_code, c.name AS course_name,
                        u.full_name AS author_name
                 FROM announcements a
                 INNER JOIN users u ON u.id = a.author_user_id
                 LEFT JOIN courses c ON c.id = a.course_id
                 WHERE a.course_id IS NULL OR a.course_id = :course_id
                 ORDER BY a.created_at DESC, a.id DESC
                 LIMIT 100'
            );
            $statement->execute(['course_id' => $user['course_id'] ?? null]);
        }

        JsonResponse::send([
            'success' => true,
            'data' => ['announcements' => $statement->fetchAll()],
        ]);
    }

    public static function createAnnouncement(PDO $pdo, int $adminId, array $input): void
    {
        $title = $input['title'] ?? null;
        $message = $input['message'] ?? null;
        $courseIdInput = $input['course_id'] ?? null;

        if (!is_string($title) || !is_string($message)
            || ($courseIdInput !== null && $courseIdInput !== ''
                && filter_var($courseIdInput, FILTER_VALIDATE_INT) === false)) {
            self::error('Taarifa za tangazo haziko kwenye muundo sahihi.');
        }

        $title = trim($title);
        $message = trim($message);
        $courseId = ($courseIdInput === null || $courseIdInput === '')
            ? null : (int) $courseIdInput;

        if (mb_strlen($title) < 3 || mb_strlen($title) > 150
            || mb_strlen($message) < 5 || mb_strlen($message) > 5000) {
            self::error('Kichwa kiwe herufi 3–150 na ujumbe herufi 5–5000.');
        }

        if ($courseId !== null) {
            $course = $pdo->prepare('SELECT id FROM courses WHERE id = :id LIMIT 1');
            $course->execute(['id' => $courseId]);
            if ($course->fetchColumn() === false) {
                self::error('Course uliyochagua haipo.');
            }
        }

        try {
            $pdo->beginTransaction();

            $insert = $pdo->prepare(
                'INSERT INTO announcements (author_user_id, course_id, title, message)
                 VALUES (:author_id, :course_id, :title, :message)'
            );
            $insert->execute([
                'author_id' => $adminId,
                'course_id' => $courseId,
                'title' => $title,
                'message' => $message,
            ]);
            $announcementId = (int) $pdo->lastInsertId();

            $recipients = $pdo->prepare(
                "SELECT u.id FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE u.account_status = 'active'
                   AND r.name = 'student'
                   AND (:course_id IS NULL OR u.course_id = :course_filter)"
            );
            $recipients->execute([
                'course_id' => $courseId,
                'course_filter' => $courseId,
            ]);
            $notification = $pdo->prepare(
                'INSERT INTO notifications (user_id, event_type, title, message)
                 VALUES (:user_id, :event_type, :title, :message)'
            );

            $sentCount = 0;
            foreach ($recipients->fetchAll(PDO::FETCH_COLUMN) as $userId) {
                $notification->execute([
                    'user_id' => (int) $userId,
                    'event_type' => 'course_announcement',
                    'title' => $title,
                    'message' => $message,
                ]);
                $sentCount++;
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Announcement publish failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Tangazo halikuchapishwa. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Tangazo limechapishwa.',
            'data' => [
                'announcement_id' => $announcementId,
                'notifications_sent' => $sentCount,
            ],
        ], 201);
    }

    private static function error(string $message): void
    {
        JsonResponse::send(['success' => false, 'message' => $message], 422);
    }
}
