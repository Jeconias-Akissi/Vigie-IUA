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
    $decision = (string) ($_POST['decision'] ?? '');
    $motif = (string) ($_POST['motif_decision'] ?? '');

    try {
        SignalementService::decideByDirection($signalementId, $decision, $user, $motif);
        $_SESSION['dir_success'] = $decision === 'approuve'
            ? 'Le signalement a été approuvé et un e-mail a été envoyé au surveillant général.'
            : 'Le signalement a bien été refusé.';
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
    "SELECT s.*, st.libelle AS statut_libelle, st.couleur AS statut_couleur
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE st.code = 'en_attente' AND s.est_sensible = 0
     ORDER BY s.created_at DESC"
)->fetchAll();

$routedSgReports = $pdo->query(
    "SELECT s.reference, s.type_probleme, s.localisation, s.description, s.created_at, s.assigne_le, s.resolu_le,
            st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            uv.nom_complet AS vacataire_nom,
            TIMESTAMPDIFF(HOUR, s.created_at, COALESCE(s.resolu_le, NOW())) AS heures_ecoulees
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     LEFT JOIN utilisateurs uv ON uv.id = s.vacataire_id
     WHERE s.est_sensible = 0
       AND s.valide_par IS NULL
       AND st.code IN ('transmis_sg', 'assigne', 'en_cours', 'resolu')
     ORDER BY s.created_at DESC
     LIMIT 30"
)->fetchAll();

$sensitiveReports = $pdo->query(
    "SELECT s.*, st.libelle AS statut_libelle
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.est_sensible = 1
     ORDER BY s.created_at DESC"
)->fetchAll();

$recentHistory = $pdo->query(
    "SELECT s.reference, s.type_probleme, s.localisation, s.valide_le, s.created_at,
            st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            u.nom_complet AS valideur_nom
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     LEFT JOIN utilisateurs u ON u.id = s.valide_par
     WHERE s.est_sensible = 0
       AND s.valide_par IS NOT NULL
       AND st.code IN ('approuve', 'refuse', 'assigne', 'en_cours', 'resolu')
     ORDER BY s.created_at DESC
     LIMIT 15"
)->fetchAll();

$pageTitle = 'Espace Direction';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h3 fw-semibold text-iua-navy mb-1">Espace Direction — Campus de la Corniche</h1>
        <p class="text-muted mb-0">Approbation des signalements du circuit direction, suivi des signalements routés au SG, statistiques et cas sensibles.</p>
    </div>
