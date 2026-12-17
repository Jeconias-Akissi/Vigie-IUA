<?php
declare(strict_types=1);

final class Auth
{
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOCKOUT_MINUTES = 15;
    private const LOG_RETENTION_MONTHS = 6;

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

    public static function getClientIp(): string
    {
        $candidates = [];
        $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded !== '') {
            foreach (explode(',', $forwarded) as $part) {
                $candidates[] = trim($part);
            }
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = trim((string) $_SERVER['REMOTE_ADDR']);
        }

        foreach ($candidates as $ip) {
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return substr($ip, 0, 45);
            }
        }

        return '0.0.0.0';
    }

    public static function purgeOldLoginLogs(?PDO $pdo = null): void
    {
        try {
            $conn = $pdo ?? Database::getConnection();
            $stmt = $conn->prepare(
                'DELETE FROM journal_connexions WHERE created_at < DATE_SUB(NOW(), INTERVAL :months MONTH)'
            );
            $stmt->execute([':months' => self::LOG_RETENTION_MONTHS]);
        } catch (Throwable $e) {
            error_log('[Vigie IUA Purge Login Logs] ' . $e->getMessage());
        }
    }

    private static function recordLoginAttempt(
        PDO $pdo,
        string $compte,
        ?int $userId,
        string $ip,
        bool $success,
        string $motif
    ): void {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO journal_connexions (compte, utilisateur_id, adresse_ip, reussite, motif)
                 VALUES (:compte, :uid, :ip, :reussite, :motif)'
            );
            $stmt->execute([
                ':compte' => mb_substr($compte !== '' ? $compte : '(vide)', 0, 180),
                ':uid' => $userId,
                ':ip' => substr($ip, 0, 45),
                ':reussite' => $success ? 1 : 0,
                ':motif' => mb_substr($motif, 0, 120),
            ]);
        } catch (Throwable $e) {
            error_log('[Vigie IUA Login Log] ' . $e->getMessage());
        }
    }

    private static function getLockoutRemainingSeconds(PDO $pdo, string $email, string $ip): int
    {
        $maxRemaining = 0;

        try {
            if ($email !== '') {
                $lastSuccessStmt = $pdo->prepare(
                    'SELECT MAX(created_at)
                     FROM journal_connexions
                     WHERE compte = :compte
                       AND reussite = 1
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
                );
                $lastSuccessStmt->execute([':compte' => $email]);
                $lastSuccess = $lastSuccessStmt->fetchColumn();

                $hasLastSuccess = is_string($lastSuccess) && $lastSuccess !== '';
                if ($hasLastSuccess) {
                    $acctStmt = $pdo->prepare(
                        "SELECT COUNT(*) AS cnt,
                                TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MAX(created_at), INTERVAL 15 MINUTE)) AS rem
                         FROM journal_connexions
                         WHERE compte = :compte
                           AND reussite = 0
                           AND COALESCE(motif, '') <> 'Bloqué (verrouillage 15 min)'
                           AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                           AND created_at > CAST(:last_success AS DATETIME)"
                    );
                    $acctStmt->execute([
                        ':compte' => $email,
                        ':last_success' => $lastSuccess,
                    ]);
                } else {
                    $acctStmt = $pdo->prepare(
                        "SELECT COUNT(*) AS cnt,
                                TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MAX(created_at), INTERVAL 15 MINUTE)) AS rem
                         FROM journal_connexions
                         WHERE compte = :compte
                           AND reussite = 0
                           AND COALESCE(motif, '') <> 'Bloqué (verrouillage 15 min)'
                           AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
                    );
                    $acctStmt->execute([':compte' => $email]);
                }
                $acctRow = $acctStmt->fetch();
                if ($acctRow && (int) ($acctRow['cnt'] ?? 0) >= self::MAX_LOGIN_ATTEMPTS) {
                    $rem = (int) ($acctRow['rem'] ?? 0);
                    if ($rem > $maxRemaining) {
                        $maxRemaining = $rem;
                    }
                }
            }

            $ipStmt = $pdo->prepare(
                "SELECT COUNT(*) AS cnt,
                        TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MAX(created_at), INTERVAL 15 MINUTE)) AS rem
                 FROM journal_connexions
                 WHERE adresse_ip = :ip
                   AND reussite = 0
                   AND COALESCE(motif, '') <> 'Bloqué (verrouillage 15 min)'
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
            );
            $ipStmt->execute([':ip' => $ip]);
            $ipRow = $ipStmt->fetch();
            if ($ipRow && (int) ($ipRow['cnt'] ?? 0) >= self::MAX_LOGIN_ATTEMPTS) {
                $rem = (int) ($ipRow['rem'] ?? 0);
                if ($rem > $maxRemaining) {
                    $maxRemaining = $rem;
                }
            }
        } catch (Throwable $e) {
            error_log('[Vigie IUA Lockout Check] ' . $e->getMessage());
        }

        return max(0, $maxRemaining);
    }

    public static function attemptLogin(string $email, string $password): array
    {
        self::startSession();

        $normalizedEmail = mb_strtolower(trim($email));
        $ip = self::getClientIp();
        $pdo = Database::getConnection();

        self::purgeOldLoginLogs($pdo);

        $lockedSeconds = self::getLockoutRemainingSeconds($pdo, $normalizedEmail, $ip);
        if ($lockedSeconds > 0) {
            self::recordLoginAttempt($pdo, $normalizedEmail, null, $ip, false, 'Bloqué (verrouillage 15 min)');
            $minutes = (int) max(1, ceil($lockedSeconds / 60));
            return [
                'user' => null,
                'error' => sprintf(
                    'Trop de tentatives échouées. Connexion bloquée pendant %d minute%s.',
                    $minutes,
                    $minutes > 1 ? 's' : ''
                ),
            ];
        }

        $stmt = $pdo->prepare(
            'SELECT id, nom_complet, email, mot_de_passe_hash, role, telephone, actif, doit_changer_mdp
             FROM utilisateurs
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $normalizedEmail]);
        $user = $stmt->fetch();

        if (!$user) {
            self::recordLoginAttempt($pdo, $normalizedEmail, null, $ip, false, 'Compte inconnu');
            $nowLocked = self::getLockoutRemainingSeconds($pdo, $normalizedEmail, $ip);
            return [
                'user' => null,
                'error' => $nowLocked > 0
                    ? 'Identifiants invalides. Connexion bloquée pendant ' . self::LOCKOUT_MINUTES . ' minutes suite à 5 tentatives échouées.'
                    : 'Identifiants invalides ou compte désactivé.',
            ];
        }

        if ((int) $user['actif'] !== 1) {
            self::recordLoginAttempt($pdo, $normalizedEmail, (int) $user['id'], $ip, false, 'Compte désactivé');
            $nowLocked = self::getLockoutRemainingSeconds($pdo, $normalizedEmail, $ip);
            return [
                'user' => null,
                'error' => $nowLocked > 0
                    ? 'Identifiants invalides. Connexion bloquée pendant ' . self::LOCKOUT_MINUTES . ' minutes suite à 5 tentatives échouées.'
                    : 'Identifiants invalides ou compte désactivé.',
            ];
        }

        if (!password_verify($password, (string) $user['mot_de_passe_hash'])) {
            self::recordLoginAttempt($pdo, $normalizedEmail, (int) $user['id'], $ip, false, 'Mot de passe invalide');
            $nowLocked = self::getLockoutRemainingSeconds($pdo, $normalizedEmail, $ip);
            return [
                'user' => null,
                'error' => $nowLocked > 0
                    ? 'Identifiants invalides. Connexion bloquée pendant ' . self::LOCKOUT_MINUTES . ' minutes suite à 5 tentatives échouées.'
                    : 'Identifiants invalides ou compte désactivé.',
            ];
        }

        if (!array_key_exists((string) $user['role'], ROLE_LABELS)) {
            self::recordLoginAttempt($pdo, $normalizedEmail, (int) $user['id'], $ip, false, 'Rôle non autorisé');
            return [
                'user' => null,
                'error' => 'Identifiants invalides ou compte désactivé.',
            ];
        }

        if (password_needs_rehash((string) $user['mot_de_passe_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash WHERE id = :id');
            $upd->execute([':hash' => $newHash, ':id' => $user['id']]);
        }

        self::recordLoginAttempt($pdo, $normalizedEmail, (int) $user['id'], $ip, true, 'Connexion réussie');

        if (!headers_sent()) {
            session_regenerate_id(true);
        }
        unset($_SESSION['csrf_token']);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_role'] = (string) $user['role'];

        return [
            'user' => self::user(),
            'error' => null,
        ];
    }

    public static function login(string $email, string $password): ?array
    {
        $result = self::attemptLogin($email, $password);
        return $result['user'];
    }

    public static function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        if (mb_strlen($newPassword) < 8) {
            throw new InvalidArgumentException('Le nouveau mot de passe doit contenir au moins 8 caractères.');
        }

        if ($currentPassword === $newPassword) {
            throw new InvalidArgumentException('Le nouveau mot de passe doit être différent du mot de passe actuel.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT mot_de_passe_hash FROM utilisateurs WHERE id = :id AND actif = 1 LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $hash = $stmt->fetchColumn();

        if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
            throw new InvalidArgumentException('Le mot de passe actuel est incorrect.');
        }

        $upd = $pdo->prepare(
            'UPDATE utilisateurs SET mot_de_passe_hash = :hash, doit_changer_mdp = 0 WHERE id = :id'
        );
        $upd->execute([
            ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':id' => $userId,
        ]);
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
                'SELECT id, nom_complet, email, role, telephone, actif, doit_changer_mdp, created_at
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

        if (!$user || !array_key_exists((string) $user['role'], ROLE_LABELS)) {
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

    public static function renderNotFound(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        require ROOT_PATH . DIRECTORY_SEPARATOR . '404.php';
        exit;
    }

    public static function requireRole(array $allowedRoles = [], bool $allowPasswordChangePending = false): array
    {
        $user = self::user();
        if ($user === null) {
            self::renderNotFound();
        }

        if (!$allowPasswordChangePending && (int) ($user['doit_changer_mdp'] ?? 0) === 1) {
            header('Location: ' . app_url('/admin/changer_mot_de_passe.php'));
            exit;
        }

        if ($allowedRoles !== [] && !in_array($user['role'], $allowedRoles, true)) {
            $roleLabel = ROLE_LABELS[$user['role']] ?? $user['role'];
            self::renderForbiddenPage(
                $user,
                'Votre rôle (<strong>' . e($roleLabel) . '</strong>) n\'a pas accès à cette page.'
            );
        }

        return $user;
    }

    private static function renderForbiddenPage(array $user, string $messageHtml): void
    {
        http_response_code(403);
        $home = self::homeUrlForRole((string) $user['role']);
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Accès refusé — Vigie IUA</title>';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
        echo '<link rel="stylesheet" href="' . e(app_url('/vendor/bootstrap/css/bootstrap.min.css')) . '">';
        echo '<link rel="stylesheet" href="' . e(app_url('/css/style.css')) . '">';
        echo '</head><body class="bg-white d-flex align-items-center justify-content-center min-vh-100">';
        echo '<div class="card shadow-sm p-4 text-center vigie-error-card">';
        echo '<h1 class="h4 text-danger mb-3">403 — Accès refusé</h1>';
        echo '<p class="text-muted">' . $messageHtml . '</p>';
        echo '<a class="btn btn-iua-primary mt-2" href="' . e($home) . '">Retour à mon espace</a>';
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
            default:
                return app_url('/index.php');
        }
    }
}
