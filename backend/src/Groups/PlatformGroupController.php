<?php
declare(strict_types=1);

namespace App\\Groups;

use App\\Http\\JsonResponse;
use PDO;
use Throwable;

final class PlatformGroupController
{
    /** List groups for Admin, or the groups available to the signed-in Student. */
    public static function index(PDO $pdo, array $user): void
    {
        if (($user['role'] ?? '') === 'student') {
            self::syncStudentMemberships($pdo, (int) $user['id'], isset($user['course_id']) ? (int) $user['course_id'] : null);
            $statement = $pdo->prepare(
                'SELECT g.id, g.name, g.description, g.course_id, c.code AS course_code,
                        (SELECT COUNT(*) FROM platform_group_members gm WHERE gm.group_id = g.id) AS member_count,
                        (SELECT COUNT(*) FROM platform_group_reports gr WHERE gr.group_id = g.id) AS report_count
                 FROM platform_groups g
                 LEFT JOIN courses c ON c.id = g.course_id
                 INNER JOIN platform_group_members mine ON mine.group_id = g.id AND mine.user_id = :user_id
                 WHERE g.is_active = 1
                 ORDER BY g.name ASC'
            );
            $statement->execute(['user_id' => (int) $user['id']]);
        } else {
            $statement = $pdo->query(
                'SELECT g.id, g.name, g.description, g.course_id, c.code AS course_code,
                        (SELECT COUNT(*) FROM platform_group_members gm WHERE gm.group_id = g.id) AS member_count,
                        (SELECT COUNT(*) FROM platform_group_reports gr WHERE gr.group_id = g.id) AS report_count
                 FROM platform_groups g
                 LEFT JOIN courses c ON c.id = g.course_id
                 WHERE g.is_active = 1
                 ORDER BY g.name ASC'
            );
        }

        JsonResponse::send(['success' => true, 'data' => ['groups' => $statement->fetchAll(PDO::FETCH_ASSOC)]]);
    }

    /** Admin creates an internal platform group, not a WhatsApp group. */
    public static function create(PDO $pdo, array $input, int $adminId): void
    {
        $name = $input['name'] ?? null;
        $description = $input['description'] ?? '';
        $courseInput = $input['course_id'] ?? null;

        if (!is_string($name) || !is_string($description)
            || ($courseInput !== null && $courseInput !== '' && filter_var($courseInput, FILTER_VALIDATE_INT) === false)) {
            self::error('Jaza jina, maelezo na course kwa usahihi.');
        }

        $name = trim($name);
        $description = trim($description);
        $courseId = ($courseInput === null || $courseInput === '') ? null : (int) $courseInput;

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || mb_strlen($description) > 500) {
            self::error('Jina liwe herufi 2–120 na maelezo yasizidi herufi 500.');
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
                'INSERT INTO platform_groups (name, description, course_id, created_by)
                 VALUES (:name, :description, :course_id, :created_by)'
            );
            $insert->execute([
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'course_id' => $courseId,
                'created_by' => $adminId,
            ]);
            $groupId = (int) $pdo->lastInsertId();

            $members = $pdo->prepare(
                "INSERT IGNORE INTO platform_group_members (group_id, user_id)
                 SELECT :group_id, u.id
                 FROM users u
                 INNER JOIN roles r ON r.id = u.role_id
                 WHERE u.account_status = 'active'
                   AND r.name = 'student'
                   AND (:course_id IS NULL OR u.course_id = :course_filter)"
            );
            $members->execute(['group_id' => $groupId, 'course_id' => $courseId, 'course_filter' => $courseId]);

            // Newly created groups receive links to all existing non-archived reports.
            $feed = $pdo->prepare(
                "INSERT IGNORE INTO platform_group_reports (group_id, report_id)
                 SELECT :group_id, id FROM reports WHERE status <> 'archived'"
            );
            $feed->execute(['group_id' => $groupId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof \\PDOException && $exception->getCode() === '23000') {
                JsonResponse::send(['success' => false, 'message' => 'Group lenye jina hili tayari lipo.'], 409);
            }
            throw $exception;
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Group la mfumo limeundwa na wanafunzi husika wamehusishwa.',
            'data' => ['group_id' => $groupId],
        ], 201);
    }

    /** Delete the internal group and its memberships/feed links; central reports remain intact. */
    public static function delete(PDO $pdo, int $groupId): void
    {
        $statement = $pdo->prepare('DELETE FROM platform_groups WHERE id = :id');
        $statement->execute(['id' => $groupId]);
        if ($statement->rowCount() === 0) {
            JsonResponse::send(['success' => false, 'message' => 'Group halipo au limeondolewa tayari.'], 404);
        }
        JsonResponse::send(['success' => true, 'message' => 'Group limeondolewa. Ripoti kuu zimehifadhiwa.']);
    }

    /** Public-safe feed; Students can only read groups they belong to. */
    public static function reports(PDO $pdo, int $groupId, array $user): void
    {
        if (($user['role'] ?? '') === 'student') {
            $membership = $pdo->prepare(
                'SELECT 1 FROM platform_group_members WHERE group_id = :group_id AND user_id = :user_id LIMIT 1'
            );
            $membership->execute(['group_id' => $groupId, 'user_id' => (int) $user['id']]);
            if (!$membership->fetchColumn()) {
                JsonResponse::send(['success' => false, 'message' => 'Huna ruhusa ya kuona taarifa za group hili.'], 403);
            }
        }

        $group = $pdo->prepare('SELECT id, name FROM platform_groups WHERE id = :id AND is_active = 1 LIMIT 1');
        $group->execute(['id' => $groupId]);
        $groupInfo = $group->fetch(PDO::FETCH_ASSOC);
        if (!$groupInfo) {
            JsonResponse::send(['success' => false, 'message' => 'Group halipatikani.'], 404);
        }

        $statement = $pdo->prepare(
            "SELECT r.id, r.reference_code, r.report_type, r.item_name, r.description,
                    r.colour, r.brand_model, r.distinctive_features, r.incident_date,
                    r.approximate_time, r.location, r.status, r.created_at
             FROM platform_group_reports gr
             INNER JOIN reports r ON r.id = gr.report_id
             WHERE gr.group_id = :group_id AND r.status <> 'archived'
             ORDER BY gr.created_at DESC, r.id DESC
             LIMIT 100"
        );
        $statement->execute(['group_id' => $groupId]);
        JsonResponse::send([
            'success' => true,
            'data' => ['group' => $groupInfo, 'reports' => $statement->fetchAll(PDO::FETCH_ASSOC)],
        ]);
    }

    /** Add newly active students to their course group(s) on their first group request. */
    private static function syncStudentMemberships(PDO $pdo, int $userId, ?int $courseId): void
    {
        $statement = $pdo->prepare(
            "INSERT IGNORE INTO platform_group_members (group_id, user_id)
             SELECT g.id, u.id
             FROM platform_groups g
             INNER JOIN users u ON u.id = :user_id
             INNER JOIN roles r ON r.id = u.role_id
             WHERE g.is_active = 1
               AND u.account_status = 'active'
               AND r.name = 'student'
               AND (g.course_id IS NULL OR g.course_id = :course_id)"
        );
        $statement->execute([
            'user_id' => $userId,
            'course_id' => $courseId,
        ]);
    }

    private static function error(string $message): void
    {
        JsonResponse::send(['success' => false, 'message' => $message], 422);
    }
}
