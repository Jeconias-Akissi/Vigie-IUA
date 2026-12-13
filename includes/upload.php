<?php
declare(strict_types=1);

final class UploadService
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function handlePhotoUpload(?array $file): ?string
    {
        if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $error = (int) $file['error'];
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException(
                'La photo dépasse la taille maximale autorisée (' . MAX_PHOTO_SIZE_LABEL . ').'
            );
        }

        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Impossible d\'envoyer la photo. Réessayez avec un autre fichier.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new InvalidArgumentException('Fichier photo invalide.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > MAX_PHOTO_SIZE_BYTES) {
            throw new InvalidArgumentException(
                'La photo ne doit pas dépasser ' . MAX_PHOTO_SIZE_LABEL . '.'
            );
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        if (!array_key_exists($mime, self::ALLOWED_MIMES)) {
            throw new InvalidArgumentException('Format non accepté. Utilisez une image JPG, PNG ou WEBP.');
        }

        if (@getimagesize($tmpPath) === false) {
            throw new InvalidArgumentException('Le fichier envoyé ne semble pas être une image valide.');
        }

        if (!is_dir(UPLOAD_PATH) && !mkdir(UPLOAD_PATH, 0750, true) && !is_dir(UPLOAD_PATH)) {
            throw new RuntimeException('Erreur lors de la préparation du stockage des photos.');
        }

        $filename = 'vigie_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . self::ALLOWED_MIMES[$mime];
        $destination = UPLOAD_PATH . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            throw new RuntimeException('Impossible d\'enregistrer la photo.');
        }

        return $filename;
    }
}
