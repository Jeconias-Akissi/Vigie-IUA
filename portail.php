<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$expectedSlug = secret_login_slug();
$providedSlug = (string) ($_GET['gate'] ?? '');
$requestPath = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '';
$expectedPath = rtrim(app_url('/' . $expectedSlug), '/');

if ($expectedSlug === ''
    || $providedSlug === ''
    || !hash_equals($expectedSlug, $providedSlug)
    || rtrim($requestPath, '/') !== $expectedPath) {
    Auth::renderNotFound();
}

header('X-Robots-Tag: noindex, nofollow');

$existingUser = Auth::user();
if ($existingUser !== null) {
    $target = (int) ($existingUser['doit_changer_mdp'] ?? 0) === 1
        ? app_url('/admin/changer_mot_de_passe.php')
        : Auth::homeUrlForRole((string) $existingUser['role']);
    header('Location: ' . $target);
    exit;
}

$error = null;
$info = isset($_GET['logged_out']) ? 'Vous avez été déconnecté.' : null;
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($emailValue === '' || $password === '') {
        $error = 'Veuillez saisir votre adresse e-mail et votre mot de passe.';
    } else {
        try {
            $result = Auth::attemptLogin($emailValue, $password);
            $user = $result['user'];
            if ($user !== null) {
                $target = (int) ($user['doit_changer_mdp'] ?? 0) === 1
                    ? app_url('/admin/changer_mot_de_passe.php')
                    : Auth::homeUrlForRole((string) $user['role']);
                header('Location: ' . $target);
                exit;
            }
            $error = $result['error'] ?? 'Identifiants invalides ou compte désactivé.';
        } catch (Throwable $e) {
            error_log('[Vigie IUA Portail] ' . $e->getMessage());
            $error = 'Service d\'authentification temporairement indisponible.';
        }
    }
}

$pageTitle = 'Connexion Personnel';
$noIndexMeta = true;
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-4">
    <div class="col-md-6 col-lg-5">
        <div class="iua-card">
            <div class="iua-card-header">
                <h1 class="h5 fw-semibold text-iua-deep mb-1">Connexion — Espace Personnel</h1>
                <p class="text-muted small mb-0">
                    Accès réservé (Direction IUA, Directrice de la Corniche, Surveillant général, Administrateur).
                </p>
            </div>
            <div class="p-4">
                <?php if ($info !== null): ?>
                    <div class="alert alert-info border-0" role="status"><?= e($info) ?></div>
                <?php endif; ?>
                <?php if ($error !== null): ?>
                    <div class="alert alert-danger border-0" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= e(secret_login_url()) ?>" novalidate>
                    <?= Csrf::input() ?>

                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold text-iua-deep">Adresse e-mail</label>
                        <input
                            type="email"
                            class="form-control"
                            id="email"
                            name="email"
                            required
                            autofocus
                            value="<?= e($emailValue) ?>"
                            placeholder="nom@vigie-iua.ci"
                        >
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label fw-semibold text-iua-deep">Mot de passe</label>
                        <input
                            type="password"
                            class="form-control"
                            id="password"
                            name="password"
                            required
                            placeholder="••••••••"
                        >
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-iua-primary btn-lg">Se connecter</button>
                    </div>
                </form>

                <p class="small text-muted text-center mt-3 mb-0">
                    Accès privé : seul l'administrateur peut créer un compte ou réinitialiser un mot de passe.
                </p>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
