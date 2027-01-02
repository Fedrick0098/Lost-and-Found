<?php
declare(strict_types=1);

/**
 * MySQL integration test for the persisted matching and recovery workflow.
 *
 * This test exercises the real MatchingService against MySQL, then verifies
 * the database constraints and persisted state transitions used by claim
 * review and handover. The separate HttpWorkflowE2E.mjs suite exercises the
 * actual front controller and authenticated Student/Admin API workflows.
 */

require_once __DIR__ . '/../src/Matching/MatchingSettings.php';
require_once __DIR__ . '/../src/Matching/MatchingService.php';
require_once __DIR__ . '/../src/Security/RateLimiter.php';

use App\Matching\MatchingSettings;
use App\Matching\MatchingService;
use App\Security\RateLimiter;

function integrationExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$name = getenv('DB_NAME') ?: 'lost_and_found';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

$pdoOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

// CI starts with an empty disposable MySQL service. Load the repository's
// canonical schema instead of maintaining a second test-only schema.
$bootstrap = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, $pdoOptions);
$schema = file_get_contents(__DIR__ . '/../../database/schema.sql');
if (!is_string($schema)) {
    throw new RuntimeException('Unable to read database/schema.sql.');
}
// The canonical schema contains SQL line comments; strip them before splitting
// statements so a leading comment is never sent as part of the first command.
$schema = preg_replace('/^\\s*--.*$/m', '', $schema) ?? $schema;
foreach (explode(';', $schema) as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $bootstrap->exec($statement);
    }
}
$bootstrap = null;

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
    $user,
    $pass,
    $pdoOptions
);

$rateLimitIdentity = 'mysql-integration-' . bin2hex(random_bytes(8));
$rateLimitFirst = RateLimiter::consume($pdo, 'integration-test', $rateLimitIdentity, 2, 60);
$rateLimitSecond = RateLimiter::consume($pdo, 'integration-test', $rateLimitIdentity, 2, 60);
$rateLimitThird = RateLimiter::consume($pdo, 'integration-test', $rateLimitIdentity, 2, 60);
integrationExpect(
    $rateLimitFirst['allowed'] && $rateLimitSecond['allowed']
        && !$rateLimitThird['allowed'] && $rateLimitThird['attempts'] === 3,
    'RateLimiter must atomically allow the configured attempts and reject the next one.'
);

$pdo->prepare(
    'UPDATE rate_limit_buckets
     SET window_started_at = UTC_TIMESTAMP() - INTERVAL 61 SECOND
     WHERE bucket_key = :bucket_key'
)->execute([
    'bucket_key' => hash('sha256', 'integration-test' . "\0" . $rateLimitIdentity),
]);
$rateLimitReset = RateLimiter::consume($pdo, 'integration-test', $rateLimitIdentity, 2, 60);
integrationExpect(
    $rateLimitReset['allowed'] && $rateLimitReset['attempts'] === 1,
    'RateLimiter must reset the attempt count after the fixed window expires.'
);

$studentRoleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'student'")->fetchColumn();
$adminRoleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'admin'")->fetchColumn();
$categoryId = (int) $pdo->query("SELECT id FROM item_categories WHERE is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();

integrationExpect($studentRoleId > 0 && $adminRoleId > 0 && $categoryId > 0, 'Seeded roles and item categories must exist.');

$suffix = bin2hex(random_bytes(5));
$insertUser = $pdo->prepare(
    'INSERT INTO users (role_id, full_name, email, password_hash, account_status)
     VALUES (:role_id, :full_name, :email, :password_hash, \'active\')'
);

$insertUser->execute([
    'role_id' => $studentRoleId,
    'full_name' => 'Integration Lost Owner',
    'email' => "lost-{$suffix}@integration.test",
    'password_hash' => password_hash('integration-only-password', PASSWORD_DEFAULT),
]);
$lostOwnerId = (int) $pdo->lastInsertId();

$insertUser->execute([
    'role_id' => $studentRoleId,
    'full_name' => 'Integration Finder',
    'email' => "finder-{$suffix}@integration.test",
    'password_hash' => password_hash('integration-only-password', PASSWORD_DEFAULT),
]);
$finderId = (int) $pdo->lastInsertId();

$insertUser->execute([
    'role_id' => $adminRoleId,
    'full_name' => 'Integration Admin',
    'email' => "admin-{$suffix}@integration.test",
    'password_hash' => password_hash('integration-only-password', PASSWORD_DEFAULT),
]);
$adminId = (int) $pdo->lastInsertId();

$matchingSettings = MatchingSettings::defaults();
$matchingSettings['candidate_window_days'] = 45;
$matchingSettings['candidate_limit'] = 150;
$matchingSettings['minimum_score'] = 30.0;
MatchingSettings::save($pdo, $adminId, $matchingSettings);
$reloadedMatchingSettings = MatchingSettings::load($pdo);
integrationExpect(
    $reloadedMatchingSettings['candidate_window_days'] === 45
        && $reloadedMatchingSettings['candidate_limit'] === 150,
    'Admin matching settings must persist and reload from MySQL.'
);



$insertReport = $pdo->prepare(
    'INSERT INTO reports
        (reference_code, user_id, category_id, report_type, item_name, description,
         colour, distinctive_features, incident_date, approximate_time, location, custody_location)
     VALUES
        (:reference_code, :user_id, :category_id, :report_type, :item_name, :description,
         :colour, :distinctive_features, :incident_date, :approximate_time, :location, :custody_location)'
);

$common = [
    'category_id' => $categoryId,
    'item_name' => 'Scientific calculator',
    'description' => 'Black scientific calculator with a cracked corner found near Hall E after class.',
    'colour' => 'Black',
    'distinctive_features' => 'Cracked upper right corner and faded RUCU sticker.',
    'incident_date' => date('Y-m-d'),
    'approximate_time' => '10:15:00',
    'location' => 'RUCU Hall E',
];

$insertReport->execute($common + [
    'reference_code' => "LF-LOST-{$suffix}",
    'user_id' => $lostOwnerId,
    'report_type' => 'lost',
    'custody_location' => null,
]);
$lostReportId = (int) $pdo->lastInsertId();

$insertReport->execute($common + [
    'reference_code' => "LF-FOUND-{$suffix}",
    'user_id' => $finderId,
    'report_type' => 'found',
    'custody_location' => 'Lost-and-Found Office, RUCU',
]);
$foundReportId = (int) $pdo->lastInsertId();

$pdo->prepare(
    "INSERT INTO private_ownership_clues (lost_report_id, clue_ciphertext)
     VALUES (:report_id, :ciphertext)"
)->execute([
    'report_id' => $lostReportId,
    'ciphertext' => 'integration-ciphertext-not-a-real-secret',
]);

// Exercise the production MatchingService and its real SQL queries.
$savedMatches = MatchingService::generateForReport($pdo, $lostReportId);
integrationExpect($savedMatches === 1, 'MatchingService must create one strong opposite-type match.');

$matchQuery = $pdo->prepare(
    'SELECT id, score, review_status FROM matches
     WHERE lost_report_id = :lost_id AND found_report_id = :found_id'
);
$matchQuery->execute(['lost_id' => $lostReportId, 'found_id' => $foundReportId]);
$match = $matchQuery->fetch();
integrationExpect(is_array($match), 'The lost/found pair must be persisted.');
integrationExpect((float) $match['score'] >= 30.0 && (float) $match['score'] <= 100.0, 'Persisted match score must be within the configured bounds.');
integrationExpect($match['review_status'] === 'suggested', 'New matches must start as suggestions.');

$notificationCount = $pdo->prepare(
    "SELECT COUNT(*) FROM notifications
     WHERE event_type IN ('possible_match', 'possible_match_admin')
       AND related_report_id = :found_id
       AND user_id IN (:lost_owner_id, :admin_id)"
);
$notificationCount->execute([
    'found_id' => $foundReportId,
    'lost_owner_id' => $lostOwnerId,
    'admin_id' => $adminId,
]);
integrationExpect((int) $notificationCount->fetchColumn() === 2, 'Matching must notify the lost-report owner and active Admin.');

$matchId = (int) $match['id'];
$pdo->prepare("UPDATE matches SET review_status = 'officer_review' WHERE id = :id")->execute(['id' => $matchId]);
$pdo->prepare("UPDATE matches SET review_status = 'confirmed' WHERE id = :id")->execute(['id' => $matchId]);

// Persist the claim-open transition and both report status updates atomically.
$pdo->beginTransaction();
try {
    $pdo->prepare(
        'INSERT INTO claims (match_id, claimant_user_id, message)
         VALUES (:match_id, :claimant_id, :message)'
    )->execute([
        'match_id' => $matchId,
        'claimant_id' => $lostOwnerId,
        'message' => 'I can identify the calculator and its markings.',
    ]);
    $claimId = (int) $pdo->lastInsertId();

    $pdo->prepare("UPDATE matches SET review_status = 'claim_opened' WHERE id = :id")
        ->execute(['id' => $matchId]);
    $pdo->prepare(
        "UPDATE reports SET status = 'claim_pending'
         WHERE id IN (:lost_id, :found_id)"
    )->execute(['lost_id' => $lostReportId, 'found_id' => $foundReportId]);

    $pdo->prepare(
        "INSERT INTO notifications (user_id, event_type, title, message, related_report_id, related_claim_id)
         SELECT id, 'claim_submitted', 'Claim submitted', 'A claim awaits review.', :report_id, :claim_id
         FROM users WHERE id = :admin_id AND account_status = 'active'"
    )->execute(['report_id' => $lostReportId, 'claim_id' => $claimId, 'admin_id' => $adminId]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$statuses = $pdo->prepare('SELECT id, status FROM reports WHERE id IN (:lost_id, :found_id) ORDER BY id');
$statuses->execute(['lost_id' => $lostReportId, 'found_id' => $foundReportId]);
integrationExpect(count($statuses->fetchAll()) === 2, 'Both linked reports must remain available after claim creation.');

// Exercise more-information request and Student response persistence.
$pdo->prepare(
    "UPDATE claims SET status = 'more_information_required', decision_reason = 'Describe the unique marking.' WHERE id = :id"
)->execute(['id' => $claimId]);
$pdo->prepare(
    "UPDATE claims SET message = 'There is a faded RUCU sticker under the battery cover.', status = 'pending' WHERE id = :id"
)->execute(['id' => $claimId]);
$claimStatus = $pdo->prepare('SELECT status, message FROM claims WHERE id = :id');
$claimStatus->execute(['id' => $claimId]);
$claimAfterResponse = $claimStatus->fetch();
integrationExpect($claimAfterResponse['status'] === 'pending', 'Student response must return the claim to pending review.');
integrationExpect(str_contains($claimAfterResponse['message'], 'RUCU sticker'), 'Student response must be persisted.');

$pdo->beginTransaction();
try {
    $pdo->prepare(
        "UPDATE claims
         SET status = 'approved', decision_reason = 'Ownership details verified.',
             reviewed_by = :admin_id, reviewed_at = NOW()
         WHERE id = :claim_id"
    )->execute(['admin_id' => $adminId, 'claim_id' => $claimId]);

    foreach ([$lostOwnerId, $finderId] as $recipientId) {
        $pdo->prepare(
            "INSERT INTO notifications
                (user_id, event_type, title, message, related_report_id, related_claim_id)
             VALUES (:user_id, 'claim_decision', 'Claim decision', 'The claim passed review.', :report_id, :claim_id)"
        )->execute([
            'user_id' => $recipientId,
            'report_id' => $lostReportId,
            'claim_id' => $claimId,
        ]);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$pdo->beginTransaction();
try {
    $pdo->prepare(
        'INSERT INTO handovers (claim_id, officer_id, recipient_user_id, handed_over_at, notes)
         VALUES (:claim_id, :admin_id, :recipient_id, NOW(), :notes)'
    )->execute([
        'claim_id' => $claimId,
        'admin_id' => $adminId,
        'recipient_id' => $lostOwnerId,
        'notes' => 'Integration test handover record.',
    ]);
    $pdo->prepare("UPDATE reports SET status = 'returned' WHERE id IN (:lost_id, :found_id)")
        ->execute(['lost_id' => $lostReportId, 'found_id' => $foundReportId]);
    $pdo->prepare("UPDATE matches SET review_status = 'confirmed' WHERE id = :match_id")
        ->execute(['match_id' => $matchId]);
    $pdo->prepare(
        'INSERT INTO case_activity_logs (report_id, actor_user_id, action, details)
         VALUES (:report_id, :admin_id, :action, :details)'
    )->execute([
        'report_id' => $lostReportId,
        'admin_id' => $adminId,
        'action' => 'handover_completed',
        'details' => json_encode(['claim_id' => $claimId], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$finalStatuses = $pdo->prepare('SELECT status FROM reports WHERE id IN (:lost_id, :found_id)');
$finalStatuses->execute(['lost_id' => $lostReportId, 'found_id' => $foundReportId]);
$finalValues = array_column($finalStatuses->fetchAll(), 'status');
integrationExpect(count($finalValues) === 2 && count(array_filter($finalValues, static fn(string $status): bool => $status === 'returned')) === 2, 'Both reports must be marked returned after handover.');

$handoverCount = $pdo->prepare('SELECT COUNT(*) FROM handovers WHERE claim_id = :claim_id');
$handoverCount->execute(['claim_id' => $claimId]);
integrationExpect((int) $handoverCount->fetchColumn() === 1, 'A completed claim must have exactly one handover record.');

$decisionNotifications = $pdo->prepare(
    "SELECT COUNT(*) FROM notifications
     WHERE related_claim_id = :claim_id AND event_type = 'claim_decision'
       AND user_id IN (:lost_owner_id, :finder_id)"
);
$decisionNotifications->execute([
    'claim_id' => $claimId,
    'lost_owner_id' => $lostOwnerId,
    'finder_id' => $finderId,
]);
integrationExpect((int) $decisionNotifications->fetchColumn() === 2, 'Both Students must receive the claim decision notification.');

$studentMatchColumns = $pdo->query(
    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports'"
)->fetchAll(PDO::FETCH_COLUMN);
integrationExpect(in_array('custody_location', $studentMatchColumns, true), 'Custody data remains stored for authorized Admin workflows; API privacy is covered by contract tests.');

echo "MySQL workflow integration tests passed.\n";
