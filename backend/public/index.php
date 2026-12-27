<?php
declare(strict_types=1);

use App\Auth\AuthController;
use App\Admin\AdminController;
use App\Security\AuthGuard;
use App\Security\RateLimiter;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Security\SessionManager;
use App\Reports\ReportController;
use App\Reports\ReportAttachmentController;
use App\Officer\OfficerController;
use App\Officer\MatchController;
use App\Claims\ClaimController;
use App\Officer\OfficerClaimController;
use App\Notifications\NotificationController;
use App\Communications\CommunicationController;
use App\Matching\MatchingSettingsController;
use App\Matching\MemberMatchController;
use App\Groups\PlatformGroupController;

// Load private host configuration before starting sessions so HTTPS cookie
// settings and database secrets are available to every request.
$localConfig = __DIR__ . '/../config/local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

require_once __DIR__ . '/../src/Http/JsonResponse.php';
require_once __DIR__ . '/../src/Http/Request.php';
require_once __DIR__ . '/../src/Security/SessionManager.php';
require_once __DIR__ . '/../src/Auth/AuthController.php';
require_once __DIR__ . '/../src/Security/AuthGuard.php';
require_once __DIR__ . '/../src/Security/RateLimiter.php';
require_once __DIR__ . '/../src/Admin/AdminController.php';
require_once __DIR__ . '/../src/Security/SecretEncryption.php';
require_once __DIR__ . '/../src/Matching/MatchingSettings.php';
require_once __DIR__ . '/../src/Matching/MatchingService.php';
require_once __DIR__ . '/../src/Matching/MatchingSettingsController.php';
require_once __DIR__ . '/../src/Reports/ReportController.php';
require_once __DIR__ . '/../src/Reports/ReportAttachmentController.php';
require_once __DIR__ . '/../src/Officer/OfficerController.php';
require_once __DIR__ . '/../src/Officer/MatchController.php';
require_once __DIR__ . '/../src/Claims/ClaimController.php';
require_once __DIR__ . '/../src/Officer/OfficerClaimController.php';
require_once __DIR__ . '/../src/Notifications/NotificationController.php';
require_once __DIR__ . '/../src/Communications/CommunicationController.php';
require_once __DIR__ . '/../src/Communications/WhatsAppShareMessage.php';
require_once __DIR__ . '/../src/Matching/MemberMatchController.php';
require_once __DIR__ . '/../src/Groups/PlatformGroupController.php';

$applyRateLimit = static function (
    PDO $pdo,
    string $scope,
    int $limit,
    int $windowSeconds,
    ?int $userId = null
): void {
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!is_string($remoteAddress) || $remoteAddress === '') {
        $remoteAddress = 'unknown';
    }

    // Enforce both network-level and account-level buckets for signed-in actions.
    // The IP-only bucket also protects public login and registration endpoints.
    $results = [
        RateLimiter::consume($pdo, $scope . '-ip', $remoteAddress, $limit, $windowSeconds),
    ];
    if ($userId !== null) {
        $results[] = RateLimiter::consume($pdo, $scope . '-user', (string) $userId, $limit, $windowSeconds);
    }

    foreach ($results as $result) {
        if (!$result['allowed']) {
            header('Retry-After: ' . $result['retry_after']);
            JsonResponse::send([
                'success' => false,
                'message' => 'Umetuma maombi mengi kwa muda mfupi. Tafadhali subiri kisha ujaribu tena.',
                'data' => [
                    'retry_after' => $result['retry_after'],
                    'limit' => $limit,
                    'window_seconds' => $windowSeconds,
                ],
            ], 429);
        }
    }
};

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Permitted-Cross-Domain-Policies: none');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($requestPath) ? rtrim($requestPath, '/') : '/';

if ($path === '') {
    $path = '/';
}

