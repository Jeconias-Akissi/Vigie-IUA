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

    $action = (string) ($_POST['action'] ?? '');
    $signalementId = (int) ($_POST['signalement_id'] ?? 0);

    try {
        if ($action === 'assigner') {
            $vacataireId = (int) ($_POST['vacataire_id'] ?? 0);
            $note = (string) ($_POST['note_intervention'] ?? '');
            SignalementService::assignVacataire($signalementId, $vacataireId, $user, $note);
            $_SESSION['sg_success'] = 'La demande a bien été confiée au vacataire.';
        } elseif ($action === 'avancement') {
            $nouveauStatut = (string) ($_POST['nouveau_statut'] ?? '');
            $note = (string) ($_POST['note_intervention'] ?? '');
            SignalementService::updateProgress($signalementId, $nouveauStatut, $user, $note);
            $_SESSION['sg_success'] = 'L\'avancement a été enregistré.';
        }
    } catch (PDOException $e) {
        error_log('[Vigie IUA SG] ' . $e->getMessage());
        $_SESSION['sg_error'] = 'Opération impossible pour le moment.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $_SESSION['sg_error'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Vigie IUA SG] ' . $e->getMessage());
        $_SESSION['sg_error'] = 'Une erreur technique est survenue.';
    }

    header('Location: ' . app_url('/admin/surveillant.php'));
    exit;
}

$filtre = (string) ($_GET['statut'] ?? 'tous');
$allowedFiltres = ['tous', 'transmis_sg', 'approuve', 'assigne', 'en_cours', 'resolu'];
if (!in_array($filtre, $allowedFiltres, true)) {
    $filtre = 'tous';
}

$vacataires = $pdo->query(
    "SELECT id, nom_complet, telephone FROM utilisateurs WHERE role = 'vacataire' AND actif = 1 ORDER BY nom_complet ASC"
)->fetchAll();

$sql = "SELECT s.*, st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur,
               uv.nom_complet AS vacataire_nom
        FROM signalements s
        INNER JOIN statuts st ON st.id = s.statut_id
        LEFT JOIN utilisateurs uv ON uv.id = s.vacataire_id
        WHERE s.est_sensible = 0
          AND st.code IN ('transmis_sg', 'approuve', 'assigne', 'en_cours', 'resolu')";

$params = [];
if ($filtre !== 'tous') {
    $sql .= ' AND st.code = :filtre';
    $params[':filtre'] = $filtre;
}
$sql .= ' ORDER BY FIELD(st.code, \'transmis_sg\', \'approuve\', \'assigne\', \'en_cours\', \'resolu\'), s.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$demandes = $stmt->fetchAll();

$directSgDemandes = [];
$autresDemandes = [];
foreach ($demandes as $dem) {
    if ($filtre === 'tous' && $dem['statut_code'] === 'transmis_sg') {
        $directSgDemandes[] = $dem;
    } else {
        $autresDemandes[] = $dem;
    }
}

$countsRow = $pdo->query(
    "SELECT
        SUM(CASE WHEN st.code = 'transmis_sg' THEN 1 ELSE 0 END) AS directs_sg,
        SUM(CASE WHEN st.code = 'approuve' THEN 1 ELSE 0 END) AS a_confier,
        SUM(CASE WHEN st.code IN ('assigne', 'en_cours') THEN 1 ELSE 0 END) AS en_suivi,
        SUM(CASE WHEN st.code = 'resolu' THEN 1 ELSE 0 END) AS resolus
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.est_sensible = 0"
)->fetch() ?: [];

