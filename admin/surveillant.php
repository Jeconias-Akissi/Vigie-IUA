<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['surveillant_general']);
$pdo = Database::getConnection();

$flashSuccess = $_SESSION['sg_success'] ?? null;
$flashError = $_SESSION['sg_error'] ?? null;
unset($_SESSION['sg_success'], $_SESSION['sg_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $signalementId = (int) ($_POST['signalement_id'] ?? 0);
    $nouveauStatut = (string) ($_POST['nouveau_statut'] ?? '');
    $note = (string) ($_POST['note_intervention'] ?? '');

    try {
        SignalementService::updateProgress($signalementId, $nouveauStatut, $user, $note);
        $_SESSION['sg_success'] = 'Le statut du signalement a bien été mis à jour.';
    } catch (PDOException $e) {
        error_log('[Vigie IUA SG] ' . $e->getMessage());
        $_SESSION['sg_error'] = 'Opération impossible pour le moment.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $_SESSION['sg_error'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Vigie IUA SG] ' . $e->getMessage());
        $_SESSION['sg_error'] = 'Une erreur technique est survenue.';
    }

    $redirectFiltre = (string) ($_POST['filtre_retour'] ?? 'tous');
    header('Location: ' . app_url('/admin/surveillant.php?statut=' . urlencode($redirectFiltre)));
    exit;
}

$filtre = (string) ($_GET['statut'] ?? 'tous');
$allowedFiltres = ['tous', 'transmis_sg', 'approuve', 'bien_recu', 'en_cours', 'resolu', 'non_resolu'];
if (!in_array($filtre, $allowedFiltres, true)) {
    $filtre = 'tous';
}

$sql = "SELECT s.id, s.reference, s.type_probleme, s.localisation, s.description, s.photo_path, s.photo_mime,
               s.motif_decision, s.note_intervention, s.valide_par, s.valide_le, s.resolu_le, s.created_at,
               st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur
        FROM signalements s
        INNER JOIN statuts st ON st.id = s.statut_id
        WHERE s.est_sensible = 0
          AND st.code IN ('transmis_sg', 'approuve', 'bien_recu', 'en_cours', 'resolu', 'non_resolu')";

$params = [];
if ($filtre !== 'tous') {
    $sql .= ' AND st.code = :filtre';
    $params[':filtre'] = $filtre;
}
$sql .= ' ORDER BY FIELD(st.code, \'transmis_sg\', \'approuve\', \'bien_recu\', \'en_cours\', \'non_resolu\', \'resolu\'), s.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$demandes = $stmt->fetchAll();

$countsRow = $pdo->query(
    "SELECT
        SUM(CASE WHEN st.code = 'transmis_sg' THEN 1 ELSE 0 END) AS directs_sg,
        SUM(CASE WHEN st.code = 'approuve' THEN 1 ELSE 0 END) AS approuves_dir,
        SUM(CASE WHEN st.code IN ('bien_recu', 'en_cours') THEN 1 ELSE 0 END) AS en_traitement,
        SUM(CASE WHEN st.code = 'resolu' THEN 1 ELSE 0 END) AS resolus,
        SUM(CASE WHEN st.code = 'non_resolu' THEN 1 ELSE 0 END) AS non_resolus
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.est_sensible = 0"
)->fetch() ?: [];

$pageTitle = 'Espace Surveillant Général';
$noIndexMeta = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h3 fw-semibold text-iua-deep mb-1">Espace Surveillant Général</h1>
        <p class="text-muted mb-0">Suivi des signalements directs et des demandes approuvées par la Direction jusqu'à résolution.</p>
    </div>
