<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['direction']);
$pdo = Database::getConnection();

$flashSuccess = $_SESSION['dir_success'] ?? null;
$flashError = $_SESSION['dir_error'] ?? null;
unset($_SESSION['dir_success'], $_SESSION['dir_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $signalementId = (int) ($_POST['signalement_id'] ?? 0);
    $actionType = (string) ($_POST['action_type'] ?? 'standard');

    try {
        if ($actionType === 'decision_sensible') {
            $mesure = (string) ($_POST['mesure'] ?? '');
            $motif = (string) ($_POST['motif_decision'] ?? '');
            SignalementService::decideSensitiveByDirection($signalementId, $mesure, $user, $motif);
            $_SESSION['dir_success'] = 'La décision finale sur le cas grave a été enregistrée.';
        } else {
            $decision = (string) ($_POST['decision'] ?? '');
            $motif = (string) ($_POST['motif_decision'] ?? '');
            SignalementService::decideByDirection($signalementId, $decision, $user, $motif);
            $_SESSION['dir_success'] = $decision === 'approuve'
                ? 'Le signalement a été approuvé et transmis au surveillant général.'
                : 'Le signalement a bien été refusé.';
        }
    } catch (PDOException $e) {
        error_log('[Vigie IUA Direction] ' . $e->getMessage());
        $_SESSION['dir_error'] = 'Impossible d\'enregistrer cette décision pour le moment.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $_SESSION['dir_error'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Vigie IUA Direction] ' . $e->getMessage());
        $_SESSION['dir_error'] = 'Une erreur technique est survenue.';
    }

    header('Location: ' . app_url('/admin/direction.php'));
    exit;
}

$stats = SignalementService::getDirectionStats();
$summary = $stats['summary'];

$pendingReports = $pdo->query(
    "SELECT s.id, s.reference, s.type_probleme, s.localisation, s.description, s.photo_path, s.photo_mime,
            s.contact_etudiant, s.score_filtrage, s.motif_filtrage, s.created_at,
            st.libelle AS statut_libelle, st.couleur AS statut_couleur
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE st.code = 'en_attente' AND s.est_sensible = 0
     ORDER BY s.created_at DESC"
)->fetchAll();

$escalatedSensitive = $pdo->query(
    "SELECT s.id, s.reference, s.type_probleme, s.localisation, s.description, s.photo_path, s.photo_mime,
            s.contact_etudiant, s.note_intervention, s.motif_decision, s.created_at, s.escalade_le,
            st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            ue.nom_complet AS escaladeur_nom, ud.nom_complet AS valideur_nom
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     LEFT JOIN utilisateurs ue ON ue.id = s.escalade_par
     LEFT JOIN utilisateurs ud ON ud.id = s.valide_par
     WHERE s.est_sensible = 1
     ORDER BY FIELD(st.code, 'monte_direction', 'confie_direction', 'resolu'), s.created_at DESC"
)->fetchAll();

$routedSgReports = $pdo->query(
    "SELECT s.reference, s.type_probleme, s.localisation, s.created_at, s.resolu_le,
            st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            TIMESTAMPDIFF(HOUR, s.created_at, COALESCE(s.resolu_le, NOW())) AS heures_ecoulees
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.est_sensible = 0
       AND s.valide_par IS NULL
       AND st.code IN ('transmis_sg', 'bien_recu', 'en_cours', 'resolu', 'non_resolu')
     ORDER BY s.created_at DESC
     LIMIT 10"
)->fetchAll();

$recentHistory = $pdo->query(
    "SELECT s.reference, s.type_probleme, s.localisation, s.est_sensible, h.commentaire, h.created_at,
            st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            u.nom_complet AS acteur_nom
     FROM historique_statuts h
     INNER JOIN signalements s ON s.id = h.signalement_id
     INNER JOIN statuts st ON st.id = h.nouveau_statut_id
     INNER JOIN utilisateurs u ON u.id = h.utilisateur_id
     WHERE st.code IN ('approuve', 'refuse', 'monte_direction', 'bien_recu', 'en_cours', 'resolu', 'non_resolu')
     ORDER BY h.created_at DESC
     LIMIT 20"
)->fetchAll();

$pageTitle = 'Espace Direction';
$noIndexMeta = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h3 fw-semibold text-iua-deep mb-1">Espace Direction IUA — Campus de la Corniche</h1>
        <p class="text-muted mb-0">Approbation des pannes, décision finale sur les cas graves montés par la Directrice et suivi général.</p>
    </div>
</div>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success shadow-sm"><?= e((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger shadow-sm"><?= e((string) $flashError) ?></div>
<?php endif; ?>

