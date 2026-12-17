<?php
declare(strict_types=1);

$pageTitle = $pageTitle ?? APP_NAME;
$fullTitle = !empty($rawTitle) ? $pageTitle : ($pageTitle . ' — ' . APP_NAME);
$metaDescription = $metaDescription ?? 'Vigie IUA permet aux étudiants du campus de la Corniche (IUA) de signaler pannes et incidents et de suivre leur traitement.';
$canonicalPath = $canonicalPath ?? (strtok((string) ($_SERVER['REQUEST_URI'] ?? '/index.php'), '?') ?: '/index.php');
$canonicalUrl = app_origin_url() . $canonicalPath;
$includeStructuredData = !empty($includeStructuredData);
$currentUser = Auth::user();
$fullWidthLayout = !empty($fullWidthLayout);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($fullTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <?php if (!empty($noIndexMeta)): ?>
        <meta name="robots" content="noindex, nofollow">
    <?php else: ?>
        <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="Vigie IUA">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($fullTitle) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <link rel="icon" type="image/png" href="<?= e(app_url('/img/logo-iua.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(app_url('/vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(app_url('/css/style.css')) ?>">
    <?php if ($includeStructuredData): ?>
        <script type="application/ld+json">
        <?= json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    'name' => 'Vigie IUA',
                    'url' => app_absolute_url('/index.php'),
                    'description' => $metaDescription,
                ],
                [
                    '@type' => 'Organization',
                    'name' => 'Vigie IUA',
                    'url' => app_absolute_url('/index.php'),
                    'logo' => app_absolute_url('/img/logo-iua.png'),
                    'parentOrganization' => [
                        '@type' => 'CollegeOrUniversity',
                        'name' => "Institut Universitaire d'Abidjan",
                    ],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
        </script>
    <?php endif; ?>
</head>
<body class="d-flex flex-column min-vh-100 bg-white">

<div class="iua-utility-bar py-2">
    <div class="container d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <strong>Institut Universitaire d'Abidjan (IUA)</strong> — Campus de la Corniche
        </div>
        <div class="d-flex align-items-center gap-3">
            <span>Vigie IUA · Signalements &amp; Suivi</span>
        </div>
    </div>
</div>

<nav class="navbar navbar-expand-lg iua-navbar sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 py-1" href="<?= e(app_url('/index.php')) ?>">
            <img src="<?= e(app_url('/img/logo-iua.png')) ?>" alt="Logo IUA" class="iua-logo-img">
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
                <li class="nav-item">
                    <a class="nav-link" href="<?= e(app_url('/suivi.php')) ?>">Suivre un signalement</a>
                </li>
                <?php if ($currentUser !== null): ?>
                    <li class="nav-item">
                        <a class="btn btn-iua-primary btn-sm px-3" href="<?= e(Auth::homeUrlForRole((string) $currentUser['role'])) ?>">
                            Espace <?= e(ROLE_LABELS[$currentUser['role']] ?? $currentUser['role']) ?>
                        </a>
                    </li>
                    <?php if ($currentUser['role'] === 'admin'): ?>
                        <li class="nav-item">
                            <a class="btn btn-outline-primary btn-sm" href="<?= e(app_url('/admin/journal_connexions.php')) ?>">
                                Journal connexions
                            </a>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <span class="badge rounded-pill text-bg-light border px-3 py-2 text-iua-deep">
                            <?= e($currentUser['nom_complet']) ?>
                        </span>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-outline-primary btn-sm" href="<?= e(app_url('/admin/changer_mot_de_passe.php')) ?>">Mot de passe</a>
                    </li>
                    <li class="nav-item">
                        <form method="post" action="<?= e(app_url('/admin/logout.php')) ?>" class="d-inline">
                            <?= Csrf::input() ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Déconnexion</button>
                        </form>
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
