<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$confirmation = $_SESSION['confirmation'] ?? null;
if (!is_array($confirmation)) {
    header('Location: ' . app_url('/index.php'));
    exit;
}
unset($_SESSION['confirmation']);

$pageTitle = 'Signalement envoyé';
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-4">
    <div class="col-lg-7">
        <div class="iua-card text-center p-4 p-md-5">
            <div class="mb-3">
                <span class="badge rounded-pill text-bg-success px-3 py-2 fs-6">Signalement transmis</span>
            </div>
            <h1 class="h4 fw-semibold text-iua-navy mb-3">
                <?= e((string) ($confirmation['message'] ?? "Merci d'avoir contacté Vigie. Votre signalement a bien été envoyé à la direction pour approbation.")) ?>
            </h1>

            <?php if (!empty($confirmation['reference'])): ?>
                <p class="text-muted mb-3">
                    Référence attribuée :
                    <span class="badge text-bg-primary fs-6"><?= e((string) $confirmation['reference']) ?></span>
                </p>
            <?php endif; ?>

            <?php if (!empty($confirmation['sensible'])): ?>
                <div class="alert alert-light border text-start small mb-4">
                    Ce signalement confidentiel a été transmis par e-mail à la directrice du département de la Corniche.
                    Il n'est visible que par la direction et ne peut plus être modifié.
                </div>
            <?php elseif (($confirmation['circuit'] ?? 'direction') === 'sg'): ?>
                <div class="alert alert-info border-0 text-start small mb-4">
                    Ce signalement réglable rapidement a été transmis directement au surveillant général pour prise en charge immédiate.
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-center gap-2">
                <a href="<?= e(app_url('/index.php')) ?>" class="btn btn-iua-primary px-4">
                    Déposer un autre signalement
                </a>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