<div class="iua-card mb-4">
    <div class="iua-card-header d-flex justify-content-between align-items-center">
        <h2 class="h5 fw-semibold text-iua-deep mb-0">Signalements en attente d'approbation</h2>
        <span class="badge text-bg-warning"><?= count($pendingReports) ?></span>
    </div>
    <div class="p-4">
        <?php if (empty($pendingReports)): ?>
            <p class="text-muted mb-0">Aucun signalement en attente d'approbation pour le moment.</p>
        <?php else: ?>
            <?php foreach ($pendingReports as $rep): ?>
                <?php
                $typeLabel = PROBLEM_TYPES[$rep['type_probleme']]['label'] ?? $rep['type_probleme'];
                $hasPhoto = !empty($rep['photo_mime']) || !empty($rep['photo_path']);
                ?>
                <div class="vigie-report-box p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                        <div>
                            <span class="badge text-bg-primary me-1"><?= e($rep['reference']) ?></span>
                            <strong><?= e($typeLabel) ?></strong>
                            <span class="text-muted">— <?= e($rep['localisation']) ?></span>
                        </div>
                        <div class="small text-muted">
                            Reçu le <?= e($rep['created_at']) ?>
                        </div>
                    </div>

                    <p class="mb-2"><?= nl2br(e($rep['description'])) ?></p>

                    <?php if (!empty($rep['motif_filtrage']) && stripos((string) $rep['motif_filtrage'], 'promu') !== false): ?>
                        <div class="alert alert-warning py-1 px-2 small mb-2">
                            <?= e($rep['motif_filtrage']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($rep['contact_etudiant'])): ?>
                        <p class="small text-muted mb-2">
                            <strong>Contact étudiant :</strong> <?= e($rep['contact_etudiant']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($hasPhoto): ?>
                        <div class="mb-3">
                            <a href="<?= e(app_url('/admin/media.php?id=' . (int) $rep['id'])) ?>" target="_blank">
                                <img
                                    src="<?= e(app_url('/admin/media.php?id=' . (int) $rep['id'])) ?>"
                                    alt="Photo du signalement <?= e($rep['reference']) ?>"
                                    class="vigie-photo-thumb"
                                >
                            </a>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(app_url('/admin/direction.php')) ?>" class="row g-2 align-items-center pt-2 border-top">
                        <?= Csrf::input() ?>
                        <input type="hidden" name="action_type" value="standard">
                        <input type="hidden" name="signalement_id" value="<?= (int) $rep['id'] ?>">
                        <div class="col-md-7">
                            <input
                                type="text"
                                class="form-control form-control-sm"
                                name="motif_decision"
                                placeholder="Commentaire ou instruction (facultatif)"
                            >
                        </div>
                        <div class="col-md-5 d-flex gap-2 justify-content-md-end">
                            <button type="submit" name="decision" value="approuve" class="btn btn-success px-3">
                                Approuver
                            </button>
                            <button type="submit" name="decision" value="refuse" class="btn btn-danger px-3">
                                Refuser
                            </button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-amber h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">À approuver</div>
            <div class="fs-2 fw-bold text-warning"><?= $summary['a_approuver'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-blue h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">En cours</div>
            <div class="fs-2 fw-bold text-iua-blue"><?= $summary['en_cours_traitement'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-success h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Résolus</div>
            <div class="fs-2 fw-bold text-success"><?= $summary['resolus'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-purple h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Sensibles</div>
            <div class="fs-2 fw-bold text-dark"><?= $summary['sensibles'] ?></div>
        </div>
    </div>
</div>

<div class="iua-card mb-4 overflow-hidden">
    <div class="p-3 px-4 text-white d-flex justify-content-between align-items-center iua-steel-header">
        <div>
            <h2 class="h5 fw-semibold mb-0">Signalements sensibles (Cas graves montés &amp; Suivi)</h2>
            <small class="text-white text-opacity-75">La Direction décide en dernier ressort sur les cas graves montés par la Directrice de la Corniche.</small>
        </div>
        <span class="badge text-bg-light text-dark"><?= count($escalatedSensitive) ?></span>
    </div>
    <div class="p-4">
        <?php if (empty($escalatedSensitive)): ?>
            <p class="text-muted mb-0">Aucun signalement sensible enregistré.</p>
        <?php else: ?>
            <?php foreach ($escalatedSensitive as $rep): ?>
                <?php
                $typeLabel = PROBLEM_TYPES[$rep['type_probleme']]['label'] ?? $rep['type_probleme'];
                $hasPhoto = !empty($rep['photo_mime']) || !empty($rep['photo_path']);
                ?>
                <div class="vigie-card-sensitive rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                        <div>
                            <span class="badge text-bg-dark me-1"><?= e($rep['reference']) ?></span>
                            <strong class="text-dark"><?= e($typeLabel) ?></strong>
                            <span class="text-muted">— <?= e($rep['localisation']) ?></span>
                        </div>
                        <span class="badge text-bg-<?= e($rep['statut_couleur']) ?>"><?= e($rep['statut_libelle']) ?></span>
                    </div>

                    <p class="mb-2"><?= nl2br(e($rep['description'])) ?></p>

                    <div class="small text-muted mb-2">
                        Reçu le <?= e($rep['created_at']) ?>
                        · Contact : <?= e($rep['contact_etudiant'] ?: 'Anonyme') ?>
                        <?php if (!empty($rep['escalade_le'])): ?>
                            · Monté par <?= e($rep['escaladeur_nom'] ?: 'Directrice de la Corniche') ?> le <?= e($rep['escalade_le']) ?>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($rep['note_intervention'])): ?>
                        <div class="small text-muted mb-2"><strong>Observation Directrice :</strong> <?= e($rep['note_intervention']) ?></div>
                    <?php endif; ?>

                    <?php if (!empty($rep['motif_decision'])): ?>
                        <div class="alert alert-light border py-2 px-3 small mb-2">
                            <strong>Décision finale (<?= e($rep['valideur_nom'] ?: 'Direction IUA') ?>) :</strong>
                            <?= e($rep['motif_decision']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($hasPhoto): ?>
                        <div class="mb-3">
                            <a href="<?= e(app_url('/admin/media.php?id=' . (int) $rep['id'])) ?>" target="_blank">
                                <img
                                    src="<?= e(app_url('/admin/media.php?id=' . (int) $rep['id'])) ?>"
                                    alt="Pièce jointe confidentielle"
                                    class="vigie-photo-thumb"
                                >
                            </a>
                        </div>
                    <?php endif; ?>

                    <?php if ($rep['statut_code'] === 'monte_direction'): ?>
                        <form method="post" action="<?= e(app_url('/admin/direction.php')) ?>" class="row g-2 align-items-center pt-2 border-top">
                            <?= Csrf::input() ?>
                            <input type="hidden" name="action_type" value="decision_sensible">
                            <input type="hidden" name="signalement_id" value="<?= (int) $rep['id'] ?>">
                            <div class="col-md-4">
                                <select name="mesure" class="form-select form-select-sm" required>
                                    <option value="">-- Mesure décidée --</option>
                                    <?php foreach (SENSITIVE_MEASURES as $codeMesure => $libMesure): ?>
                                        <option value="<?= e($codeMesure) ?>"><?= e($libMesure) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <input
                                    type="text"
                                    name="motif_decision"
                                    class="form-control form-control-sm"
                                    placeholder="Précisions sur la décision (facultatif)"
                                >
                            </div>
                            <div class="col-md-3 d-grid">
                                <button type="submit" class="btn btn-iua-primary btn-sm">Décider en dernier</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="iua-card mb-4 overflow-hidden">
    <div class="iua-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2 class="h6 fw-semibold text-iua-deep mb-0">Signalements routés au surveillant (lecture seule)</h2>
            <small class="text-muted">Suivi rapide des petits signalements et de leur délai de traitement.</small>
        </div>
        <span class="badge text-bg-info"><?= count($routedSgReports) ?></span>
    </div>
    <div class="p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Référence</th>
                        <th>Type</th>
                        <th>Localisation</th>
                        <th>Statut</th>
                        <th>Délai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($routedSgReports)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">
                                Aucun signalement routé directement au surveillant général.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($routedSgReports as $sgRep): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($sgRep['reference']) ?></td>
                                <td><?= e(PROBLEM_TYPES[$sgRep['type_probleme']]['label'] ?? $sgRep['type_probleme']) ?></td>
                                <td><?= e($sgRep['localisation']) ?></td>
                                <td>
                                    <span class="badge text-bg-<?= e($sgRep['statut_couleur']) ?>">
                                        <?= e($sgRep['statut_libelle']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <?php if (!empty($sgRep['resolu_le'])): ?>
                                        <span class="text-success fw-semibold">Résolu en <?= (int) $sgRep['heures_ecoulees'] ?> h</span>
                                    <?php else: ?>
                                        Depuis <?= (int) $sgRep['heures_ecoulees'] ?> h
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="iua-card overflow-hidden">
    <div class="iua-card-header">
        <h2 class="h6 fw-semibold text-iua-deep mb-0">Historique récent des décisions</h2>
    </div>
    <div class="p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Référence</th>
                        <th>Type</th>
                        <th>Localisation</th>
                        <th>Statut</th>
                        <th>Décidé par</th>
                        <th>Détail &amp; Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentHistory)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Aucune décision enregistrée.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentHistory as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($row['reference']) ?></td>
                                <td><?= e(PROBLEM_TYPES[$row['type_probleme']]['label'] ?? $row['type_probleme']) ?></td>
                                <td><?= e($row['localisation']) ?></td>
                                <td>
                                    <span class="badge text-bg-<?= e($row['statut_couleur']) ?>">
                                        <?= e($row['statut_libelle']) ?>
                                    </span>
                                </td>
                                <td class="fw-semibold"><?= e($row['acteur_nom']) ?></td>
                                <td class="small text-muted">
                                    <?php if (!empty($row['commentaire'])): ?>
                                        <div><?= e($row['commentaire']) ?></div>
                                    <?php endif; ?>
                                    <div><?= e($row['created_at']) ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
