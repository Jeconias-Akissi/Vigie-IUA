<?php
declare(strict_types=1);

final class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');

        session_name('VIGIE_IUA_SESSID');
        $cookiePath = app_base_url() ?: '/';
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $cookiePath,
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            session_set_cookie_params(0, $cookiePath . '; samesite=Lax', '', $isHttps, true);
        }

        session_start();
    }

    public static function login(string $email, string $password): ?array
    {
        self::startSession();

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, nom_complet, email, mot_de_passe_hash, role, telephone, actif
             FROM utilisateurs
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => mb_strtolower(trim($email))]);
        $user = $stmt->fetch();

        if (!$user || (int) $user['actif'] !== 1) {
            return null;
        }

        if (!password_verify($password, (string) $user['mot_de_passe_hash'])) {
            return null;
        }

        if ((string) $user['role'] === 'vacataire') {
            throw new DomainException("Accès non autorisé — l'espace vacataire a été supprimé.");
        }

        if (password_needs_rehash((string) $user['mot_de_passe_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash WHERE id = :id');
            $upd->execute([':hash' => $newHash, ':id' => $user['id']]);
        }

        if (!headers_sent()) {
            session_regenerate_id(true);
        }
        unset($_SESSION['csrf_token']);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_role'] = (string) $user['role'];

        return self::user();
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
    }

    public static function user(): ?array
    {
        self::startSession();

        $userId = $_SESSION['user_id'] ?? null;
        if (!is_int($userId) && !ctype_digit((string) $userId)) {
            return null;
        }

        static $cached = null;
        static $cachedUserId = null;

        if ($cached !== null && $cachedUserId === (int) $userId) {
            return $cached;
        }

        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'SELECT id, nom_complet, email, role, telephone, actif, created_at
                 FROM utilisateurs
                 WHERE id = :id AND actif = 1
                 LIMIT 1'
            );
            $stmt->execute([':id' => (int) $userId]);
            $user = $stmt->fetch();
        } catch (Throwable $e) {
            error_log('[Vigie IUA Auth] ' . $e->getMessage());
            return null;
        }

        if (!$user) {
            self::logout();
            return null;
        }

        $cached = $user;
        $cachedUserId = (int) $userId;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireRole(array $allowedRoles = []): array
    {
        $user = self::user();
        if ($user === null) {
            header('Location: ' . app_url('/admin/login.php'));
            exit;
        }

        if ($user['role'] === 'vacataire') {
            self::renderForbiddenPage(
                $user,
                "Accès non autorisé — l'espace vacataire a été supprimé.",
                true
            );
        }

        $effectiveAllowed = array_values(array_diff($allowedRoles, ['vacataire']));
        if ($allowedRoles !== [] && !in_array($user['role'], $effectiveAllowed, true)) {
            $roleLabel = ROLE_LABELS[$user['role']] ?? $user['role'];
            self::renderForbiddenPage(
                $user,
                'Votre rôle (<strong>' . e($roleLabel) . '</strong>) n\'a pas accès à cette page.',
                false
            );
        }

        return $user;
    }

    private static function renderForbiddenPage(array $user, string $messageHtml, bool $showLogout): void
    {
        http_response_code(403);
        $home = self::homeUrlForRole((string) $user['role']);
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Accès refusé — Vigie IUA</title>';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
        echo '<link rel="stylesheet" href="' . e(app_url('/vendor/bootstrap/css/bootstrap.min.css')) . '">';
        echo '<link rel="stylesheet" href="' . e(app_url('/css/style.css')) . '">';
        echo '</head><body class="bg-light d-flex align-items-center justify-content-center min-vh-100">';
        echo '<div class="card shadow-sm p-4 text-center vigie-error-card">';
        echo '<h1 class="h4 text-danger mb-3">403 — Accès refusé</h1>';
        echo '<p class="text-muted">' . $messageHtml . '</p>';
        if ($showLogout) {
            echo '<form method="post" action="' . e(app_url('/admin/logout.php')) . '" class="mt-2">';
            echo Csrf::input();
            echo '<button type="submit" class="btn btn-iua-navy">Se déconnecter</button>';
            echo '</form>';
        } else {
            echo '<a class="btn btn-iua-primary mt-2" href="' . e($home) . '">Retour à mon espace</a>';
        }
        echo '</div></body></html>';
        exit;
    }

    public static function homeUrlForRole(string $role): string
    {
        switch ($role) {
            case 'admin':
                return app_url('/admin/comptes.php');
            case 'direction':
                return app_url('/admin/direction.php');
            case 'directrice_corniche':
                return app_url('/admin/directrice.php');
            case 'surveillant_general':
                return app_url('/admin/surveillant.php');
            case 'vacataire':
                return app_url('/admin/index.php');
            default:
                return app_url('/index.php');
        }
    }
}
