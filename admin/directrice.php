<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['directrice_corniche']);
$pdo = Database::getConnection();

$flashSuccess = $_SESSION['dircorniche_success'] ?? null;
$flashError = $_SESSION['dircorniche_error'] ?? null;
unset($_SESSION['dircorniche_success'], $_SESSION['dircorniche_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $signalementId = (int) ($_POST['signalement_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $commentaire = (string) ($_POST['commentaire'] ?? '');

    try {
        if ($action === 'monter_direction') {
            SignalementService::escalateSensitiveByDirectrice($signalementId, $user, $commentaire);
            $_SESSION['dircorniche_success'] = 'Le cas grave a été monté à la Direction IUA pour décision finale.';
        } elseif ($action === 'cloturer_departement') {
            SignalementService::resolveSensitiveByDirectrice($signalementId, $user, $commentaire);
            $_SESSION['dircorniche_success'] = 'Le signalement a été clôturé au niveau du département.';
        }
    } catch (PDOException $e) {
        error_log('[Vigie IUA Directrice] ' . $e->getMessage());
        $_SESSION['dircorniche_error'] = 'Opération impossible pour le moment.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $_SESSION['dircorniche_error'] = $e->getMessage();
    } catch (Throwable $e) {
        error_log('[Vigie IUA Directrice] ' . $e->getMessage());
        $_SESSION['dircorniche_error'] = 'Une erreur technique est survenue.';
    }

    header('Location: ' . app_url('/admin/directrice.php'));
    exit;
}

$stats = SignalementService::getDirectionStats();
$summary = $stats['summary'];

$sensitiveReports = $pdo->query(
    "SELECT s.id, s.reference, s.type_probleme, s.localisation, s.description, s.photo_path, s.photo_mime,
            s.contact_etudiant, s.motif_decision, s.note_intervention, s.created_at, s.escalade_le, s.valide_le,
            st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            ud.nom_complet AS valideur_nom,
            EXISTS(
                SELECT 1 FROM journaux_emails je
                WHERE je.signalement_id = s.id AND je.statut_envoi <> 'echec'
            ) AS email_envoye
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     LEFT JOIN utilisateurs ud ON ud.id = s.valide_par
     WHERE s.est_sensible = 1
     ORDER BY FIELD(st.code, 'confie_direction', 'monte_direction', 'resolu'), s.created_at DESC"
)->fetchAll();

$campusOverview = $pdo->query(
    "SELECT s.reference, s.type_probleme, s.localisation, s.created_at, s.resolu_le,
            st.libelle AS statut_libelle, st.couleur AS statut_couleur
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.est_sensible = 0 AND st.code <> 'rejete_filtre'
     ORDER BY s.created_at DESC
     LIMIT 25"
)->fetchAll();

$pageTitle = 'Espace Directrice — Campus de la Corniche';
$noIndexMeta = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h3 fw-semibold text-iua-deep mb-1">Espace Directrice du Département — Corniche</h1>
        <p class="text-muted mb-0">
            Gestion des signalements sensibles, transmission vers la Direction IUA si nécessaire et suivi du campus.
        </p>
    </div>
</div>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success shadow-sm"><?= e((string) $flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger shadow-sm"><?= e((string) $flashError) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-purple h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Cas sensibles</div>
            <div class="fs-2 fw-bold text-dark"><?= $summary['sensibles'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-blue h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">En cours</div>
            <div class="fs-2 fw-bold text-iua-blue"><?= $summary['en_cours_total'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-success h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Résolus</div>
            <div class="fs-2 fw-bold text-success"><?= $summary['resolus'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="iua-stat-card iua-stat-navy h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Délai moyen de résolution</div>
            <div class="fs-2 fw-bold text-iua-deep">
                <?= $summary['delai_moyen_heures'] !== null ? e((string) $summary['delai_moyen_heures']) . ' h' : '—' ?>
            </div>
        </div>
    </div>
</div>

<div class="iua-card mb-4 overflow-hidden">
    <div class="p-3 px-4 text-white d-flex justify-content-between align-items-center iua-steel-header">
        <div>
            <h2 class="h5 fw-semibold mb-0">Signalements sensibles (Harcèlement &amp; Mauvais comportements)</h2>
            <small class="text-white text-opacity-75">
                Vous pouvez traiter un cas au département ou le faire monter à la Direction IUA pour décision finale.
            </small>
        </div>
        <span class="badge text-bg-light text-dark"><?= count($sensitiveReports) ?></span>
    </div>
    <div class="p-4">
        <?php if (empty($sensitiveReports)): ?>
            <p class="text-muted mb-0">Aucun signalement sensible enregistré pour le moment.</p>
        <?php else: ?>
            <?php foreach ($sensitiveReports as $rep): ?>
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
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <?php if (!empty($rep['email_envoye'])): ?>
                                <span class="badge text-bg-success">E-mail envoyé</span>
                            <?php endif; ?>
                            <span class="badge text-bg-<?= e($rep['statut_couleur']) ?>"><?= e($rep['statut_libelle']) ?></span>
                        </div>
                    </div>

                    <p class="mb-2"><?= nl2br(e($rep['description'])) ?></p>

                    <div class="small text-muted mb-2">
                        Reçu le <?= e($rep['created_at']) ?>
                        · Contact étudiant : <?= e($rep['contact_etudiant'] ?: 'Anonyme (non fourni)') ?>
                    </div>

                    <?php if (!empty($rep['note_intervention'])): ?>
                        <div class="small text-muted mb-2"><strong>Note :</strong> <?= e($rep['note_intervention']) ?></div>
                    <?php endif; ?>

                    <?php if (!empty($rep['motif_decision'])): ?>
                        <div class="alert alert-light border py-2 px-3 small mb-2">
                            <strong>Décision (<?= e($rep['valideur_nom'] ?: 'Direction') ?>) :</strong>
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

                    <?php if ($rep['statut_code'] === 'confie_direction'): ?>
                        <form method="post" action="<?= e(app_url('/admin/directrice.php')) ?>" class="row g-2 align-items-center pt-2 border-top">
                            <?= Csrf::input() ?>
                            <input type="hidden" name="signalement_id" value="<?= (int) $rep['id'] ?>">
                            <div class="col-md-6">
                                <input
                                    type="text"
                                    name="commentaire"
                                    class="form-control form-control-sm"
                                    placeholder="Observation ou compte-rendu (facultatif)"
                                >
                            </div>
                            <div class="col-md-6 d-flex gap-2 justify-content-md-end flex-wrap">
                                <button type="submit" name="action" value="monter_direction" class="btn btn-danger btn-sm">
                                    Faire monter à la Direction
                                </button>
                                <button type="submit" name="action" value="cloturer_departement" class="btn btn-outline-success btn-sm">
                                    Clôturer au département
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="iua-card h-100">
            <div class="iua-card-header">
                <h2 class="h6 fw-semibold text-iua-deep mb-0">Répartition par type de problème</h2>
            </div>
            <div class="p-4">
                <?php if (empty($stats['by_type'])): ?>
                    <p class="text-muted mb-0">Aucune donnée disponible.</p>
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
    </div>

    <div class="col-lg-6">
        <div class="iua-card h-100">
            <div class="iua-card-header">
                <h2 class="h6 fw-semibold text-iua-deep mb-0">Répartition par bâtiment</h2>
            </div>
            <div class="p-4">
                <?php if (empty($stats['by_building'])): ?>
                    <p class="text-muted mb-0">Aucune donnée disponible.</p>
                <?php else: ?>
                    <?php $maxBat = max(1, (int) ($stats['by_building'][0]['total'] ?? 1)); ?>
                    <?php foreach ($stats['by_building'] as $item): ?>
                        <?php
                        $count = (int) $item['total'];
                        $pct = (int) round(($count / $maxBat) * 100);
                        ?>
                        <div class="mb-2">
                            <div class="d-flex justify-content-between small fw-semibold mb-1">
                                <span><?= e($item['batiment']) ?></span>
                                <span><?= $count ?></span>
                            </div>
                            <div class="progress vigie-progress">
                                <div class="progress-bar bg-info" data-pct="<?= $pct ?>"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="iua-card mb-4 overflow-hidden">
    <div class="iua-card-header d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-semibold text-iua-deep mb-0">Alertes e-mail (cas sensibles)</h2>
        <span class="badge text-bg-dark"><?= count($sensitiveReports) ?></span>
    </div>
    <div class="p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Référence</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Notification</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sensitiveReports)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">Aucun cas sensible enregistré.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sensitiveReports as $rep): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($rep['reference']) ?></td>
                                <td><?= e(PROBLEM_TYPES[$rep['type_probleme']]['label'] ?? $rep['type_probleme']) ?></td>
                                <td class="small text-muted"><?= e($rep['created_at']) ?></td>
                                <td>
                                    <span class="badge text-bg-success">E-mail envoyé</span>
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
    <div class="iua-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2 class="h6 fw-semibold text-iua-deep mb-0">État général des signalements du campus (lecture seule)</h2>
            <small class="text-muted">Suivi synthétique des signalements matériels et techniques.</small>
        </div>
        <span class="badge text-bg-primary"><?= count($campusOverview) ?></span>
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
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($campusOverview)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Aucun signalement enregistré.</td></tr>
                    <?php else: ?>
                        <?php foreach ($campusOverview as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($row['reference']) ?></td>
                                <td><?= e(PROBLEM_TYPES[$row['type_probleme']]['label'] ?? $row['type_probleme']) ?></td>
                                <td><?= e($row['localisation']) ?></td>
                                <td>
                                    <span class="badge text-bg-<?= e($row['statut_couleur']) ?>">
                                        <?= e($row['statut_libelle']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= e($row['resolu_le'] ?: $row['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