// The built-in PHP server uses this file as a router; let it serve local assets directly.
if (PHP_SAPI === 'cli-server' && $method === 'GET') {
    if ($path === '/') {
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/index.html');
        exit;
    }

    $publicRoot = realpath(__DIR__);
    $requestedFile = realpath(__DIR__ . $path);

    if ($publicRoot !== false && $requestedFile !== false
        && str_starts_with($requestedFile, $publicRoot . DIRECTORY_SEPARATOR)
        && is_file($requestedFile)) {
        return false;
    }
}

if (str_starts_with($path, '/api/groups') || $path === '/api/courses' || str_starts_with($path, '/api/announcements') || str_starts_with($path, '/api/auth/') || str_starts_with($path, '/api/admin/') || str_starts_with($path, '/api/reports/') || str_starts_with($path, '/api/officer/') || str_starts_with($path, '/api/claims') || str_starts_with($path, '/api/notifications') || str_starts_with($path, '/api/matches') || $path === '/api/reports') {
    SessionManager::start();
}

if ($method === 'GET' && $path === '/api/health') {
    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $pdo->query('SELECT 1');

        JsonResponse::send([
            'success' => true,
            'message' => 'API and database are available.',
            'data' => [
                'api' => 'ok',
                'database' => 'ok',
            ],
        ]);
    } catch (Throwable $exception) {
        error_log('Health check failed: ' . $exception->getMessage());

        JsonResponse::send([
            'success' => false,
            'message' => 'The service is temporarily unavailable.',
            'data' => [
                'api' => 'ok',
                'database' => 'unavailable',
            ],
        ], 503);
    }
}

if ($path === '/api/health' && $method !== 'GET') {
    header('Allow: GET');

    JsonResponse::send([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

if ($method === 'GET' && $path === '/api/auth/csrf') {
    AuthController::csrf();
}

$authRoutes = [
    '/api/auth/register' => 'POST',
    '/api/auth/login' => 'POST',
    '/api/auth/logout' => 'POST',
    '/api/auth/me' => 'GET',
];

if (isset($authRoutes[$path])) {
    $requiredMethod = $authRoutes[$path];

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);

        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($method === 'POST' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi. Pata token mpya kisha jaribu tena.',
        ], 419);
    }

    if ($path === '/api/auth/logout') {
        AuthController::logout();
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';

        if ($path === '/api/auth/register') {
            $applyRateLimit($pdo, 'auth-register', 20, 3600);
        }

        if ($path === '/api/auth/login') {
            $applyRateLimit($pdo, 'auth-login', 30, 900);
        }

        if ($path === '/api/auth/register') {
            AuthController::register($pdo, Request::json());
        }

        if ($path === '/api/auth/login') {
            AuthController::login($pdo, Request::json());
        }

        if ($path === '/api/auth/me') {
            AuthController::me($pdo);
        }
    } catch (Throwable $exception) {
        error_log('Authentication request failed: ' . $exception->getMessage());

        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma haipatikani kwa sasa. Tafadhali jaribu tena.',
        ], 503);
    }
}


$adminStatusMatch = preg_match('#^/api/admin/users/([1-9][0-9]*)/status$#', $path, $matches) === 1;
$adminRoleMatch = preg_match('#^/api/admin/users/([1-9][0-9]*)/role$#', $path, $roleMatches) === 1;
$isPendingUsersRoute = $path === '/api/admin/users/pending';
$isAdminOfficersRoute = false;
$isAdminActivityRoute = $path === '/api/admin/activity';
$isMatchingSettingsRoute = $path === '/api/admin/settings/matching';
$isAdminReadRoute = $isPendingUsersRoute || $isAdminOfficersRoute || $isAdminActivityRoute
    || ($isMatchingSettingsRoute && $method === 'GET');

