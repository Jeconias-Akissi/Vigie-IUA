<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Suivi d\'un signalement';
$metaDescription = 'Consultez l\'état d\'avancement de votre signalement sur Vigie IUA à l\'aide de votre numéro de suivi.';
$canonicalPath = '/suivi.php';

$refQuery = strtoupper(trim((string) ($_GET['ref'] ?? '')));
$tracking = null;
$searchPerformed = $refQuery !== '';

if ($searchPerformed) {
    try {
        $tracking = SignalementService::findPublicTracking($refQuery);
    } catch (Throwable $e) {
        error_log('[Vigie IUA Suivi] ' . $e->getMessage());
        $tracking = null;
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-4">
    <div class="col-lg-7">
        <div class="iua-card mb-4">
            <div class="iua-card-header">
                <h1 class="h5 fw-semibold text-iua-deep mb-1">Suivre l'état de mon signalement</h1>
                <p class="small text-muted mb-0">
                    Saisissez le numéro de suivi remis après l'envoi de votre signalement (ex. : VIG-20261217-A1B2C3).
                </p>
            </div>
            <div class="p-4">
                <form method="get" action="<?= e(app_url('/suivi.php')) ?>" class="row g-2 align-items-center">
                    <div class="col-sm-8">
                        <label for="ref" class="visually-hidden">Numéro de suivi</label>
                        <input
                            type="text"
                            class="form-control"
                            id="ref"
                            name="ref"
                            required
                            maxlength="24"
                            placeholder="VIG-AAAAMMJJ-XXXXXX"
                            value="<?= e($refQuery) ?>"
                        >
                    </div>
                    <div class="col-sm-4 d-grid">
                        <button type="submit" class="btn btn-iua-primary">Rechercher</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($searchPerformed): ?>
            <?php if ($tracking === null): ?>
                <div class="alert alert-warning border-0 shadow-sm">
                    Aucun signalement trouvé pour le numéro <strong><?= e($refQuery) ?></strong>. Vérifiez votre référence et réessayez.
                </div>
            <?php elseif (!empty($tracking['est_sensible'])): ?>
                <div class="iua-card p-4 text-center">
                    <div class="small text-muted mb-1">Numéro de suivi : <strong><?= e($tracking['reference']) ?></strong></div>
                    <div class="my-2">
                        <span class="badge text-bg-dark fs-6 px-4 py-2"><?= e($tracking['statut_public']) ?></span>
                    </div>
                    <p class="small text-muted mb-0 mt-2">
                        Par mesure de confidentialité, aucun détail supplémentaire n'est affiché pour ce signalement.
                    </p>
                </div>
            <?php else: ?>
                <div class="iua-card p-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 pb-2 border-bottom">
                        <div>
                            <div class="small text-muted">Numéro de suivi</div>
                            <strong class="fs-5 text-iua-deep"><?= e($tracking['reference']) ?></strong>
                        </div>
                        <span class="badge text-bg-<?= e($tracking['statut_couleur']) ?> fs-6 px-3 py-2">
                            <?= e($tracking['statut_libelle']) ?>
                        </span>
                    </div>

                    <dl class="row mb-0 small">
                        <dt class="col-sm-4 text-muted">Type de problème</dt>
                        <dd class="col-sm-8 fw-semibold"><?= e($tracking['type_label']) ?></dd>

                        <dt class="col-sm-4 text-muted">Localisation</dt>
                        <dd class="col-sm-8"><?= e($tracking['localisation']) ?></dd>

                        <dt class="col-sm-4 text-muted">Date d'envoi</dt>
                        <dd class="col-sm-8"><?= e($tracking['created_at']) ?></dd>

                        <?php if (!empty($tracking['resolu_le'])): ?>
                            <dt class="col-sm-4 text-muted">Date de résolution</dt>
                            <dd class="col-sm-8 text-success fw-semibold"><?= e($tracking['resolu_le']) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
