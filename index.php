<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Signaler un problème — Campus de la Corniche';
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
                <p class="lead text-white-50 mb-4 iua-hero-lead">
                    Plateforme ouverte à chaque étudiant, sans création de compte, pour améliorer la qualité de vie et la sécurité sur le campus de la Corniche.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <span class="iua-feature-chip">Dépôt libre sans compte</span>
                    <span class="iua-feature-chip">Contrôle préalable de sérieux</span>
                    <span class="iua-feature-chip">Routage intelligent à deux voies</span>
                    <span class="iua-feature-chip">Confidentialité renforcée pour les cas sensibles</span>
                </div>
            </div>
            <div class="col-lg-4 text-lg-end">
                <a href="#formulaire-signalement" class="btn btn-iua-primary btn-lg px-4 py-3 shadow">
                    Déposer un signalement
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
                    <h2 class="h5 fw-semibold text-iua-navy mb-1">Formulaire de signalement étudiant</h2>
                    <p class="small text-muted mb-0">Renseignez le type de problème constaté, une description précise et, si besoin, une photo.</p>
                </div>
                <div class="p-4">
                    <form action="<?= e(app_url('/signalement.php')) ?>" method="post" enctype="multipart/form-data" novalidate>
                        <?= Csrf::input() ?>
                        <input type="hidden" name="form_loaded_at" value="<?= time() ?>">
                        <input type="hidden" name="MAX_FILE_SIZE" value="<?= MAX_PHOTO_SIZE_BYTES ?>">

                        <div class="hp-field" aria-hidden="true">
                            <label for="website">Site web</label>
                            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label for="type_probleme" class="form-label fw-semibold text-iua-navy">
                                Type de problème <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="type_probleme" name="type_probleme" required>
                                <option value="">-- Sélectionnez le type de problème --</option>
                                <?php foreach ($groupedTypes as $group): ?>
                                    <?php if (!empty($group['items'])): ?>
                                        <optgroup label="<?= e($group['label']) ?>">
                                            <?php foreach ($group['items'] as $code => $meta): ?>
                                                <option value="<?= e($code) ?>" <?= $selectedType === $code ? 'selected' : '' ?>>
                                                    <?= e($meta['label']) ?><?= !empty($meta['sensible']) ? ' (Confidentiel — Direction uniquement)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="sensitiveNotice" class="alert alert-warning border-0 d-none" role="alert">
                            <strong>Signalement sensible et confidentiel :</strong>
                            Les signalements de <em>harcèlement</em> et de <em>mauvais comportements</em> ne sont visibles que par la direction,
                            sont envoyés par e-mail à la directrice du département de la Corniche, et ne peuvent plus être modifiés après envoi.
                        </div>

                        <div class="mb-3">
                            <label for="localisation" class="form-label fw-semibold text-iua-navy">
                                Localisation sur le campus <span class="text-muted fw-normal">(facultatif)</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="localisation"
                                name="localisation"
                                maxlength="120"
                                placeholder="Ex. : Bâtiment B, Salle 204, Toilettes RDC..."
                                value="<?= e($oldLocalisation) ?>"
                            >
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label fw-semibold text-iua-navy">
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
                                Minimum 15 caractères. Un contrôle vérifie les signalements avant leur transmission.
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="photo" class="form-label fw-semibold text-iua-navy">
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
                                <label for="contact_etudiant" class="form-label fw-semibold text-iua-navy">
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
                <h3 class="h6 fw-semibold text-iua-navy mb-3">Parcours d'un signalement</h3>
                <div class="d-grid gap-3 small">
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">1</span>
                        <div>
                            <strong class="d-block text-iua-navy">Dépôt sans compte</strong>
                            L'étudiant sélectionne le problème, décrit la situation et joint éventuellement une photo.
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">2</span>
                        <div>
                            <strong class="d-block text-iua-navy">Filtrage &amp; routage à deux voies</strong>
                            Les demandes non sérieuses sont bloquées. Les problèmes courants (câble HDMI, télécommande, salle non nettoyée) partent directement au surveillant général, sauf urgence critique promue à la direction.
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">3</span>
                        <div>
                            <strong class="d-block text-iua-navy">Validation Direction</strong>
                            La direction approuve les signalements nécessitant son accord et notifie le surveillant général.
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-start">
                        <span class="iua-step-num">4</span>
                        <div>
                            <strong class="d-block text-iua-navy">Intervention &amp; suivi</strong>
                            Le surveillant général confie la tâche à un vacataire et suit l'avancement jusqu'à résolution.
                        </div>
                    </div>
                </div>
            </div>

            <div class="iua-card p-4 vigie-card-sensitive-accent">
                <h3 class="h6 fw-semibold text-iua-navy mb-2">Protection des cas sensibles</h3>
                <p class="small mb-0">
                    Les signalements de <strong>harcèlement</strong> et de <strong>mauvais comportements</strong> sont transmis par e-mail à la directrice du département de la Corniche, visibles uniquement par la direction et verrouillés contre toute modification.
                </p>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
