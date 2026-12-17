<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole([]);
header('Location: ' . Auth::homeUrlForRole((string) $user['role']));
exit;