$renderDemandeCard = function (array $dem) use ($vacataires): void {
    $typeLabel = PROBLEM_TYPES[$dem['type_probleme']]['label'] ?? $dem['type_probleme'];
    $estDirect = $dem['valide_par'] === null;
    ?>
    <div class="iua-card mb-3 p-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div>
                <span class="badge text-bg-dark me-1"><?= e($dem['reference']) ?></span>
                <strong><?= e($typeLabel) ?></strong>
                <?php if (!empty($dem['localisation'])): ?>
                    <span class="text-muted">— <?= e($dem['localisation']) ?></span>
                <?php endif; ?>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($estDirect): ?>
                    <span class="badge text-bg-light border text-iua-navy">Circuit direct SG</span>
                <?php else: ?>
                    <span class="badge text-bg-light border text-primary">Approuvé Direction</span>
                <?php endif; ?>
                <span class="badge text-bg-<?= e($dem['statut_couleur']) ?>"><?= e($dem['statut_libelle']) ?></span>
            </div>
        </div>

        <p class="mb-2"><?= nl2br(e($dem['description'])) ?></p>

        <div class="small text-muted mb-2">
            <?php if ($estDirect): ?>
                Reçu directement le <?= e($dem['created_at']) ?>
            <?php else: ?>
                Approuvé le <?= e($dem['valide_le'] ?: $dem['created_at']) ?>
            <?php endif; ?>
            <?php if (!empty($dem['vacataire_nom'])): ?>
                · Vacataire assigné : <strong><?= e($dem['vacataire_nom']) ?></strong>
            <?php endif; ?>
            <?php if (!empty($dem['resolu_le'])): ?>
                · Résolu le <?= e($dem['resolu_le']) ?>
            <?php endif; ?>
        </div>

        <?php if (!empty($dem['motif_decision'])): ?>
            <div class="small text-muted mb-2"><strong>Note direction :</strong> <?= e($dem['motif_decision']) ?></div>
        <?php endif; ?>
        <?php if (!empty($dem['note_intervention'])): ?>
            <div class="small text-muted mb-2"><strong>Note d'intervention :</strong> <?= e($dem['note_intervention']) ?></div>
        <?php endif; ?>

        <?php if (!empty($dem['photo_path'])): ?>
            <div class="mb-3">
                <a href="<?= e(app_url('/admin/media.php?file=' . urlencode((string) $dem['photo_path']))) ?>" target="_blank">
                    <img
                        src="<?= e(app_url('/admin/media.php?file=' . urlencode((string) $dem['photo_path']))) ?>"
                        alt="Photo <?= e($dem['reference']) ?>"
                        class="vigie-photo-thumb"
                    >
                </a>
            </div>
        <?php endif; ?>

        <?php if ($dem['statut_code'] !== 'resolu'): ?>
            <div class="row g-3 pt-3 border-top">
                <div class="col-lg-6">
                    <form method="post" action="<?= e(app_url('/admin/surveillant.php')) ?>" class="d-flex flex-column gap-2">
                        <?= Csrf::input() ?>
                        <input type="hidden" name="action" value="assigner">
                        <input type="hidden" name="signalement_id" value="<?= (int) $dem['id'] ?>">
                        <label class="form-label small fw-semibold mb-0">Confier à un vacataire</label>
                        <div class="input-group input-group-sm">
                            <select name="vacataire_id" class="form-select" required>
                                <option value="">-- Choisir un vacataire --</option>
                                <?php foreach ($vacataires as $vac): ?>
                                    <option value="<?= (int) $vac['id'] ?>" <?= (int) $dem['vacataire_id'] === (int) $vac['id'] ? 'selected' : '' ?>>
                                        <?= e($vac['nom_complet']) ?><?= !empty($vac['telephone']) ? ' (' . e($vac['telephone']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary">Confier</button>
                        </div>
                        <input type="text" name="note_intervention" class="form-control form-control-sm" placeholder="Consigne pour le vacataire (facultatif)">
                    </form>
                </div>

                <div class="col-lg-6">
                    <form method="post" action="<?= e(app_url('/admin/surveillant.php')) ?>" class="d-flex flex-column gap-2">
                        <?= Csrf::input() ?>
                        <input type="hidden" name="action" value="avancement">
                        <input type="hidden" name="signalement_id" value="<?= (int) $dem['id'] ?>">
                        <label class="form-label small fw-semibold mb-0">Mettre à jour l'avancement</label>
                        <div class="input-group input-group-sm">
                            <select name="nouveau_statut" class="form-select" required>
                                <option value="assigne" <?= $dem['statut_code'] === 'assigne' ? 'selected' : '' ?>>Confié à un vacataire</option>
                                <option value="en_cours" <?= $dem['statut_code'] === 'en_cours' ? 'selected' : '' ?>>En cours de résolution</option>
                                <option value="resolu">Résolu</option>
                            </select>
                            <button type="submit" class="btn btn-success">Enregistrer</button>
                        </div>
                        <input type="text" name="note_intervention" class="form-control form-control-sm" placeholder="Compte-rendu d'avancement (facultatif)">
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
};

$pageTitle = 'Espace Surveillant Général';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h3 fw-semibold text-iua-navy mb-1">Espace Surveillant Général</h1>
        <p class="text-muted mb-0">Traitement des signalements directs, des demandes approuvées par la direction, affectation aux vacataires et suivi jusqu'à résolution.</p>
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
            <div class="text-muted small text-uppercase fw-semibold">Signalements directs</div>
            <div class="fs-2 fw-bold text-info"><?= (int) ($countsRow['directs_sg'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card p-3">
            <div class="text-muted small text-uppercase fw-semibold">Approuvés Direction</div>
            <div class="fs-2 fw-bold text-iua-blue"><?= (int) ($countsRow['a_confier'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-navy p-3">
            <div class="text-muted small text-uppercase fw-semibold">En cours / Confiés</div>
            <div class="fs-2 fw-bold text-iua-navy"><?= (int) ($countsRow['en_suivi'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-success p-3">
            <div class="text-muted small text-uppercase fw-semibold">Résolus</div>
            <div class="fs-2 fw-bold text-success"><?= (int) ($countsRow['resolus'] ?? 0) ?></div>
        </div>
    </div>
</div>

<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'tous' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=tous')) ?>">Toutes</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'transmis_sg' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=transmis_sg')) ?>">Signalements directs</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'approuve' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=approuve')) ?>">Approuvées Direction</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'assigne' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=assigne')) ?>">Confiées</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'en_cours' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=en_cours')) ?>">En cours</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filtre === 'resolu' ? 'active' : 'bg-white border' ?>" href="<?= e(app_url('/admin/surveillant.php?statut=resolu')) ?>">Résolues</a>
    </li>
</ul>

<?php if ($filtre === 'tous'): ?>
    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-semibold text-iua-navy mb-0">Signalements directs (en attente d'affectation)</h2>
            <span class="badge text-bg-info"><?= count($directSgDemandes) ?></span>
        </div>
        <?php if (empty($directSgDemandes)): ?>
            <div class="iua-card p-4 text-muted mb-4">
                Aucun signalement direct en attente d'affectation.
            </div>
        <?php else: ?>
            <?php foreach ($directSgDemandes as $dem): ?>
                <?php $renderDemandeCard($dem); ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-semibold text-iua-navy mb-0">Demandes approuvées par la Direction et interventions suivies</h2>
            <span class="badge text-bg-primary"><?= count($autresDemandes) ?></span>
        </div>
        <?php if (empty($autresDemandes)): ?>
            <div class="iua-card p-4 text-muted">
                Aucune demande approuvée ou en cours de suivi pour le moment.
            </div>
        <?php else: ?>
            <?php foreach ($autresDemandes as $dem): ?>
                <?php $renderDemandeCard($dem); ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php if (empty($autresDemandes)): ?>
        <div class="iua-card p-4 text-muted">
            Aucune demande ne correspond à ce filtre.
        </div>
    <?php else: ?>
        <?php foreach ($autresDemandes as $dem): ?>
            <?php $renderDemandeCard($dem); ?>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
