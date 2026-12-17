<?php
declare(strict_types=1);

namespace App\Reports;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class ReportAttachmentController
{
    private const MAX_SIZE = 5242880;\n    private const MAX_ATTACHMENTS_PER_REPORT = 3;

    public static function upload(PDO $pdo, int $reportId, array $user): void
    {
        $check = $pdo->prepare('SELECT user_id FROM reports WHERE id = :id LIMIT 1');
        $check->execute(['id' => $reportId]);
        $ownerId = $check->fetchColumn();
        if ($ownerId === false || (int) $ownerId !== (int) $user['id']) {
            JsonResponse::send(['success' => false, 'message' => 'Ripoti haipo au huna ruhusa ya kuibadilisha.'], 404);
        }

        $count = $pdo->prepare('SELECT COUNT(*) FROM report_attachments WHERE report_id = :report_id');
        $count->execute(['report_id' => $reportId]);
        if ((int) $count->fetchColumn() >= self::MAX_ATTACHMENTS_PER_REPORT) {
            JsonResponse::send(['success' => false, 'message' => 'Ripoti inaweza kuwa na picha zisizozidi 3.'], 422);
        }

        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            JsonResponse::send(['success' => false, 'message' => 'Chagua picha halali isiyozidi MB 5.'], 422);
        }
        $tmp = $file['tmp_name'] ?? '';
        $size = (int) ($file['size'] ?? 0);
        if (!is_string($tmp) || !is_uploaded_file($tmp) || $size < 1 || $size > self::MAX_SIZE) {
            JsonResponse::send(['success' => false, 'message' => 'Picha lazima iwe halali na isizidi MB 5.'], 422);
        }

        $image = @getimagesize($tmp);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($image === false || !is_string($mime) || !isset($types[$mime]) || ($image['mime'] ?? null) !== $mime) {
            JsonResponse::send(['success' => false, 'message' => 'Tumia picha ya JPG, PNG au WEBP pekee.'], 422);
        }

        $directory = dirname(__DIR__, 2) . '/storage/report-attachments';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            JsonResponse::send(['success' => false, 'message' => 'Sehemu ya kuhifadhi picha haipatikani.'], 503);
        }
        $filename = bin2hex(random_bytes(24)) . '.' . $types[$mime];
        $absolute = $directory . '/' . $filename;
        if (!move_uploaded_file($tmp, $absolute)) {
            JsonResponse::send(['success' => false, 'message' => 'Imeshindikana kuhifadhi picha.'], 500);
        }
        @chmod($absolute, 0600);

        try {
            $name = basename((string) ($file['name'] ?? 'picha'));
            $name = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'picha', 0, 255);
            $insert = $pdo->prepare(
                'INSERT INTO report_attachments (report_id, storage_path, original_name, mime_type, file_size)
                 VALUES (:report_id, :storage_path, :original_name, :mime_type, :file_size)'
            );
            $insert->execute([
                'report_id' => $reportId,
                'storage_path' => 'report-attachments/' . $filename,
                'original_name' => $name,
                'mime_type' => $mime,
                'file_size' => $size,
            ]);
        } catch (Throwable $exception) {
            @unlink($absolute);
            error_log('Attachment metadata insert failed: ' . $exception->getMessage());
            JsonResponse::send(['success' => false, 'message' => 'Taarifa za picha hazijahifadhiwa.'], 500);
        }

        JsonResponse::send(['success' => true, 'message' => 'Picha imeambatanishwa.', 'data' => ['id' => (int) $pdo->lastInsertId()]], 201);
    }

    public static function show(PDO $pdo, int $reportId, int $attachmentId, array $user): void
    {
        $query = $pdo->prepare(
            'SELECT a.storage_path, a.mime_type, r.user_id,
                    EXISTS (
                        SELECT 1 FROM matches m
                        INNER JOIN reports lost ON lost.id = m.lost_report_id
                        WHERE m.found_report_id = r.id
                          AND lost.user_id = :viewer_id
                          AND m.review_status IN ("suggested", "officer_review", "claim_opened", "confirmed")
                    ) AS matched_member_access
             FROM report_attachments a INNER JOIN reports r ON r.id = a.report_id
             WHERE a.id = :attachment_id AND a.report_id = :report_id LIMIT 1'
        );
        $query->execute([
            'attachment_id' => $attachmentId,
            'report_id' => $reportId,
            'viewer_id' => (int) $user['id'],
        ]);
        $row = $query->fetch();
        if (!$row || ((int) $row['user_id'] !== (int) $user['id']\n            && $user['role'] !== 'officer' && !(bool) $row['matched_member_access'])) {
            JsonResponse::send(['success' => false, 'message' => 'Picha haipo au huna ruhusa ya kuiona.'], 404);
        }

        $root = realpath(dirname(__DIR__, 2) . '/storage/report-attachments');
        $path = $root !== false ? realpath($root . '/' . basename((string) $row['storage_path'])) : false;
        if ($root === false || $path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            JsonResponse::send(['success' => false, 'message' => 'Faili la picha halipatikani.'], 404);
        }
        header('Content-Type: ' . $row['mime_type']);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="report-image"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}