if ($isAdminReadRoute || $adminStatusMatch || $adminRoleMatch || $isMatchingSettingsRoute) {
    $requiredMethod = $isAdminReadRoute ? 'GET' : 'PATCH';

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);

        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi. Pata token mpya kisha jaribu tena.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $admin = AuthGuard::requireRole($pdo, ['admin']);
        if ($method !== 'GET') {
            $scope = $isMatchingSettingsRoute ? 'admin-settings-write' : 'admin-user-write';
            $applyRateLimit($pdo, $scope, 30, 3600, (int) $admin['id']);
        }

        if ($isMatchingSettingsRoute && $method === 'GET') {
            MatchingSettingsController::show($pdo);
        }

        if ($isMatchingSettingsRoute) {
            MatchingSettingsController::update($pdo, (int) $admin['id'], Request::json());
        }

        if ($isPendingUsersRoute) {
            AdminController::pendingUsers($pdo);
        }

        if ($isAdminOfficersRoute) {
            AdminController::officers($pdo);
        }

        if ($isAdminActivityRoute) {
            AdminController::activity($pdo);
        }

        if ($adminStatusMatch) {
            AdminController::updateAccountStatus(
                $pdo,
                (int) $matches[1],
                (int) $admin['id'],
                Request::json()
            );
        }

        AdminController::updateUserRole(
            $pdo,
            (int) $roleMatches[1],
            (int) $admin['id'],
            Request::json()
        );
    } catch (Throwable $exception) {
        error_log('Admin request failed: ' . $exception->getMessage());

        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma haipatikani kwa sasa. Tafadhali jaribu tena.',
        ], 503);
    }
}


$reportCategoriesRoute = $path === '/api/reports/categories';
$myReportsRoute = $path === '/api/reports/mine';
$createReportRoute = $path === '/api/reports';

if ($reportCategoriesRoute || $myReportsRoute || $createReportRoute) {
    $requiredMethod = $createReportRoute ? 'POST' : 'GET';

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);
        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($createReportRoute && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi. Pata token mpya kisha jaribu tena.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';

        if ($reportCategoriesRoute) {
            ReportController::categories($pdo);
        }

        $user = AuthGuard::requireRole($pdo, ['student', 'admin']);

        if ($createReportRoute) {
            $applyRateLimit($pdo, 'report-create', 20, 3600, (int) $user['id']);
        }

        if ($myReportsRoute) {
            ReportController::mine($pdo, $user);
        }

        ReportController::create($pdo, Request::json(), $user);
    } catch (Throwable $exception) {
        error_log('Report request failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma haipatikani kwa sasa. Tafadhali jaribu tena.',
        ], 503);
    }
}




$updateReportMatch = preg_match('#^/api/reports/([1-9][0-9]*)$#', $path, $updateReportMatches) === 1;

