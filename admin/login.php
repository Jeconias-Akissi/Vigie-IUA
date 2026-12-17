<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$existingUser = Auth::user();
if ($existingUser === null) {
    Auth::renderNotFound();
}

$target = (int) ($existingUser['doit_changer_mdp'] ?? 0) === 1
    ? app_url('/admin/changer_mot_de_passe.php')
    : Auth::homeUrlForRole((string) $existingUser['role']);
header('Location: ' . $target);
exit;
