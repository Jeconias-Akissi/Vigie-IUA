<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Vigie IUA — Signalement campus Corniche';
$rawTitle = true;
$metaDescription = 'Vigie IUA permet aux étudiants du campus de la Corniche (IUA) de signaler pannes et incidents et de suivre leur traitement.';
$canonicalPath = '/index.php';
$includeStructuredData = true;
$fullWidthLayout = true;

$formError = $_SESSION['form_error'] ?? null;
$old = $_SESSION['form_old'] ?? [];
unset($_SESSION['form_error'], $_SESSION['form_old']);

$selectedType = (string) ($old['type_probleme'] ?? '');
$oldLocalisation = (string) ($old['localisation'] ?? '');
$oldDescription = (string) ($old['description'] ?? '');
$oldContact = (string) ($old['contact_etudiant'] ?? '');

$groupedTypes = [];
foreach (PROBLEM_CATEGORIES as $catCode => $catLabel) {
    $groupedTypes[$catCode] = [
        'label' => $catLabel,
        'items' => [],
    ];
}
foreach (PROBLEM_TYPES as $code => $meta) {
    $catCode = (string) ($meta['categorie'] ?? 'divers');
    $groupedTypes[$catCode]['items'][$code] = $meta;
}

require_once __DIR__ . '/includes/header.php';
?>
<section class="iua-hero py-5">
    <div class="container py-2 position-relative">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="iua-hero-pill mb-3">Institut Universitaire d'Abidjan · Campus de la Corniche</span>
                <h1 class="display-6 fw-semibold mb-3">
                    Vigie IUA — Signaler une panne ou dégradation sur le campus
                </h1>
                <p class="lead mb-0 iua-hero-lead">
                    Vigie IUA est la plateforme ouverte à chaque étudiant du campus de la Corniche, sans création de compte, pour signaler rapidement tout incident matériel, sanitaire ou comportemental.
                </p>
            </div>
            <div class="col-lg-4 d-flex flex-column flex-sm-row flex-lg-column gap-2 align-items-lg-end">
                <a href="#formulaire-signalement" class="btn btn-light text-iua-deep fw-semibold btn-lg px-4 shadow-sm">
                    Déposer un signalement
                </a>
                <a href="<?= e(app_url('/suivi.php')) ?>" class="btn btn-outline-light px-4">
                    Suivre un signalement
                </a>
            </div>
        </div>
    </div>
</section>