if ($updateReportMatch) {
    if ($method !== 'PATCH') {
        header('Allow: PATCH');
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    if (!SessionManager::verifyCsrf()) {
        JsonResponse::send(['success' => false, 'message' => 'CSRF token haipo au si sahihi.'], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student']);
        $applyRateLimit($pdo, 'report-update', 30, 3600, (int) $user['id']);
        ReportController::update($pdo, (int) $updateReportMatches[1], Request::json(), $user);
    } catch (Throwable $exception) {
        error_log('Report update request failed: ' . $exception->getMessage());
        JsonResponse::send(['success' => false, 'message' => 'Huduma ya kusasisha ripoti haipatikani.'], 503);
    }
}

$reportAttachmentUpload = preg_match('#^/api/reports/([1-9][0-9]*)/attachments$#', $path, $uploadAttachmentMatches) === 1;
$reportAttachmentView = preg_match('#^/api/reports/([1-9][0-9]*)/attachments/([1-9][0-9]*)$#', $path, $viewAttachmentMatches) === 1;

if ($reportAttachmentUpload || $reportAttachmentView) {
    $requiredMethod = $reportAttachmentUpload ? 'POST' : 'GET';
    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    if ($method === 'POST' && !SessionManager::verifyCsrf()) {
        JsonResponse::send(['success' => false, 'message' => 'CSRF token haipo au si sahihi.'], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student', 'admin']);
        if ($reportAttachmentUpload) {
            $applyRateLimit($pdo, 'attachment-upload', 10, 3600, (int) $user['id']);
            ReportAttachmentController::upload($pdo, (int) $uploadAttachmentMatches[1], $user);
        }
        ReportAttachmentController::show(
            $pdo,
            (int) $viewAttachmentMatches[1],
            (int) $viewAttachmentMatches[2],
            $user
        );
    } catch (Throwable $exception) {
        error_log('Report attachment request failed: ' . $exception->getMessage());
        JsonResponse::send(['success' => false, 'message' => 'Huduma ya picha haipatikani kwa sasa.'], 503);
    }
}


$officerMatchesRoute = $path === '/api/officer/matches';
$officerMatchReview = preg_match('#^/api/officer/matches/([1-9][0-9]*)/review$#', $path, $officerMatchReviewMatches) === 1;
$officerMatchDecision = preg_match('#^/api/officer/matches/([1-9][0-9]*)/decision$#', $path, $officerMatchDecisionMatches) === 1;
$officerReportsRoute = $path === '/api/officer/reports';
$officerReportMatch = preg_match('#^/api/officer/reports/([1-9][0-9]*)$#', $path, $officerMatches) === 1;
$officerStatusMatch = preg_match('#^/api/officer/reports/([1-9][0-9]*)/status$#', $path, $officerStatusMatches) === 1;

if ($officerMatchesRoute || $officerMatchReview || $officerMatchDecision || $officerReportsRoute || $officerReportMatch || $officerStatusMatch) {
    $requiredMethod = $officerMatchesRoute || $officerReportsRoute || $officerReportMatch ? 'GET' : 'PATCH';

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);
        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $officer = AuthGuard::requireRole($pdo, ['admin']);

        if ($method !== 'GET') {
            $applyRateLimit($pdo, 'admin-report-match-write', 60, 3600, (int) $officer['id']);
        }

        if ($officerMatchesRoute) {
            MatchController::index($pdo);
        }

        if ($officerMatchReview) {
            MatchController::markForReview($pdo, (int) $officerMatchReviewMatches[1]);
        }

        if ($officerMatchDecision) {
            MatchController::decide(
                $pdo,
                (int) $officerMatchDecisionMatches[1],
                (int) $officer['id'],
                Request::json()
            );
        }

        if ($officerReportsRoute) {
            OfficerController::reports($pdo);
        }

        if ($officerReportMatch) {
            OfficerController::show($pdo, (int) $officerMatches[1]);
        }

        OfficerController::updateStatus(
            $pdo,
            (int) $officerStatusMatches[1],
            (int) $officer['id'],
            Request::json()
        );
    } catch (Throwable $exception) {
        error_log('Officer request failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma haipatikani kwa sasa. Tafadhali jaribu tena.',
        ], 503);
    }
}


$claimsMineRoute = $path === '/api/claims/mine';
$claimsCreateRoute = $path === '/api/claims';
$claimResponseMatch = preg_match('#^/api/claims/([1-9][0-9]*)/response$#', $path, $claimResponseMatches) === 1;

if ($claimsMineRoute || $claimsCreateRoute || $claimResponseMatch) {
    $requiredMethod = $claimsMineRoute ? 'GET' : ($claimsCreateRoute ? 'POST' : 'PATCH');

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);
        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student', 'admin']);

        if ($claimsCreateRoute) {
            $applyRateLimit($pdo, 'claim-create', 5, 3600, (int) $user['id']);
        } elseif ($claimResponseMatch) {
            $applyRateLimit($pdo, 'claim-response', 10, 3600, (int) $user['id']);
        }

        if ($claimsMineRoute) {
            ClaimController::mine($pdo, (int) $user['id']);
        }

        if ($claimResponseMatch) {
            ClaimController::respond(
                $pdo,
                (int) $claimResponseMatches[1],
                (int) $user['id'],
                Request::json()
            );
        }

        ClaimController::create($pdo, (int) $user['id'], Request::json());
    } catch (Throwable $exception) {
        error_log('Claim request failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma ya claim haipatikani kwa sasa.',
        ], 503);
    }
}

