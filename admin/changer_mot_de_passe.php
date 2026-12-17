<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole([], true);
$mustChange = (int) ($user['doit_changer_mdp'] ?? 0) === 1;

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $current = (string) ($_POST['mot_de_passe_actuel'] ?? '');
    $newPass = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
    $confirm = (string) ($_POST['confirmation_mot_de_passe'] ?? '');

    if ($current === '' || $newPass === '' || $confirm === '') {
        $error = 'Veuillez remplir tous les champs.';
    } elseif ($newPass !== $confirm) {
        $error = 'La confirmation ne correspond pas au nouveau mot de passe.';
    } else {
        try {
            Auth::changePassword((int) $user['id'], $current, $newPass);
            if ($mustChange) {
                header('Location: ' . Auth::homeUrlForRole((string) $user['role']));
                exit;
            }
            $success = 'Votre mot de passe a bien été mis à jour.';
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('[Vigie IUA Password] ' . $e->getMessage());
            $error = 'Impossible de modifier le mot de passe pour le moment.';
        }
    }
}

$pageTitle = 'Changer mon mot de passe';
$noIndexMeta = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="row justify-content-center py-4">
    <div class="col-md-7 col-lg-5">
        <div class="iua-card">
            <div class="iua-card-header">
                <h1 class="h5 fw-semibold text-iua-deep mb-1">Changement de mot de passe</h1>
                <p class="text-muted small mb-0">Compte : <strong><?= e($user['email']) ?></strong></p>
            </div>
            <div class="p-4">
                <?php if ($mustChange): ?>
                    <div class="alert alert-warning border-0">
                        Pour votre sécurité, vous devez remplacer votre mot de passe initial avant d'accéder à votre espace.
                    </div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger border-0"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($success !== null): ?>
                    <div class="alert alert-success border-0">
                        <?= e($success) ?>
                        <div class="mt-2">
                            <a href="<?= e(Auth::homeUrlForRole((string) $user['role'])) ?>" class="btn btn-sm btn-iua-primary">
                                Retour à mon espace
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(app_url('/admin/changer_mot_de_passe.php')) ?>" novalidate>
                    <?= Csrf::input() ?>

                    <div class="mb-3">
                        <label for="mot_de_passe_actuel" class="form-label fw-semibold text-iua-deep">Mot de passe actuel</label>
                        <input type="password" class="form-control" id="mot_de_passe_actuel" name="mot_de_passe_actuel" required>
                    </div>

                    <div class="mb-3">
                        <label for="nouveau_mot_de_passe" class="form-label fw-semibold text-iua-deep">Nouveau mot de passe</label>
                        <input type="password" class="form-control" id="nouveau_mot_de_passe" name="nouveau_mot_de_passe" minlength="8" required>
                        <div class="form-text">Minimum 8 caractères, différent du mot de passe actuel.</div>
                    </div>

                    <div class="mb-4">
                        <label for="confirmation_mot_de_passe" class="form-label fw-semibold text-iua-deep">Confirmer le nouveau mot de passe</label>
                        <input type="password" class="form-control" id="confirmation_mot_de_passe" name="confirmation_mot_de_passe" minlength="8" required>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-iua-primary btn-lg">Enregistrer le mot de passe</button>
                        <?php if (!$mustChange): ?>
                            <a href="<?= e(Auth::homeUrlForRole((string) $user['role'])) ?>" class="btn btn-outline-secondary">
                                Annuler
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
