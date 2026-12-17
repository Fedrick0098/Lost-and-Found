<?php
declare(strict_types=1);

namespace App\Communications;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class CommunicationController
{

    /**
     * Return recent public report details prepared for an Admin to share manually.
     * Private ownership clues and custody details are intentionally excluded.
     */
    public static function whatsappReports(PDO $pdo): void
    {
        $statement = $pdo->query(
            "SELECT r.id, r.reference_code, r.report_type, r.item_name, r.description,
                    r.location, r.incident_date, r.created_at,
                    (SELECT COUNT(*) FROM whatsapp_share_logs w WHERE w.report_id = r.id) AS share_count,
                    (SELECT GROUP_CONCAT(DISTINCT w.destination_group ORDER BY w.shared_at DESC SEPARATOR ', ')
                     FROM whatsapp_share_logs w WHERE w.report_id = r.id) AS shared_groups
             FROM reports r
             WHERE r.status <> 'archived'
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT 50"
        );

        $reports = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $report) {
            $message = WhatsAppShareMessage::build($report);
            $reports[] = [
                'id' => (int) $report['id'],
                'reference_code' => $report['reference_code'],
                'share_count' => (int) $report['share_count'],
                'shared_groups' => $report['shared_groups'] ?? '',
                'report_type' => $report['report_type'],
                'item_name' => $report['item_name'],
                'location' => $report['location'],
                'incident_date' => $report['incident_date'],
                'created_at' => $report['created_at'],
                'whatsapp_message' => $message,
                'whatsapp_share_url' => WhatsAppShareMessage::shareUrl($message),
            ];
        }

        JsonResponse::send([
            'success' => true,
            'data' => ['reports' => $reports],
        ]);
    }



    /** List WhatsApp groups registered by Admins. */
    public static function whatsappGroups(PDO $pdo): void
    {
        $statement = $pdo->query(
            'SELECT g.id, g.name, g.description, g.created_at,
                    u.full_name AS created_by
             FROM whatsapp_groups g
             INNER JOIN users u ON u.id = g.created_by
             ORDER BY g.name ASC'
        );

        JsonResponse::send([
            'success' => true,
            'data' => ['groups' => $statement->fetchAll(PDO::FETCH_ASSOC)],
        ]);
    }

    /** Register an existing WhatsApp group in the system directory. */
    public static function createWhatsAppGroup(PDO $pdo, array $input, int $adminId): void
    {
        $name = $input['name'] ?? null;
        $description = $input['description'] ?? '';

        if (!is_string($name) || !is_string($description)) {
            JsonResponse::send(['success' => false, 'message' => 'Jaza jina na maelezo ya group kwa usahihi.'], 422);
        }

        $name = trim($name);
        $description = trim($description);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120 || mb_strlen($description) > 500) {
            JsonResponse::send(['success' => false, 'message' => 'Jina liwe herufi 3–120 na maelezo yasizidi herufi 500.'], 422);
        }

        try {
            $statement = $pdo->prepare(
                'INSERT INTO whatsapp_groups (name, description, created_by)
                 VALUES (:name, :description, :created_by)'
            );
            $statement->execute([
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'created_by' => $adminId,
            ]);
        } catch (\\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                JsonResponse::send(['success' => false, 'message' => 'Group lenye jina hili limeshasajiliwa.'], 409);
            }
            throw $exception;
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Group limesajiliwa kwenye mfumo.',
            'data' => ['group_id' => (int) $pdo->lastInsertId()],
        ], 201);
    }

    /** Remove a group from the system directory; past share records remain intact. */
    public static function deleteWhatsAppGroup(PDO $pdo, int $groupId): void
    {
        $statement = $pdo->prepare('DELETE FROM whatsapp_groups WHERE id = :id');
        $statement->execute(['id' => $groupId]);

        if ($statement->rowCount() === 0) {
            JsonResponse::send(['success' => false, 'message' => 'Group halipo au tayari limeondolewa.'], 404);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Group limeondolewa kwenye orodha ya mfumo.',
        ]);
    }

    /**
     * Record an Admin-confirmed manual WhatsApp share to a named group.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $admin
     */
    public static function recordWhatsAppShare(PDO $pdo, array $input, array $admin): void
    {
        $reportId = filter_var($input['report_id'] ?? null, FILTER_VALIDATE_INT);
        $groupId = filter_var($input['group_id'] ?? null, FILTER_VALIDATE_INT);

        if ($reportId === false || $reportId === null || $reportId < 1
            || $groupId === false || $groupId === null || $groupId < 1) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Chagua ripoti na WhatsApp group.',
            ], 422);
        }

        $group = $pdo->prepare('SELECT name FROM whatsapp_groups WHERE id = :id LIMIT 1');
        $group->execute(['id' => $groupId]);
        $groupName = $group->fetchColumn();
        if (!is_string($groupName)) {
            JsonResponse::send(['success' => false, 'message' => 'WhatsApp group ulilochagua halipo tena.'], 404);
        }

        $report = $pdo->prepare('SELECT id FROM reports WHERE id = :id AND status <> \'archived\' LIMIT 1');
        $report->execute(['id' => $reportId]);
        if ($report->fetchColumn() === false) {
            JsonResponse::send(['success' => false, 'message' => 'Ripoti haipatikani.'], 404);
        }

        $insert = $pdo->prepare(
            'INSERT INTO whatsapp_share_logs (report_id, admin_user_id, destination_group)
             VALUES (:report_id, :admin_id, :destination_group)'
        );
        $insert->execute([
            'report_id' => $reportId,
            'admin_id' => $admin['id'],
            'destination_group' => $groupName,
        ]);

        JsonResponse::send([
            'success' => true,
            'message' => 'Rekodi ya usambazaji imehifadhiwa.',
            'data' => ['share_id' => (int) $pdo->lastInsertId()],
        ], 201);
    }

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

    public static function createCourse(PDO $pdo, array $input): void
    {
        $code = $input['code'] ?? null;
        $name = $input['name'] ?? null;
        $faculty = $input['faculty'] ?? null;

        if (!is_string($code) || !is_string($name)
            || ($faculty !== null && !is_string($faculty))) {
            self::error('Taarifa za course haziko kwenye muundo sahihi.');
        }

        $code = strtoupper(trim($code));
        $name = trim($name);
        $faculty = is_string($faculty) ? trim($faculty) : '';

        if (!preg_match('/^[A-Z0-9._-]{2,30}$/', $code)
            || mb_strlen($name) < 2 || mb_strlen($name) > 150
            || mb_strlen($faculty) > 150) {
            self::error('Course code au jina la course si sahihi.');
        }

        try {
            $statement = $pdo->prepare(
                'INSERT INTO courses (code, name, faculty)
                 VALUES (:code, :name, :faculty)'
            );
            $statement->execute([
                'code' => $code,
                'name' => $name,
                'faculty' => $faculty !== '' ? $faculty : null,
            ]);
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                self::error('Course code hii tayari ipo.');
            }
            error_log('Course creation failed: ' . $exception->getMessage());
            JsonResponse::send(['success' => false, 'message' => 'Course haikuongezwa.'], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Course imeongezwa.',
            'data' => ['course_id' => (int) $pdo->lastInsertId()],
        ], 201);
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
