<?php
declare(strict_types=1);

/**
 * Static security-contract checks for the claim workflow.
 *
 * These checks guard critical ownership, role, transition, and privacy rules.
 * They complement (but do not replace) database-backed integration tests.
 */

function expectContract(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$read = static function (string $path): string {
    $content = file_get_contents(__DIR__ . '/../' . $path);

    if (!is_string($content)) {
        throw new RuntimeException('Unable to read source file: ' . $path);
    }

    return $content;
};

$routes = $read('public/index.php');
$studentClaims = $read('src/Claims/ClaimController.php');
$adminClaims = $read('src/Officer/OfficerClaimController.php');
$memberMatches = $read('src/Matching/MemberMatchController.php');
$memberReports = $read('src/Reports/ReportController.php');
$notifications = $read('src/Notifications/NotificationController.php');
$attachments = $read('src/Reports/ReportAttachmentController.php');
$authGuard = $read('src/Security/AuthGuard.php');
$matchingServiceRequire = "require_once __DIR__ . '/../src/Matching/MatchingService.php';";
$reportControllerRequire = "require_once __DIR__ . '/../src/Reports/ReportController.php';";
$matchingServicePosition = strpos($routes, $matchingServiceRequire);
$reportControllerPosition = strpos($routes, $reportControllerRequire);

expectContract(
    $matchingServicePosition !== false
        && $reportControllerPosition !== false
        && $matchingServicePosition < $reportControllerPosition,
    'The HTTP front controller must load MatchingService before ReportController uses it.'
);


$legacyRoleAllowlist = <<<'SOURCE'
['student', 'officer', 'admin']
SOURCE;
$legacyOfficerCheck = <<<'SOURCE'
if ($user['role'] === 'officer')
SOURCE;
$legacyOfficerNormalization = <<<'SOURCE'
$user['role'] = 'admin';
SOURCE;

expectContract(
    !str_contains($routes, $legacyRoleAllowlist)
        && str_contains($authGuard, $legacyOfficerCheck)
        && str_contains($authGuard, $legacyOfficerNormalization),
    'Routes must use only Student/Admin role allowlists while AuthGuard normalizes legacy Officer accounts.'
);

$adminRouteGuard = <<<'SOURCE'
$officer = AuthGuard::requireRole($pdo, ['admin']);
SOURCE;
$lostOwnerGuard = <<<'SOURCE'
if ((int) $match['lost_owner_id'] !== $userId)
SOURCE;
$claimantGuard = <<<'SOURCE'
if ((int) $claim['claimant_user_id'] !== $userId)
SOURCE;
$approvedHandoverGuard = <<<'SOURCE'
if ($claim['status'] !== 'approved')
SOURCE;

expectContract(
    str_contains($routes, $adminRouteGuard),
    'Admin claim review routes must require the Admin role.'
);
expectContract(
    str_contains($studentClaims, $lostOwnerGuard),
    'Only the owner of the lost-item report may open a claim.'
);
expectContract(
    str_contains($studentClaims, $claimantGuard),
    'Only the claimant may respond to a request for more information.'
);
expectContract(
    str_contains($studentClaims, 'WHERE c.claimant_user_id = :user_id'),
    'Students must only retrieve claims they submitted.'
);
expectContract(
    str_contains($adminClaims, $approvedHandoverGuard),
    'Handover must not proceed before a claim is approved.'
);
expectContract(
    str_contains($adminClaims, 'found.custody_location')
        && str_contains($adminClaims, 'SecretEncryption::decrypt'),
    'Admin claim review must retain access to custody details and encrypted ownership clues.'
);
expectContract(
    !str_contains($memberMatches, 'custody_location')
        && !str_contains($memberMatches, 'ownership_clue'),
    'Student match responses must not expose custody details or private ownership clues.'
);

$memberReportsMethodStart = strpos($memberReports, 'public static function mine');
$memberReportsMethodEnd = strpos($memberReports, 'private static function stringValue', $memberReportsMethodStart ?: 0);
$memberReportsMethod = $memberReportsMethodStart === false
    ? ''
    : substr($memberReports, $memberReportsMethodStart, $memberReportsMethodEnd === false
        ? null
        : $memberReportsMethodEnd - $memberReportsMethodStart);
expectContract(
    $memberReportsMethod !== '' && !str_contains($memberReportsMethod, 'custody_location'),
    'Student report listings must not expose private found-item custody locations.'
);
$adminAttachmentGuard = <<<'SOURCE'
$user['role'] !== 'admin'
SOURCE;
$legacyOfficerAttachmentGuard = <<<'SOURCE'
$user['role'] !== 'officer'
SOURCE;

expectContract(
    str_contains($attachments, $adminAttachmentGuard)
        && !str_contains($attachments, $legacyOfficerAttachmentGuard),
    'Admin users must be able to inspect report attachments during ownership verification.'
);

expectContract(
    str_contains($notifications, 'WHERE user_id = :user_id')
        && str_contains($notifications, 'WHERE id = :notification_id AND user_id = :user_id'),
    'Notification reads and updates must be scoped to the authenticated user.'
);

echo "Claim workflow security contract tests passed.\n";
