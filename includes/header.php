<?php
declare(strict_types=1);

$pageTitle = $pageTitle ?? APP_NAME;
$currentUser = Auth::user();
$fullWidthLayout = !empty($fullWidthLayout);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(app_url('/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('/css/style.css')) ?>">
</head>
<body class="d-flex flex-column min-vh-100">

<div class="iua-utility-bar py-2">
    <div class="container d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <strong>Institut Universitaire d'Abidjan (IUA)</strong> — Campus de la Corniche
        </div>
        <div class="d-flex align-items-center gap-3">
            <span>Service Vigie · Signalements &amp; Maintenance</span>
        </div>
    </div>
</div>

<nav class="navbar navbar-expand-lg iua-navbar sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 py-1" href="<?= e(app_url('/index.php')) ?>">
            <span class="iua-crest">IUA</span>
            <span>
                <span class="d-block iua-brand-title">Vigie IUA</span>
                <span class="d-block iua-brand-sub">Campus de la Corniche</span>
            </span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#vigieNav" aria-controls="vigieNav" aria-expanded="false" aria-label="Menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="vigieNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-2 mt-2 mt-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(app_url('/index.php')) ?>">Déposer un signalement</a>
                </li>
                <?php if ($currentUser !== null): ?>
                    <li class="nav-item">
                        <a class="btn btn-iua-primary btn-sm px-3" href="<?= e(Auth::homeUrlForRole((string) $currentUser['role'])) ?>">
                            Espace <?= e(ROLE_LABELS[$currentUser['role']] ?? $currentUser['role']) ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <span class="badge rounded-pill text-bg-light border px-3 py-2 text-iua-navy">
                            <?= e($currentUser['nom_complet']) ?>
                        </span>
                    </li>
                    <li class="nav-item">
                        <form method="post" action="<?= e(app_url('/admin/logout.php')) ?>" class="d-inline">
                            <?= Csrf::input() ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Déconnexion</button>
                        </form>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="btn btn-iua-navy btn-sm px-3" href="<?= e(app_url('/admin/login.php')) ?>">
                            Espace Administration
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<?php if ($fullWidthLayout): ?>
<main class="flex-grow-1">
<?php else: ?>
<main class="container py-4 flex-grow-1">
<?php endif; ?>
