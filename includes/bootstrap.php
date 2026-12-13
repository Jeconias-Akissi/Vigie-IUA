<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
if (!is_dir(LOG_PATH)) {
    @mkdir(LOG_PATH, 0750, true);
}
ini_set('error_log', LOG_PATH . DIRECTORY_SEPARATOR . 'php_errors.log');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/filtrage.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/signalement_service.php';

if (!headers_sent()) {
    header_remove('X-Powered-By');
    $isApache = stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'Apache') !== false;
    if (!$isApache) {
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header(
            "Content-Security-Policy: default-src 'self'; script-src 'self'; "
            . "style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
            . "img-src 'self' data:; form-action 'self'; frame-ancestors 'self'; base-uri 'self'; object-src 'none';"
        );
    }
}

Auth::startSession();
