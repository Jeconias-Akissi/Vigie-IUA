<?php
declare(strict_types=1);

final class Csrf
{
    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Auth::startSession();
        }

        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function input(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $submittedToken): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Auth::startSession();
        }

        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (!is_string($sessionToken) || $sessionToken === '' || !is_string($submittedToken)) {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }

    public static function requireValid(): void
    {
        $token = $_POST['csrf_token'] ?? null;
        if (!self::verify(is_string($token) ? $token : null)) {
            http_response_code(403);
            exit('La session du formulaire a expiré. Rechargez la page et réessayez.');
        }
    }
}
