<?php
declare(strict_types=1);

namespace App\Security;

final class SessionManager
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_name('lost_found_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(): bool
    {
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';

        return is_string($provided)
            && is_string($expected)
            && $provided !== ''
            && $expected !== ''
            && hash_equals($expected, $provided);
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        self::csrfToken();
    }

    public static function clearAuthentication(): void
    {
        unset($_SESSION['user_id']);
        self::regenerate();
    }

    private static function isHttps(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));

        return ($https !== '' && $https !== 'off')
            || strtolower((string) getenv('APP_FORCE_SECURE_COOKIES')) === 'true';
    }
}
