<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['direction', 'directrice_corniche', 'surveillant_general']);

$filename = basename((string) ($_GET['file'] ?? ''));
if ($filename === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$/i', $filename)) {
    http_response_code(400);
    exit('Nom de fichier invalide.');
}

$pdo = Database::getConnection();
$stmt = $pdo->prepare(
    'SELECT s.est_sensible, st.code AS statut_code
     FROM signalements s
     INNER JOIN statuts st ON st.id = s.statut_id
     WHERE s.photo_path = :photo
     LIMIT 1'
);
$stmt->execute([':photo' => $filename]);
$sig = $stmt->fetch();

if (!$sig) {
    http_response_code(404);
    exit('Image introuvable.');
}

if ((int) $sig['est_sensible'] === 1 && !in_array($user['role'], ['direction', 'directrice_corniche'], true)) {
    http_response_code(403);
    exit('Accès interdit à cette pièce jointe confidentielle.');
}

if ($user['role'] === 'surveillant_general'
    && !in_array($sig['statut_code'], ['approuve', 'transmis_sg', 'assigne', 'en_cours', 'resolu'], true)) {
    http_response_code(403);
    exit('Accès non autorisé.');
}

$fullPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . $filename;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Fichier absent sur le serveur.');
}

$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mimeMap = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('Cache-Control: private, max-age=300');
readfile($fullPath);
exit;
