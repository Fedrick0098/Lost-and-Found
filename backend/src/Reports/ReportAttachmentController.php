<?php
declare(strict_types=1);

namespace App\Reports;

use App\Http\JsonResponse;
use PDO;
use Throwable;

final class ReportAttachmentController
{
    private const MAX_SIZE = 5242880;
    private const MAX_ATTACHMENTS_PER_REPORT = 3;
    private const MAX_IMAGE_DIMENSION = 8000;
    private const MAX_IMAGE_PIXELS = 40000000;

    public static function upload(PDO $pdo, int $reportId, array $user): void
    {
        // Lock the report row so simultaneous uploads cannot exceed the three-image limit.
        $pdo->beginTransaction();
        $check = $pdo->prepare(
            'SELECT user_id, status FROM reports WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $check->execute(['id' => $reportId]);
        $report = $check->fetch(PDO::FETCH_ASSOC);

        if (!$report || (int) $report['user_id'] !== (int) $user['id']) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Ripoti haipo au huna ruhusa ya kuibadilisha.'], 404);
        }

        if (in_array($report['status'], ['claim_pending', 'approved_for_handover', 'returned', 'rejected', 'archived'], true)) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Ripoti iliyofungwa haiwezi kupokea picha mpya.'], 409);
        }

        $count = $pdo->prepare('SELECT COUNT(*) FROM report_attachments WHERE report_id = :report_id');
        $count->execute(['report_id' => $reportId]);
        if ((int) $count->fetchColumn() >= self::MAX_ATTACHMENTS_PER_REPORT) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Ripoti inaweza kuwa na picha zisizozidi 3.'], 422);
        }

        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Chagua picha halali isiyozidi MB 5.'], 422);
        }
        $tmp = $file['tmp_name'] ?? '';
        $reportedSize = $file['size'] ?? null;
        if (!is_string($tmp) || !is_uploaded_file($tmp)
            || !is_int($reportedSize) || $reportedSize < 1 || $reportedSize > self::MAX_SIZE) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Picha lazima iwe halali na isizidi MB 5.'], 422);
        }

        // Do not trust upload metadata alone: verify the temporary file's actual size.
        clearstatcache(true, $tmp);
        $actualSize = @filesize($tmp);
        if (!is_int($actualSize) || $actualSize < 1
            || $actualSize > self::MAX_SIZE || $actualSize !== $reportedSize) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Ukubwa halisi wa picha si sahihi au umezidi MB 5.'], 422);
        }
        $size = $actualSize;

        $image = @getimagesize($tmp);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $width = is_array($image) ? (int) ($image[0] ?? 0) : 0;
        $height = is_array($image) ? (int) ($image[1] ?? 0) : 0;
        if ($image === false || !is_string($mime) || !isset($types[$mime])
            || ($image['mime'] ?? null) !== $mime
            || $width < 1 || $height < 1
            || $width > self::MAX_IMAGE_DIMENSION || $height > self::MAX_IMAGE_DIMENSION
            || $width * $height > self::MAX_IMAGE_PIXELS) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Tumia JPG, PNG au WEBP yenye vipimo vinavyokubalika.'], 422);
        }

        // Read with a hard byte limit so a changed or unexpected temp file cannot
        // cause an unbounded allocation before the database insert.
        $stream = @fopen($tmp, 'rb');
        if ($stream === false) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Imeshindikana kusoma picha.'], 500);
        }
        try {
            $imageContents = stream_get_contents($stream, self::MAX_SIZE + 1);
        } finally {
            fclose($stream);
        }
        if (!is_string($imageContents) || strlen($imageContents) !== $size
            || strlen($imageContents) > self::MAX_SIZE) {
            $pdo->rollBack();
            JsonResponse::send(['success' => false, 'message' => 'Ukubwa wa picha umebadilika wakati wa kuisoma.'], 422);
        }

        try {
            $name = basename((string) ($file['name'] ?? 'picha'));
            $name = mb_substr(preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $name) ?: 'picha', 0, 255);
            $insert = $pdo->prepare(
                'INSERT INTO report_attachments (report_id, storage_path, file_data, original_name, mime_type, file_size)
                 VALUES (:report_id, NULL, :file_data, :original_name, :mime_type, :file_size)'
            );
            $insert->bindValue(':report_id', $reportId, PDO::PARAM_INT);
            $insert->bindValue(':file_data', $imageContents, PDO::PARAM_LOB);
            $insert->bindValue(':original_name', $name, PDO::PARAM_STR);
            $insert->bindValue(':mime_type', $mime, PDO::PARAM_STR);
            $insert->bindValue(':file_size', $size, PDO::PARAM_INT);
            $insert->execute();
            $attachmentId = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Attachment database insert failed: ' . $exception->getMessage());
            JsonResponse::send(['success' => false, 'message' => 'Picha haijahifadhiwa kwenye hifadhidata.'], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Picha imeambatanishwa.',
            'data' => ['id' => $attachmentId],
        ], 201);
    }

    public static function show(PDO $pdo, int $reportId, int $attachmentId, array $user): void
    {
        $query = $pdo->prepare(
            'SELECT a.storage_path, a.file_data, a.mime_type, r.user_id,
                    EXISTS (
                        SELECT 1 FROM matches m
                        INNER JOIN reports lost ON lost.id = m.lost_report_id
                        WHERE m.found_report_id = r.id
                          AND lost.user_id = :viewer_id
                          AND lost.status NOT IN ("claim_pending", "approved_for_handover", "returned", "rejected", "archived")
                          AND r.status NOT IN ("claim_pending", "approved_for_handover", "returned", "rejected", "archived")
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
        if (!$row || ((int) $row['user_id'] !== (int) $user['id']
            && $user['role'] !== 'admin' && !(bool) $row['matched_member_access'])) {
            JsonResponse::send(['success' => false, 'message' => 'Picha haipo au huna ruhusa ya kuiona.'], 404);
        }

        header('Content-Type: ' . $row['mime_type']);
        header('Content-Disposition: inline; filename="report-image"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        if ($row['file_data'] !== null) {
            $contents = $row['file_data'];
            if (is_resource($contents)) {
                $contents = stream_get_contents($contents);
            }
            if (!is_string($contents)) {
                JsonResponse::send(['success' => false, 'message' => 'Faili la picha halipatikani.'], 404);
            }
            header('Content-Length: ' . strlen($contents));
            echo $contents;
            exit;
        }

        // Backward compatibility for attachments created before database-backed storage.
        $root = realpath(dirname(__DIR__, 2) . '/storage/report-attachments');
        $path = $root !== false ? realpath($root . '/' . basename((string) $row['storage_path'])) : false;
        if ($root === false || $path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            JsonResponse::send(['success' => false, 'message' => 'Faili la picha halipatikani.'], 404);
        }
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
        exit;
    }
}
