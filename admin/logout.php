<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::user();
if ($user === null) {
    Auth::renderNotFound();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . Auth::homeUrlForRole((string) $user['role']));
    exit;
}

Csrf::requireValid();
Auth::logout();

$redirect = secret_login_slug() !== ''
    ? secret_login_url() . '?logged_out=1'
    : app_url('/index.php');
header('Location: ' . $redirect);
exit;