$officerClaimsRoute = $path === '/api/officer/claims';
$officerClaimShow = preg_match('#^/api/officer/claims/([1-9][0-9]*)$#', $path, $claimMatches) === 1;
$officerClaimDecision = preg_match('#^/api/officer/claims/([1-9][0-9]*)/decision$#', $path, $decisionMatches) === 1;
$officerClaimHandover = preg_match('#^/api/officer/claims/([1-9][0-9]*)/handover$#', $path, $handoverMatches) === 1;

if ($officerClaimsRoute || $officerClaimShow || $officerClaimDecision || $officerClaimHandover) {
    $requiredMethod = ($officerClaimsRoute || $officerClaimShow)
        ? 'GET'
        : ($officerClaimHandover ? 'POST' : 'PATCH');

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);
        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $officer = AuthGuard::requireRole($pdo, ['admin']);

        if ($method !== 'GET') {
            $applyRateLimit($pdo, 'admin-claim-write', 60, 3600, (int) $officer['id']);
        }

        if ($officerClaimsRoute) {
            OfficerClaimController::index($pdo);
        }

        if ($officerClaimShow) {
            OfficerClaimController::show($pdo, (int) $claimMatches[1]);
        }

        if ($officerClaimDecision) {
            OfficerClaimController::decide(
                $pdo,
                (int) $decisionMatches[1],
                (int) $officer['id'],
                Request::json()
            );
        }

        OfficerClaimController::handover(
            $pdo,
            (int) $handoverMatches[1],
            (int) $officer['id'],
            Request::json()
        );
    } catch (Throwable $exception) {
        error_log('Officer claim request failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma ya Officer haipatikani kwa sasa.',
        ], 503);
    }
}





$whatsappGroupsRoute = $path === '/api/admin/whatsapp/groups';
$whatsappGroupDelete = preg_match('#^/api/admin/whatsapp/groups/([1-9][0-9]*)$#', $path, $whatsappGroupMatches) === 1;
$whatsappReportsRoute = $path === '/api/admin/whatsapp/reports';
$whatsappSharesRoute = $path === '/api/admin/whatsapp/shares';

if ($whatsappGroupsRoute || $whatsappGroupDelete || $whatsappReportsRoute || $whatsappSharesRoute) {
    $requiredMethod = $whatsappGroupsRoute
        ? ($method === 'GET' ? 'GET' : 'POST')
        : ($whatsappGroupDelete ? 'DELETE' : ($whatsappReportsRoute ? 'GET' : 'POST'));

    if ($method !== $requiredMethod) {
        header('Allow: ' . ($whatsappGroupsRoute ? 'GET, POST' : ($whatsappGroupDelete ? 'DELETE' : $requiredMethod)));
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }

    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $admin = AuthGuard::requireRole($pdo, ['admin']);
        if ($method !== 'GET') {
            $applyRateLimit($pdo, 'admin-communications-write', 60, 3600, (int) $admin['id']);
        }

        if ($whatsappGroupsRoute && $method === 'GET') {
            CommunicationController::whatsappGroups($pdo);
        }

        if ($whatsappGroupsRoute && $method === 'POST') {
            CommunicationController::createWhatsAppGroup($pdo, Request::json(), (int) $admin['id']);
        }

        if ($whatsappGroupDelete) {
            CommunicationController::deleteWhatsAppGroup($pdo, (int) $whatsappGroupMatches[1]);
        }

        if ($whatsappSharesRoute) {
            CommunicationController::recordWhatsAppShare($pdo, Request::json(), $admin);
        }

        CommunicationController::whatsappReports($pdo);
    } catch (Throwable $exception) {
        error_log('Admin WhatsApp workflow failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma ya usimamizi wa WhatsApp haipatikani kwa sasa.',
        ], 503);
    }
}

