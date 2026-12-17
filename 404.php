<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

http_response_code(404);
header('X-Robots-Tag: noindex, nofollow');

$pageTitle = 'Page introuvable';
$noIndexMeta = true;
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-5">
    <div class="col-md-7 col-lg-6">
        <div class="iua-card text-center p-5">
            <div class="display-5 fw-bold text-iua-blue mb-2">404</div>
            <h1 class="h4 fw-semibold text-iua-deep mb-3">Page introuvable</h1>
            <p class="text-muted mb-4">
                La page demandée n'existe pas ou n'est plus disponible sur Vigie IUA.
            </p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <a href="<?= e(app_url('/index.php')) ?>" class="btn btn-iua-primary">Déposer un signalement</a>
                <a href="<?= e(app_url('/suivi.php')) ?>" class="btn btn-outline-primary">Suivre un signalement</a>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
