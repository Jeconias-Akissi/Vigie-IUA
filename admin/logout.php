<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $user = Auth::user();
    $target = $user !== null
        ? Auth::homeUrlForRole((string) $user['role'])
        : app_url('/admin/login.php');
    header('Location: ' . $target);
    exit;
}

Csrf::requireValid();
Auth::logout();
header('Location: ' . app_url('/admin/login.php'));
exit;