$adminPlatformGroupsRoute = $path === '/api/admin/groups';
$adminPlatformGroupDelete = preg_match('#^/api/admin/groups/([1-9][0-9]*)$#', $path, $platformGroupDeleteMatches) === 1;
$adminPlatformGroupMembers = preg_match('#^/api/admin/groups/([1-9][0-9]*)/members$#', $path, $platformGroupMembersMatches) === 1;
$adminPlatformGroupMember = preg_match('#^/api/admin/groups/([1-9][0-9]*)/members/([1-9][0-9]*)$#', $path, $platformGroupMemberMatches) === 1;
$memberPlatformGroupsRoute = $path === '/api/groups';
$platformGroupReportsMatch = preg_match('#^/api/groups/([1-9][0-9]*)/reports$#', $path, $platformGroupReportsMatches) === 1;

if ($adminPlatformGroupsRoute || $adminPlatformGroupDelete || $adminPlatformGroupMembers || $adminPlatformGroupMember) {
    if ($adminPlatformGroupsRoute) {
        $allowedMethods = 'GET, POST';
    } elseif ($adminPlatformGroupMembers) {
        $allowedMethods = 'GET, POST';
    } elseif ($adminPlatformGroupMember) {
        $allowedMethods = 'DELETE';
    } else {
        $allowedMethods = 'DELETE';
    }
    if (!in_array($method, explode(', ', $allowedMethods), true)) {
        header('Allow: ' . $allowedMethods);
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send(['success' => false, 'message' => 'CSRF token haipo au si sahihi.'], 419);
    }
    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $admin = AuthGuard::requireRole($pdo, ['admin']);
        if ($method !== 'GET') {
            $applyRateLimit($pdo, 'admin-groups-write', 60, 3600, (int) $admin['id']);
        }
        if ($adminPlatformGroupsRoute && $method === 'GET') {
            PlatformGroupController::index($pdo, ['role' => 'admin']);
        } elseif ($adminPlatformGroupsRoute && $method === 'POST') {
            $admin = AuthGuard::requireRole($pdo, ['admin']);
            PlatformGroupController::create($pdo, Request::json(), (int) $admin['id']);
        } elseif ($adminPlatformGroupMembers && $method === 'GET') {
            PlatformGroupController::members($pdo, (int) $platformGroupMembersMatches[1]);
        } elseif ($adminPlatformGroupMembers && $method === 'POST') {
            PlatformGroupController::addMember($pdo, (int) $platformGroupMembersMatches[1], Request::json());
        } elseif ($adminPlatformGroupMember && $method === 'DELETE') {
            PlatformGroupController::removeMember($pdo, (int) $platformGroupMemberMatches[1], (int) $platformGroupMemberMatches[2]);
        } elseif ($adminPlatformGroupDelete) {
            PlatformGroupController::delete($pdo, (int) $platformGroupDeleteMatches[1]);
        }
    } catch (Throwable $exception) {
        error_log('Platform group administration failed: ' . $exception->getMessage());
        JsonResponse::send(['success' => false, 'message' => 'Huduma ya groups haipatikani kwa sasa.'], 503);
    }
}

if ($memberPlatformGroupsRoute || $platformGroupReportsMatch) {
    if ($method !== 'GET') {
        header('Allow: GET');
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student', 'admin']);
        if ($memberPlatformGroupsRoute) {
            PlatformGroupController::index($pdo, $user);
        }
        PlatformGroupController::reports($pdo, (int) $platformGroupReportsMatches[1], $user);
    } catch (Throwable $exception) {
        error_log('Platform group request failed: ' . $exception->getMessage());
        JsonResponse::send(['success' => false, 'message' => 'Taarifa za group hazipatikani kwa sasa.'], 503);
    }
}