<section id="formulaire-signalement" class="container py-5">
    <div class="row g-4 align-items-start">
        <div class="col-lg-8">
            <?php if ($formError !== null): ?>
                <div class="alert alert-danger shadow-sm border-0 mb-4" role="alert">
                    <strong>Signalement non transmis :</strong> <?= e((string) $formError) ?>
                </div>
            <?php endif; ?>

            <div class="iua-card">
                <div class="iua-card-header">
                    <h2 class="h5 fw-semibold text-iua-deep mb-1">Formulaire de signalement étudiant</h2>
                    <p class="small text-muted mb-0">Renseignez le type de problème, la localisation précise, une description et éventuellement une photo.</p>
                </div>
                <div class="p-4">
                    <form id="reportForm" action="<?= e(app_url('/signalement.php')) ?>" method="post" enctype="multipart/form-data">
                        <?= Csrf::input() ?>
                        <input type="hidden" name="form_loaded_at" value="<?= time() ?>">
                        <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_PHOTO_SIZE_BYTES ?>">

                        <div class="hp-field" aria-hidden="true">
                            <label for="website">Site web</label>
                            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label for="type_probleme" class="form-label fw-semibold text-iua-deep">
                                Type de problème <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="type_probleme" name="type_probleme" required>
                                <option value="">-- Sélectionnez le type de problème --</option>
                                <?php foreach ($groupedTypes as $group): ?>
                                    <?php if (!empty($group['items'])): ?>
                                        <optgroup label="<?= e($group['label']) ?>">
                                            <?php foreach ($group['items'] as $code => $meta): ?>
                                                <option value="<?= e($code) ?>" <?= $selectedType === $code ? 'selected' : '' ?>>
                                                    <?= e($meta['label']) ?><?= !empty($meta['sensible']) ? ' (Confidentiel)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="sensitiveNotice" class="alert alert-warning border-0 d-none" role="alert">
                            <strong>Signalement sensible et confidentiel :</strong>
                            Les signalements de <em>harcèlement</em> et de <em>mauvais comportements</em> sont transmis par e-mail à la directrice du département de la Corniche et restent strictement confidentiels.
                        </div>

                        <div class="mb-3">
                            <label for="localisation" class="form-label fw-semibold text-iua-deep">
                                Localisation (bâtiment et salle) <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="localisation"
                                name="localisation"
                                required
                                minlength="3"
                                maxlength="120"
                                placeholder="Ex. : Bâtiment B, Salle 204"
                                value="<?= e($oldLocalisation) ?>"
                            >
                            <div class="form-text">Indiquez obligatoirement le bâtiment et la salle ou la zone concernée.</div>
                            <div id="localisationClientError" class="text-danger small mt-1 d-none"></div>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label fw-semibold text-iua-deep">
                                Description détaillée <span class="text-danger">*</span>
                            </label>
                            <textarea
                                class="form-control"
                                id="description"
                                name="description"
                                rows="5"
                                required
                                minlength="15"
                                placeholder="Décrivez précisément la panne, la dégradation ou la situation constatée..."
                            ><?= e($oldDescription) ?></textarea>
                            <div class="form-text">
                                Minimum 15 caractères pour décrire clairement la situation.
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="photo" class="form-label fw-semibold text-iua-deep">
                                    Photo <span class="text-muted fw-normal">(facultative, max <?= e(MAX_PHOTO_SIZE_LABEL) ?>)</span>
                                </label>
                                <input
                                    type="file"
                                    class="form-control"
                                    id="photo"
                                    name="photo"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                >
                                <div class="form-text">Formats JPG, PNG ou WEBP, taille limitée à <?= e(MAX_PHOTO_SIZE_LABEL) ?>.</div>
                                <div id="photoClientError" class="text-danger small mt-1 d-none"></div>
                            </div>

                            <div class="col-md-6">
                                <label for="contact_etudiant" class="form-label fw-semibold text-iua-deep">
                                    Contact <span class="text-muted fw-normal">(facultatif)</span>
                                </label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="contact_etudiant"
                                    name="contact_etudiant"
                                    maxlength="150"
                                    placeholder="E-mail ou numéro de téléphone"
                                    value="<?= e($oldContact) ?>"
                                >
                                <div class="form-text">Facultatif — uniquement si vous acceptez d'être recontacté.</div>
                            </div>
                        </div>

                        <div class="d-grid d-sm-flex justify-content-sm-end">
                            <button type="submit" class="btn btn-iua-primary btn-lg px-4">
                                Envoyer le signalement
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4 d-grid gap-3">
            <div class="iua-card p-4">
                <h3 class="h6 fw-semibold text-iua-deep mb-3">Parcours d'un signalement</h3>
                <div class="d-grid gap-3 small">
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">1</span>
                        <div>
                            <strong class="d-block text-iua-deep">Je signale</strong>
                            Décrivez le problème rencontré en précisant le bâtiment et la salle, sans créer de compte.
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">2</span>
                        <div>
                            <strong class="d-block text-iua-deep">Mon signalement est traité</strong>
                            L'administration du campus examine votre demande et coordonne l'intervention nécessaire.
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">3</span>
                        <div>
                            <strong class="d-block text-iua-deep">Je suis informé</strong>
                            Utilisez votre numéro de suivi sur la page dédiée pour suivre l'avancement jusqu'à la résolution.
                        </div>
                    </div>
                </div>
                <div class="mt-3 pt-3 border-top">
                    <a href="<?= e(app_url('/suivi.php')) ?>" class="btn btn-outline-primary btn-sm w-100">
                        Consulter un numéro de suivi
                    </a>
                </div>
            </div>

            <div class="iua-card p-4 vigie-card-sensitive-accent">
                <h3 class="h6 fw-semibold text-iua-deep mb-2">Protection des cas sensibles</h3>
                <p class="small mb-0">
                    Les signalements de <strong>harcèlement</strong> et de <strong>mauvais comportements</strong> sont transmis directement par e-mail à la directrice du département de la Corniche et restent strictement confidentiels.
                </p>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
