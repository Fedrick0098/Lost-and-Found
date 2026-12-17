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
$notifications = $read('src/Notifications/NotificationController.php');

expectContract(
    str_contains($routes, "$officer = AuthGuard::requireRole($pdo, ['admin']);"),
    'Admin claim review routes must require the Admin role.'
);
expectContract(
    str_contains($studentClaims, "if ((int) $match['lost_owner_id'] !== $userId)"),
    'Only the owner of the lost-item report may open a claim.'
);
expectContract(
    str_contains($studentClaims, "if ((int) $claim['claimant_user_id'] !== $userId)"),
    'Only the claimant may respond to a request for more information.'
);
expectContract(
    str_contains($studentClaims, 'WHERE c.claimant_user_id = :user_id'),
    'Students must only retrieve claims they submitted.'
);
expectContract(
    str_contains($adminClaims, "if ($claim['status'] !== 'approved')"),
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
expectContract(
    str_contains($notifications, 'WHERE user_id = :user_id')
        && str_contains($notifications, 'WHERE id = :notification_id AND user_id = :user_id'),
    'Notification reads and updates must be scoped to the authenticated user.'
);

echo "Claim workflow security contract tests passed.\n";