$coursesRoute = $path === '/api/courses';
if ($coursesRoute) {
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    if ($method === 'POST' && !SessionManager::verifyCsrf()) {
        JsonResponse::send(['success' => false, 'message' => 'CSRF token haipo au si sahihi.'], 419);
    }
    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        if ($method === 'GET') {
            CommunicationController::courses($pdo);
        }
        $admin = AuthGuard::requireRole($pdo, ['admin']);
        $applyRateLimit($pdo, 'admin-courses-write', 30, 3600, (int) $admin['id']);
        CommunicationController::createCourse($pdo, Request::json());
    } catch (Throwable $exception) {
        error_log('Course request failed: ' . $exception->getMessage());
        JsonResponse::send(['success' => false, 'message' => 'Huduma ya course haipatikani.'], 503);
    }
}

$announcementsRoute = $path === '/api/announcements';
if ($announcementsRoute) {
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        JsonResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    if ($method === 'POST' && !SessionManager::verifyCsrf()) {
        JsonResponse::send(['success' => false, 'message' => 'CSRF token haipo au si sahihi.'], 419);
    }
    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student', 'admin']);
        if ($method === 'GET') {
            CommunicationController::announcements($pdo, $user);
        }
        $admin = AuthGuard::requireRole($pdo, ['admin']);
        $applyRateLimit($pdo, 'admin-announcements-write', 30, 3600, (int) $admin['id']);
        CommunicationController::createAnnouncement($pdo, (int) $admin['id'], Request::json());
    } catch (Throwable $exception) {
        error_log('Announcement request failed: ' . $exception->getMessage());
        JsonResponse::send(['success' => false, 'message' => 'Huduma ya matangazo haipatikani.'], 503);
    }
}

$notificationsRoute = $path === '/api/notifications';
$notificationsReadAllRoute = $path === '/api/notifications/read-all';
$notificationReadMatch = preg_match('#^/api/notifications/([1-9][0-9]*)/read$#', $path, $notificationMatches) === 1;

if ($notificationsRoute || $notificationsReadAllRoute || $notificationReadMatch) {
    $requiredMethod = $notificationsRoute ? 'GET' : 'PATCH';

    if ($method !== $requiredMethod) {
        header('Allow: ' . $requiredMethod);
        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    if ($method !== 'GET' && !SessionManager::verifyCsrf()) {
        JsonResponse::send([
            'success' => false,
            'message' => 'CSRF token haipo au si sahihi.',
        ], 419);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student', 'admin']);
        if ($method !== 'GET') {
            $applyRateLimit($pdo, 'notification-write', 60, 3600, (int) $user['id']);
        }

        if ($notificationsRoute) {
            NotificationController::index($pdo, (int) $user['id']);
        }

        if ($notificationsReadAllRoute) {
            NotificationController::markAllRead($pdo, (int) $user['id']);
        }

        NotificationController::markRead(
            $pdo,
            (int) $user['id'],
            (int) $notificationMatches[1]
        );
    } catch (Throwable $exception) {
        error_log('Notification request failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Huduma ya notifications haipatikani kwa sasa.',
        ], 503);
    }
}


if ($path === '/api/matches/mine') {
    if ($method !== 'GET') {
        header('Allow: GET');
        JsonResponse::send([
            'success' => false,
            'message' => 'Method not allowed.',
        ], 405);
    }

    try {
        /** @var PDO $pdo */
        $pdo = require __DIR__ . '/../config/database.php';
        $user = AuthGuard::requireRole($pdo, ['student']);
        MemberMatchController::mine($pdo, (int) $user['id']);
    } catch (Throwable $exception) {
        error_log('Member match request failed: ' . $exception->getMessage());
        JsonResponse::send([
            'success' => false,
            'message' => 'Orodha ya match haipatikani kwa sasa.',
        ], 503);
    }
}

JsonResponse::send([
    'success' => false,
    'message' => 'API endpoint not found.',
], 404);