</div>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success shadow-sm"><?= e((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger shadow-sm"><?= e((string) $flashError) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Sérieux reçus</div>
            <div class="fs-2 fw-bold text-iua-navy"><?= $summary['total_serieux'] ?></div>
            <div class="small text-muted">Bloqués filtre : <?= $summary['bloques_filtre'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-amber h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">En attente</div>
            <div class="fs-2 fw-bold text-warning"><?= $summary['en_attente'] ?></div>
            <div class="small text-muted">À approuver</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-blue h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Routés au SG</div>
            <div class="fs-2 fw-bold text-info"><?= $summary['total_circuit_sg'] ?></div>
            <div class="small text-muted">En attente SG : <?= $summary['transmis_sg'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-navy h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Approuvés dir.</div>
            <div class="fs-2 fw-bold text-iua-blue"><?= $summary['approuves'] ?></div>
            <div class="small text-muted">Refusés : <?= $summary['refuses'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-success h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Résolus</div>
            <div class="fs-2 fw-bold text-success"><?= $summary['resolus'] ?></div>
            <div class="small text-muted">
                <?= $summary['delai_moyen_heures'] !== null ? 'Délai moy. : ' . $summary['delai_moyen_heures'] . ' h' : 'Aucun délai calculé' ?>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-purple h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Sensibles</div>
            <div class="fs-2 fw-bold text-dark"><?= $summary['sensibles'] ?></div>
            <div class="small text-muted">Direction uniquement</div>
        </div>
    </div>
</div>

<div class="iua-card mb-4">
    <div class="iua-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2 class="h6 fw-semibold text-iua-navy mb-0">Répartition par type de problème (tous circuits, hors spams bloqués)</h2>
        <?php if ($summary['delai_moyen_sg_heures'] !== null): ?>
            <span class="badge text-bg-info">Délai moyen circuit SG : <?= e((string) $summary['delai_moyen_sg_heures']) ?> h</span>
        <?php endif; ?>
    </div>
    <div class="p-4">
        <?php if (empty($stats['by_type'])): ?>
            <p class="text-muted mb-0">Aucune donnée statistique disponible pour le moment.</p>
        <?php else: ?>
            <?php $maxTotal = max(1, (int) ($stats['by_type'][0]['total'] ?? 1)); ?>
            <?php foreach ($stats['by_type'] as $item): ?>
                <?php
                $typeKey = (string) $item['type_probleme'];
                $label = PROBLEM_TYPES[$typeKey]['label'] ?? $typeKey;
                $count = (int) $item['total'];
                $pct = (int) round(($count / $maxTotal) * 100);
                ?>
                <div class="mb-2">
                    <div class="d-flex justify-content-between small fw-semibold mb-1">
                        <span><?= e($label) ?></span>
                        <span><?= $count ?></span>
                    </div>
                    <div class="progress vigie-progress">
                        <div class="progress-bar bg-primary" data-pct="<?= $pct ?>"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="iua-card mb-4">
    <div class="iua-card-header d-flex justify-content-between align-items-center">
        <h2 class="h5 fw-semibold text-iua-navy mb-0">Signalements en attente d'approbation</h2>
        <span class="badge text-bg-warning"><?= count($pendingReports) ?></span>
    </div>
    <div class="p-4">
        <?php if (empty($pendingReports)): ?>
            <p class="text-muted mb-0">Aucun signalement du circuit direction en attente d'approbation pour le moment.</p>
        <?php else: ?>
            <?php foreach ($pendingReports as $rep): ?>
                <?php $typeLabel = PROBLEM_TYPES[$rep['type_probleme']]['label'] ?? $rep['type_probleme']; ?>
                <div class="vigie-report-box p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                        <div>
                            <span class="badge text-bg-primary me-1"><?= e($rep['reference']) ?></span>
                            <strong><?= e($typeLabel) ?></strong>
                            <?php if (!empty($rep['localisation'])): ?>
                                <span class="text-muted">— <?= e($rep['localisation']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted">
                            Reçu le <?= e($rep['created_at']) ?> · Score filtrage : <strong><?= (int) $rep['score_filtrage'] ?>/100</strong>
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

                    <?php if (!empty($rep['photo_path'])): ?>
                        <div class="mb-3">
                            <a href="<?= e(app_url('/admin/media.php?file=' . urlencode((string) $rep['photo_path']))) ?>" target="_blank">
                                <img
                                    src="<?= e(app_url('/admin/media.php?file=' . urlencode((string) $rep['photo_path']))) ?>"
                                    alt="Photo du signalement <?= e($rep['reference']) ?>"
                                    class="vigie-photo-thumb"
                                >
                            </a>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(app_url('/admin/direction.php')) ?>" class="row g-2 align-items-center pt-2 border-top">
                        <?= Csrf::input() ?>
                        <input type="hidden" name="signalement_id" value="<?= (int) $rep['id'] ?>">
                        <div class="col-md-6">
                            <input
                                type="text"
                                class="form-control form-control-sm"
                                name="motif_decision"
                                placeholder="Commentaire ou instruction (facultatif)"
                            >
                        </div>
                        <div class="col-md-6 d-flex gap-2 justify-content-md-end">
                            <button type="submit" name="decision" value="approuve" class="btn btn-success btn-sm">
                                Approuver et notifier le SG
                            </button>
                            <button type="submit" name="decision" value="refuse" class="btn btn-outline-danger btn-sm">
                                Refuser
                            </button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="iua-card mb-4 overflow-hidden">
    <div class="iua-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2 class="h5 fw-semibold text-iua-navy mb-0">Signalements routés au SG</h2>
            <small class="text-muted">Consultation en lecture seule des demandes transmises directement au surveillant général.</small>
        </div>
        <span class="badge text-bg-info"><?= count($routedSgReports) ?></span>
    </div>
    <div class="p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Référence</th>
                        <th>Type &amp; Description</th>
                        <th>Localisation</th>
                        <th>Statut</th>
                        <th>Vacataire assigné</th>
                        <th>Envoi / Délai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($routedSgReports)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">
                                Aucun signalement routé directement au surveillant général pour le moment.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($routedSgReports as $sgRep): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($sgRep['reference']) ?></td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e(PROBLEM_TYPES[$sgRep['type_probleme']]['label'] ?? $sgRep['type_probleme']) ?>
                                    </div>
                                    <div class="small text-muted"><?= e(mb_strimwidth((string) $sgRep['description'], 0, 90, '...')) ?></div>
                                </td>
                                <td><?= e($sgRep['localisation'] ?: '—') ?></td>
                                <td>
                                    <span class="badge text-bg-<?= e($sgRep['statut_couleur']) ?>">
                                        <?= e($sgRep['statut_libelle']) ?>
                                    </span>
                                </td>
                                <td><?= e($sgRep['vacataire_nom'] ?: 'Non assigné') ?></td>
                                <td class="small text-muted">
                                    <div>Reçu : <?= e($sgRep['created_at']) ?></div>
                                    <?php if (!empty($sgRep['resolu_le'])): ?>
                                        <div class="text-success">Résolu en <?= (int) $sgRep['heures_ecoulees'] ?> h</div>
                                    <?php else: ?>
                                        <div>En cours depuis <?= (int) $sgRep['heures_ecoulees'] ?> h</div>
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

<div class="iua-card mb-4 overflow-hidden">
    <div class="p-3 px-4 text-white d-flex justify-content-between align-items-center iua-navy-header">
        <div>
            <h2 class="h5 fw-semibold mb-0">Signalements sensibles (Direction uniquement)</h2>
            <small class="text-white-50">Harcèlement &amp; mauvais comportements — Transmis par e-mail à la directrice et verrouillés en lecture seule.</small>
        </div>
        <span class="badge text-bg-light text-dark"><?= count($sensitiveReports) ?></span>
    </div>
    <div class="p-4">
        <?php if (empty($sensitiveReports)): ?>
            <p class="text-muted mb-0">Aucun signalement sensible enregistré.</p>
        <?php else: ?>
            <?php foreach ($sensitiveReports as $rep): ?>
                <?php $typeLabel = PROBLEM_TYPES[$rep['type_probleme']]['label'] ?? $rep['type_probleme']; ?>
                <div class="vigie-card-sensitive rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                        <div>
                            <span class="badge text-bg-dark me-1"><?= e($rep['reference']) ?></span>
                            <strong class="text-dark"><?= e($typeLabel) ?></strong>
                            <?php if (!empty($rep['localisation'])): ?>
                                <span class="text-muted">— <?= e($rep['localisation']) ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="badge text-bg-secondary">Verrouillé — Non modifiable</span>
                    </div>

                    <p class="mb-2"><?= nl2br(e($rep['description'])) ?></p>

                    <div class="small text-muted">
                        Reçu le <?= e($rep['created_at']) ?>
                        · Contact : <?= e($rep['contact_etudiant'] ?: 'Anonyme') ?>
                    </div>

                    <?php if (!empty($rep['photo_path'])): ?>
                        <div class="mt-2">
                            <a href="<?= e(app_url('/admin/media.php?file=' . urlencode((string) $rep['photo_path']))) ?>" target="_blank">
                                <img
                                    src="<?= e(app_url('/admin/media.php?file=' . urlencode((string) $rep['photo_path']))) ?>"
                                    alt="Pièce jointe confidentielle"
                                    class="vigie-photo-thumb"
                                >
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="iua-card overflow-hidden">
    <div class="iua-card-header">
        <h2 class="h6 fw-semibold text-iua-navy mb-0">Historique récent des décisions (circuit direction)</h2>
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
                        <th>Date</th>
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
                                <td><?= e($row['localisation'] ?: '—') ?></td>
                                <td>
                                    <span class="badge text-bg-<?= e($row['statut_couleur']) ?>">
                                        <?= e($row['statut_libelle']) ?>
                                    </span>
                                </td>
                                <td><?= e($row['valideur_nom'] ?: '—') ?></td>
                                <td class="small text-muted"><?= e($row['valide_le'] ?: $row['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
