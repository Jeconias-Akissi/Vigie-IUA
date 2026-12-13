<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['directrice_corniche']);
$pdo = Database::getConnection();

$stats = SignalementService::getDirectionStats();
$summary = $stats['summary'];

$sensitiveReports = $pdo->query(
    "SELECT s.*, st.libelle AS statut_libelle
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.est_sensible = 1
     ORDER BY s.created_at DESC"
)->fetchAll();

$emailAlerts = $pdo->query(
    "SELECT je.destinataire, je.sujet, je.statut_envoi, je.created_at, s.reference
     FROM journaux_emails je
     INNER JOIN signalements s ON s.id = je.signalement_id
     WHERE s.est_sensible = 1
     ORDER BY je.created_at DESC
     LIMIT 20"
)->fetchAll();

$campusOverview = $pdo->query(
    "SELECT s.reference, s.type_probleme, s.localisation, s.created_at, s.resolu_le,
            st.libelle AS statut_libelle, st.couleur AS statut_couleur,
            uv.nom_complet AS vacataire_nom, s.valide_par
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     LEFT JOIN utilisateurs uv ON uv.id = s.vacataire_id
     WHERE s.est_sensible = 0 AND st.code <> 'rejete_filtre'
     ORDER BY s.created_at DESC
     LIMIT 25"
)->fetchAll();

$pageTitle = 'Espace Directrice — Campus de la Corniche';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h3 fw-semibold text-iua-navy mb-1">Espace Directrice du Département — Corniche</h1>
        <p class="text-muted mb-0">
            Consultation confidentielle et immuable des signalements sensibles, alertes reçues et suivi global du campus.
        </p>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-purple h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Cas sensibles</div>
            <div class="fs-2 fw-bold text-dark"><?= $summary['sensibles'] ?></div>
            <div class="small text-muted">Confidentiels</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">Sérieux reçus</div>
            <div class="fs-2 fw-bold text-iua-navy"><?= $summary['total_serieux'] ?></div>
            <div class="small text-muted">Bloqués filtre : <?= $summary['bloques_filtre'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="iua-stat-card iua-stat-amber h-100 p-3">
            <div class="text-muted small text-uppercase fw-semibold">En attente dir.</div>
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
            <div class="text-muted small text-uppercase fw-semibold">Approuvés</div>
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
</div>

<div class="iua-card mb-4 overflow-hidden">
    <div class="p-3 px-4 text-white d-flex justify-content-between align-items-center iua-navy-header">
        <div>
            <h2 class="h5 fw-semibold mb-0">Signalements sensibles (Harcèlement &amp; Mauvais comportements)</h2>
            <small class="text-white-50">
                Ces signalements ne sont visibles que par la direction et la directrice de la Corniche, et ne peuvent plus être modifiés après envoi.
            </small>
        </div>
        <span class="badge text-bg-light text-dark"><?= count($sensitiveReports) ?></span>
    </div>
    <div class="p-4">
        <?php if (empty($sensitiveReports)): ?>
            <p class="text-muted mb-0">Aucun signalement sensible enregistré pour le moment.</p>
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
                        <span class="badge text-bg-secondary">Confidentiel — Verrouillé</span>
                    </div>

                    <p class="mb-2"><?= nl2br(e($rep['description'])) ?></p>

                    <div class="small text-muted">
                        Reçu le <?= e($rep['created_at']) ?>
                        · Contact étudiant : <?= e($rep['contact_etudiant'] ?: 'Anonyme (non fourni)') ?>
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

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="iua-card h-100">
            <div class="iua-card-header">
                <h2 class="h6 fw-semibold text-iua-navy mb-0">Répartition par type de problème</h2>
            </div>
            <div class="p-4">
                <?php if (empty($stats['by_type'])): ?>
                    <p class="text-muted mb-0">Aucune donnée statistique disponible.</p>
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

    <div class="col-lg-7">
        <div class="iua-card overflow-hidden h-100">
            <div class="iua-card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-semibold text-iua-navy mb-0">Alertes e-mail sur les cas sensibles</h2>
                <span class="badge text-bg-dark"><?= count($emailAlerts) ?></span>
            </div>
            <div class="p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Référence</th>
                                <th>Destinataire</th>
                                <th>Statut d'envoi</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($emailAlerts)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">Aucune alerte e-mail enregistrée.</td></tr>
                            <?php else: ?>
                                <?php foreach ($emailAlerts as $al): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($al['reference']) ?></td>
                                        <td class="small"><?= e($al['destinataire']) ?></td>
                                        <td>
                                            <span class="badge text-bg-<?= $al['statut_envoi'] === 'echec' ? 'danger' : 'success' ?>">
                                                <?= e($al['statut_envoi']) ?>
                                            </span>
                                        </td>
                                        <td class="small text-muted"><?= e($al['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="iua-card overflow-hidden">
    <div class="iua-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h2 class="h6 fw-semibold text-iua-navy mb-0">État général des signalements du campus (lecture seule)</h2>
            <small class="text-muted">Suivi synthétique des signalements matériels et techniques (circuits direction et SG).</small>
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
                        <th>Voie</th>
                        <th>Statut</th>
                        <th>Vacataire</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($campusOverview)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Aucun signalement enregistré.</td></tr>
                    <?php else: ?>
                        <?php foreach ($campusOverview as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($row['reference']) ?></td>
                                <td><?= e(PROBLEM_TYPES[$row['type_probleme']]['label'] ?? $row['type_probleme']) ?></td>
                                <td><?= e($row['localisation'] ?: '—') ?></td>
                                <td class="small">
                                    <?= $row['valide_par'] === null ? 'Circuit SG / En attente' : 'Circuit Direction' ?>
                                </td>
                                <td>
                                    <span class="badge text-bg-<?= e($row['statut_couleur']) ?>">
                                        <?= e($row['statut_libelle']) ?>
                                    </span>
                                </td>
                                <td class="small"><?= e($row['vacataire_nom'] ?: '—') ?></td>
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
