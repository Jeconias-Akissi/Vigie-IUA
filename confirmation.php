<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$confirmation = $_SESSION['confirmation'] ?? null;
if (!is_array($confirmation)) {
    header('Location: ' . app_url('/index.php'));
    exit;
}
unset($_SESSION['confirmation']);

$reference = (string) ($confirmation['reference'] ?? '');
$pageTitle = 'Signalement envoyé';
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-4">
    <div class="col-lg-7">
        <div class="iua-card text-center p-4 p-md-5">
            <div class="mb-3">
                <span class="badge rounded-pill text-bg-success px-3 py-2 fs-6">Signalement transmis</span>
            </div>
            <h1 class="h4 fw-semibold text-iua-deep mb-3">
                <?= e((string) ($confirmation['message'] ?? "Merci d'avoir contacté Vigie. Votre signalement a bien été envoyé à la direction pour approbation.")) ?>
            </h1>

            <?php if ($reference !== ''): ?>
                <div class="vigie-report-box p-3 mb-4">
                    <div class="small text-muted mb-1">Votre numéro de suivi (à conserver) :</div>
                    <div class="fs-4 fw-bold text-iua-deep"><?= e($reference) ?></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($confirmation['sensible'])): ?>
                <div class="alert alert-light border text-start small mb-4">
                    Ce signalement confidentiel a été transmis par e-mail à la directrice du département de la Corniche.
                    Sur la page de suivi, seul le statut « Reçu » sera affiché afin de préserver votre confidentialité.
                </div>
            <?php elseif (($confirmation['circuit'] ?? 'direction') === 'sg'): ?>
                <div class="alert alert-info border-0 text-start small mb-4">
                    Ce signalement a été transmis directement au surveillant général pour prise en charge rapide.
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-center flex-wrap gap-2">
                <?php if ($reference !== ''): ?>
                    <a href="<?= e(app_url('/suivi.php?ref=' . urlencode($reference))) ?>" class="btn btn-iua-primary px-4">
                        Suivre mon signalement
                    </a>
                <?php endif; ?>
                <a href="<?= e(app_url('/index.php')) ?>" class="btn btn-outline-secondary px-4">
                    Déposer un autre signalement
                </a>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