</div>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success shadow-sm"><?= e((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger shadow-sm"><?= e((string) $flashError) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-blue p-3">
            <div class="text-muted small text-uppercase fw-semibold">Directs</div>
            <div class="fs-2 fw-bold text-info"><?= (int) ($countsRow['directs_sg'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card p-3">
            <div class="text-muted small text-uppercase fw-semibold">Approuvés Direction</div>
            <div class="fs-2 fw-bold text-iua-blue"><?= (int) ($countsRow['approuves_dir'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-navy p-3">
            <div class="text-muted small text-uppercase fw-semibold">En traitement</div>
            <div class="fs-2 fw-bold text-iua-deep"><?= (int) ($countsRow['en_traitement'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-success p-3">
            <div class="text-muted small text-uppercase fw-semibold">Résolus / Non résolus</div>
            <div class="fs-2 fw-bold text-success">
                <?= (int) ($countsRow['resolus'] ?? 0) ?>
                <span class="fs-6 text-danger fw-normal">/ <?= (int) ($countsRow['non_resolus'] ?? 0) ?></span>
            </div>
        </div>
    </div>
</div>

<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'tous' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=tous')) ?>">Tous</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'transmis_sg' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=transmis_sg')) ?>">Directs</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'approuve' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=approuve')) ?>">Approuvés Direction</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'bien_recu' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=bien_recu')) ?>">Bien reçu</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'en_cours' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=en_cours')) ?>">En cours</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'resolu' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=resolu')) ?>">Résolus</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'non_resolu' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=non_resolu')) ?>">Non résolus</a>
    </li>
</ul>

<?php if (empty($demandes)): ?>
    <div class="iua-card p-4 text-muted">
        Aucun signalement ne correspond à ce filtre.
    </div>
<?php else: ?>
    <?php foreach ($demandes as $dem): ?>
        <?php
        $typeLabel = PROBLEM_TYPES[$dem['type_probleme']]['label'] ?? $dem['type_probleme'];
        $estDirect = $dem['valide_par'] === null;
        $hasPhoto = !empty($dem['photo_mime']) || !empty($dem['photo_path']);
        ?>
        <div class="iua-card mb-3 p-4">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                <div>
                    <span class="badge text-bg-dark me-1"><?= e($dem['reference']) ?></span>
                    <strong><?= e($typeLabel) ?></strong>
                    <span class="text-muted">— <?= e($dem['localisation']) ?></span>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge text-bg-light border text-iua-deep">
                        <?= $estDirect ? 'Signalement direct' : 'Approuvé Direction' ?>
                    </span>
                    <span class="badge text-bg-<?= e($dem['statut_couleur']) ?>"><?= e($dem['statut_libelle']) ?></span>
                </div>
            </div>

            <p class="mb-2"><?= nl2br(e($dem['description'])) ?></p>

            <div class="small text-muted mb-2">
                <?= $estDirect ? 'Reçu le ' . e($dem['created_at']) : 'Approuvé le ' . e($dem['valide_le'] ?: $dem['created_at']) ?>
                <?php if (!empty($dem['resolu_le'])): ?>
                    · Résolu le <?= e($dem['resolu_le']) ?>
                <?php endif; ?>
            </div>

            <?php if (!empty($dem['motif_decision'])): ?>
                <div class="small text-muted mb-2"><strong>Note direction :</strong> <?= e($dem['motif_decision']) ?></div>
            <?php endif; ?>
            <?php if (!empty($dem['note_intervention'])): ?>
                <div class="small text-muted mb-2"><strong>Compte-rendu :</strong> <?= e($dem['note_intervention']) ?></div>
            <?php endif; ?>

            <?php if ($hasPhoto): ?>
                <div class="mb-3">
                    <a href="<?= e(app_url('/admin/media.php?id=' . (int) $dem['id'])) ?>" target="_blank">
                        <img
                            src="<?= e(app_url('/admin/media.php?id=' . (int) $dem['id'])) ?>"
                            alt="Photo <?= e($dem['reference']) ?>"
                            class="vigie-photo-thumb"
                        >
                    </a>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('/admin/surveillant.php')) ?>" class="pt-3 border-top">
                <?= Csrf::input() ?>
                <input type="hidden" name="signalement_id" value="<?= (int) $dem['id'] ?>">
                <input type="hidden" name="filtre_retour" value="<?= e($filtre) ?>">

                <div class="mb-3">
                    <input
                        type="text"
                        name="note_intervention"
                        class="form-control form-control-sm"
                        placeholder="Compte-rendu d'intervention (facultatif)"
                    >
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" name="nouveau_statut" value="bien_recu" class="btn btn-outline-info btn-sm">
                        Bien reçu
                    </button>
                    <button type="submit" name="nouveau_statut" value="en_cours" class="btn btn-iua-primary btn-sm">
                        En cours de résolution
                    </button>
                    <button type="submit" name="nouveau_statut" value="resolu" class="btn btn-success btn-sm">
                        Résolu
                    </button>
                    <button type="submit" name="nouveau_statut" value="non_resolu" class="btn btn-outline-danger btn-sm">
                        Non résolu
                    </button>
                </div>
            </form>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
