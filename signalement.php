<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('/index.php'));
    exit;
}

Csrf::requireValid();

$localisation = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['localisation'] ?? '')) ?? '');
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$ipHash = hash('sha256', IP_HASH_SALT . $ip);

if (mb_strlen($localisation, 'UTF-8') < 3) {
    $result = [
        'accepted' => false,
        'reference' => null,
        'circuit' => null,
        'message' => 'La localisation (bâtiment et salle) est obligatoire.',
    ];
} else {
    try {
        $result = SignalementService::createFromStudent(
            $_POST,
            $_FILES['photo'] ?? null,
            $ipHash
        );
    } catch (InvalidArgumentException $e) {
        $result = [
            'accepted' => false,
            'reference' => null,
            'circuit' => null,
            'message' => $e->getMessage(),
        ];
    } catch (Throwable $e) {
        error_log('[Vigie IUA Signalement] ' . $e->getMessage());
        $result = [
            'accepted' => false,
            'reference' => null,
            'circuit' => null,
            'message' => 'Une erreur technique est survenue lors de l\'enregistrement. Veuillez réessayer ultérieurement.',
        ];
    }
}

if (!$result['accepted']) {
    $_SESSION['form_error'] = $result['message'];
    $_SESSION['form_old'] = [
        'type_probleme' => (string) ($_POST['type_probleme'] ?? ''),
        'localisation' => (string) ($_POST['localisation'] ?? ''),
        'description' => (string) ($_POST['description'] ?? ''),
        'contact_etudiant' => (string) ($_POST['contact_etudiant'] ?? ''),
    ];
    header('Location: ' . app_url('/index.php'));
    exit;
}

$_SESSION['confirmation'] = [
    'reference' => $result['reference'],
    'message' => $result['message'],
    'circuit' => $result['circuit'] ?? 'direction',
    'sensible' => SignalementService::isSensitiveType((string) ($_POST['type_probleme'] ?? '')),
];

header('Location: ' . app_url('/confirmation.php'));
exit;
