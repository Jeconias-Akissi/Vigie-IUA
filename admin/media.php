<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = Auth::requireRole(['direction', 'directrice_corniche', 'surveillant_general']);
$pdo = Database::getConnection();

$sigId = (int) ($_GET['id'] ?? 0);
$filename = basename((string) ($_GET['file'] ?? ''));

$sig = null;
if ($sigId > 0) {
    $stmt = $pdo->prepare(
        'SELECT s.est_sensible, s.photo_data, s.photo_mime, s.photo_path, st.code AS statut_code
         FROM signalements s
         INNER JOIN statuts st ON st.id = s.statut_id
         WHERE s.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $sigId]);
    $sig = $stmt->fetch();
} elseif ($filename !== '' && preg_match('/^[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$/i', $filename)) {
    $stmt = $pdo->prepare(
        'SELECT s.est_sensible, s.photo_data, s.photo_mime, s.photo_path, st.code AS statut_code
         FROM signalements s
         INNER JOIN statuts st ON st.id = s.statut_id
         WHERE s.photo_path = :photo
         LIMIT 1'
    );
    $stmt->execute([':photo' => $filename]);
    $sig = $stmt->fetch();
} else {
    http_response_code(400);
    exit('Paramètre image invalide.');
}

if (!$sig) {
    http_response_code(404);
    exit('Image introuvable.');
}

if ((int) $sig['est_sensible'] === 1 && !in_array($user['role'], ['direction', 'directrice_corniche'], true)) {
    http_response_code(403);
    exit('Accès interdit à cette pièce jointe confidentielle.');
}

if ($user['role'] === 'surveillant_general'
    && !in_array($sig['statut_code'], ['approuve', 'transmis_sg', 'bien_recu', 'en_cours', 'resolu', 'non_resolu'], true)) {
    http_response_code(403);
    exit('Accès non autorisé.');
}

if (!empty($sig['photo_data'])) {
    $mime = !empty($sig['photo_mime']) ? (string) $sig['photo_mime'] : 'image/jpeg';
    $data = is_resource($sig['photo_data']) ? stream_get_contents($sig['photo_data']) : (string) $sig['photo_data'];
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) strlen($data));
    header('Cache-Control: private, max-age=300');
    echo $data;
    exit;
}

if (!empty($sig['photo_path'])) {
    $fullPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . basename((string) $sig['photo_path']);
    if (is_file($fullPath)) {
        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . (string) filesize($fullPath));
        header('Cache-Control: private, max-age=300');
        readfile($fullPath);
        exit;
    }
}

http_response_code(404);
exit('Photo indisponible.');
