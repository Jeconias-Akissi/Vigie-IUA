<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::user();
if ($user === null) {
    header('Location: ' . app_url('/admin/login.php'));
    exit;
}

if ($user['role'] === 'vacataire') {
    http_response_code(403);
    $pageTitle = 'Accès non autorisé';
    require_once dirname(__DIR__) . '/includes/header.php';
    ?>
    <div class="row justify-content-center py-4">
        <div class="col-md-7 col-lg-6">
            <div class="iua-card p-4 text-center">
                <h1 class="h4 text-danger fw-semibold mb-3">Accès non autorisé — l'espace vacataire a été supprimé</h1>
                <p class="text-muted mb-4">
                    Les comptes vacataires ne disposent plus d'un espace de connexion dédié. Les interventions sont suivies directement par le surveillant général.
                </p>
                <form method="post" action="<?= e(app_url('/admin/logout.php')) ?>">
                    <?= Csrf::input() ?>
                    <button type="submit" class="btn btn-iua-navy px-4">Se déconnecter</button>
                </form>
            </div>
        </div>
    </div>
    <?php
    require_once dirname(__DIR__) . '/includes/footer.php';
    exit;
}

header('Location: ' . Auth::homeUrlForRole((string) $user['role']));
exit;
