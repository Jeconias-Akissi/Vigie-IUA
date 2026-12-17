<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['admin']);
$pdo = Database::getConnection();

Auth::purgeOldLoginLogs($pdo);

$filtre = (string) ($_GET['resultat'] ?? 'tous');
if (!in_array($filtre, ['tous', 'reussite', 'echec'], true)) {
    $filtre = 'tous';
}
$recherche = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];

if ($filtre === 'reussite') {
    $where[] = 'j.reussite = 1';
} elseif ($filtre === 'echec') {
    $where[] = 'j.reussite = 0';
}

if ($recherche !== '') {
    $where[] = '(j.compte LIKE :q OR j.adresse_ip LIKE :q)';
    $params[':q'] = '%' . $recherche . '%';
}

$sql = 'SELECT j.id, j.compte, j.adresse_ip, j.reussite, j.motif, j.created_at,
               u.nom_complet, u.role
        FROM journal_connexions j
        LEFT JOIN utilisateurs u ON u.id = j.utilisateur_id';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY j.created_at DESC, j.id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN reussite = 1 THEN 1 ELSE 0 END) AS reussites,
        SUM(CASE WHEN reussite = 0 THEN 1 ELSE 0 END) AS echecs,
        SUM(CASE WHEN reussite = 0 AND motif = 'Bloqué (verrouillage 15 min)' THEN 1 ELSE 0 END) AS verrouillages
     FROM journal_connexions"
)->fetch() ?: [];

$pageTitle = 'Journal des connexions';
$noIndexMeta = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h1 class="h3 fw-semibold text-iua-deep mb-1">Administration — Journal des connexions</h1>
        <p class="text-muted mb-0">
            Historique des tentatives de connexion du personnel (conservation automatique limitée à 6 mois).
        </p>
    </div>
</div>

<ul class="nav nav-pills mb-4 gap-2">
    <li class="nav-item">
        <a class="nav-link bg-white border" href="<?= e(app_url('/admin/comptes.php')) ?>">Gestion des comptes</a>
    </li>
    <li class="nav-item">
        <a class="nav-link active" href="<?= e(app_url('/admin/journal_connexions.php')) ?>">Journal des connexions</a>
    </li>
</ul>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-blue p-3">
            <div class="text-muted small text-uppercase fw-semibold">Total (6 mois)</div>
            <div class="fs-2 fw-bold text-iua-blue"><?= (int) ($stats['total'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-success p-3">
            <div class="text-muted small text-uppercase fw-semibold">Réussites</div>
            <div class="fs-2 fw-bold text-success"><?= (int) ($stats['reussites'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-amber p-3">
            <div class="text-muted small text-uppercase fw-semibold">Échecs</div>
            <div class="fs-2 fw-bold text-danger"><?= (int) ($stats['echecs'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="iua-stat-card iua-stat-navy p-3">
            <div class="text-muted small text-uppercase fw-semibold">Blocages 15 min</div>
            <div class="fs-2 fw-bold text-iua-deep"><?= (int) ($stats['verrouillages'] ?? 0) ?></div>
        </div>
    </div>
</div>

<div class="iua-card overflow-hidden">
    <div class="iua-card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="btn-group btn-group-sm" role="group" aria-label="Filtrer par résultat">
            <a class="btn <?= $filtre === 'tous' ? 'btn-iua-primary' : 'btn-outline-secondary' ?>"
               href="<?= e(app_url('/admin/journal_connexions.php?resultat=tous' . ($recherche !== '' ? '&q=' . urlencode($recherche) : ''))) ?>">
                Tous
            </a>
            <a class="btn <?= $filtre === 'reussite' ? 'btn-success' : 'btn-outline-secondary' ?>"
               href="<?= e(app_url('/admin/journal_connexions.php?resultat=reussite' . ($recherche !== '' ? '&q=' . urlencode($recherche) : ''))) ?>">
                Réussites
            </a>
            <a class="btn <?= $filtre === 'echec' ? 'btn-danger' : 'btn-outline-secondary' ?>"
               href="<?= e(app_url('/admin/journal_connexions.php?resultat=echec' . ($recherche !== '' ? '&q=' . urlencode($recherche) : ''))) ?>">
                Échecs
            </a>
        </div>

        <form method="get" action="<?= e(app_url('/admin/journal_connexions.php')) ?>" class="d-flex gap-2">
            <input type="hidden" name="resultat" value="<?= e($filtre) ?>">
            <input
                type="search"
                class="form-control form-control-sm"
                name="q"
                value="<?= e($recherche) ?>"
                placeholder="Compte ou adresse IP..."
            >
            <button type="submit" class="btn btn-sm btn-outline-primary">Filtrer</button>
        </form>
    </div>

    <div class="p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Date et heure</th>
                        <th>Compte</th>
                        <th>Adresse IP</th>
                        <th>Résultat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">
                                Aucune tentative de connexion enregistrée pour ce filtre.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="small text-muted text-nowrap"><?= e($log['created_at']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($log['compte']) ?></div>
                                    <?php if (!empty($log['nom_complet'])): ?>
                                        <div class="small text-muted">
                                            <?= e($log['nom_complet']) ?>
                                            <?php if (!empty($log['role'])): ?>
                                                — <?= e(ROLE_LABELS[$log['role']] ?? $log['role']) ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= e($log['adresse_ip']) ?></code></td>
                                <td>
                                    <?php if ((int) $log['reussite'] === 1): ?>
                                        <span class="badge text-bg-success">Réussite</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-danger">Échec</span>
                                    <?php endif; ?>
                                    <?php if (!empty($log['motif'])): ?>
                                        <span class="small text-muted ms-1"><?= e($log['motif']) ?></span>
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
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
