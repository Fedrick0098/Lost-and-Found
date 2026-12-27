<?php
declare(strict_types=1);

namespace App\Auth;

use App\Http\JsonResponse;
use App\Security\SessionManager;
use PDO;
use PDOException;
use Throwable;

final class AuthController
{
    public static function csrf(): void
    {
        JsonResponse::send([
            'success' => true,
            'data' => ['csrf_token' => SessionManager::csrfToken()],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function register(PDO $pdo, array $input): void
    {
        $fullNameInput = $input['full_name'] ?? null;
        $emailInput = $input['email'] ?? null;
        $password = $input['password'] ?? null;
        $phoneInput = $input['phone'] ?? '';
        $courseIdInput = $input['course_id'] ?? null;

        if (!is_string($fullNameInput) || !is_string($emailInput)
            || !is_string($password) || !is_string($phoneInput)
            || ($courseIdInput !== null && $courseIdInput !== ''
                && filter_var($courseIdInput, FILTER_VALIDATE_INT) === false)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Taarifa ulizotuma haziko kwenye muundo sahihi.',
            ], 422);
        }

        $fullName = trim($fullNameInput);
        $email = strtolower(trim($emailInput));
        $phone = trim($phoneInput);

        $nameLength = function_exists('mb_strlen') ? mb_strlen($fullName, 'UTF-8') : strlen($fullName);

        if ($nameLength < 2 || $nameLength > 150) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Jina kamili linapaswa kuwa na herufi 2 hadi 150.',
            ], 422);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Tafadhali tumia barua pepe sahihi.',
            ], 422);
        }

        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Nenosiri linapaswa kuwa na angalau herufi 8 na lisizidi bytes 72.',
            ], 422);
        }

        if (strlen($phone) > 30) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Namba ya simu imezidi urefu unaoruhusiwa.',
            ], 422);
        }

        $roleStatement = $pdo->prepare("SELECT id FROM roles WHERE name = :role LIMIT 1");
        $roleStatement->execute(['role' => 'student']);
        $roleId = $roleStatement->fetchColumn();

        if ($roleId === false) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Usajili haupatikani kwa sasa.',
            ], 503);
        }

        $courseId = ($courseIdInput === null || $courseIdInput === '')
            ? null : (int) $courseIdInput;
        if ($courseId !== null) {
            $courseStatement = $pdo->prepare('SELECT id FROM courses WHERE id = :id LIMIT 1');
            $courseStatement->execute(['id' => $courseId]);
            if ($courseStatement->fetchColumn() === false) {
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Course uliyochagua haipo.',
                ], 422);
            }
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $statement = $pdo->prepare(
                'INSERT INTO users (role_id, course_id, full_name, email, phone, password_hash)
                 VALUES (:role_id, :course_id, :full_name, :email, :phone, :password_hash)'
            );

            $statement->execute([
                'role_id' => $roleId,
                'course_id' => $courseId,
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone !== '' ? $phone : null,
                'password_hash' => $passwordHash,
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                JsonResponse::send([
                    'success' => false,
                    'message' => 'Barua pepe hii tayari imesajiliwa.',
                ], 409);
            }

            error_log('Registration failed: ' . $exception->getMessage());
            JsonResponse::send([
                'success' => false,
                'message' => 'Usajili haujakamilika. Tafadhali jaribu tena.',
            ], 500);
        }

        JsonResponse::send([
            'success' => true,
            'message' => 'Usajili umepokelewa. Akaunti yako inasubiri kuidhinishwa.',
            'data' => [
                'user_id' => (int) $pdo->lastInsertId(),
                'account_status' => 'pending',
            ],
        ], 201);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function login(PDO $pdo, array $input): void
    {
        $emailInput = $input['email'] ?? null;
        $password = $input['password'] ?? null;

        if (!is_string($emailInput) || !is_string($password)) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Barua pepe au nenosiri si sahihi.',
            ], 401);
        }

        $email = strtolower(trim($emailInput));

        // Registration limits passwords to 72 bytes because the default
        // bcrypt hash truncates longer input. Enforce the same limit at login
        // so an appended suffix cannot be silently ignored by password_verify.
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || $password === '' || strlen($password) > 72) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Barua pepe au nenosiri si sahihi.',
            ], 401);
        }

        $statement = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.password_hash, u.account_status, r.name AS role
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Barua pepe au nenosiri si sahihi.',
            ], 401);
        }

        if ($user['account_status'] !== 'active') {
            $message = $user['account_status'] === 'pending'
                ? 'Akaunti yako inasubiri kuidhinishwa na msimamizi.'
                : 'Akaunti yako imesimamishwa. Wasiliana na msimamizi.';

            JsonResponse::send([
                'success' => false,
                'message' => $message,
            ], 403);
        }

        // Keep legacy Officer accounts working as Admin during migration.
        if ($user['role'] === 'officer') {
            $user['role'] = 'admin';
        }

        SessionManager::regenerate();
        $_SESSION['user_id'] = (int) $user['id'];

        unset($user['password_hash'], $user['account_status']);

        JsonResponse::send([
            'success' => true,
            'message' => 'Umeingia kwenye akaunti.',
            'data' => [
                'user' => $user,
                'csrf_token' => SessionManager::csrfToken(),
            ],
        ]);
    }

    public static function me(PDO $pdo): void
    {
        $userId = $_SESSION['user_id'] ?? null;

        if (!is_int($userId) || $userId < 1) {
            JsonResponse::send([
                'success' => false,
                'message' => 'Hujaingia kwenye akaunti.',
            ], 401);
        }

        $statement = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.account_status, r.name AS role
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();

        if (!$user || $user['account_status'] !== 'active') {
            SessionManager::clearAuthentication();

            JsonResponse::send([
                'success' => false,
                'message' => 'Akaunti haipatikani au haijaidhinishwa.',
            ], 401);
        }

        if ($user['role'] === 'officer') {
            $user['role'] = 'admin';
        }

        JsonResponse::send([
            'success' => true,
            'data' => ['user' => $user],
        ]);
    }

    public static function logout(): void
    {
        SessionManager::clearAuthentication();

        JsonResponse::send([
            'success' => true,
            'message' => 'Umetoka kwenye akaunti.',
            'data' => ['csrf_token' => SessionManager::csrfToken()],
        ]);
    }
}
