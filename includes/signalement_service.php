<?php
declare(strict_types=1);

final class SignalementService
{
    public static function getStatusIdByCode(string $code): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id FROM statuts WHERE code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new RuntimeException('Statut introuvable : ' . $code);
        }
        return (int) $id;
    }

    public static function isSensitiveType(string $type): bool
    {
        return in_array($type, SENSITIVE_TYPES, true);
    }

    public static function createFromStudent(array $input, ?array $photoFile, string $ipHash): array
    {
        $type = trim((string) ($input['type_probleme'] ?? ''));
        $localisation = trim((string) ($input['localisation'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $contact = trim((string) ($input['contact_etudiant'] ?? ''));
        $honeypot = (string) ($input['website'] ?? '');
        $formLoadedAt = (int) ($input['form_loaded_at'] ?? 0);

        $verdict = FiltrageService::evaluer($type, $description, $honeypot, $formLoadedAt, $ipHash);

        if ($verdict['decision'] === 'invalide') {
            return [
                'accepted' => false,
                'reference' => null,
                'circuit' => null,
                'message' => $verdict['motif'],
            ];
        }

        $pdo = Database::getConnection();

        if ($verdict['decision'] === 'quarantaine') {
            $statutRejet = self::getStatusIdByCode('rejete_filtre');
            $ref = self::generateReference();

            $stmt = $pdo->prepare(
                'INSERT INTO signalements
                    (reference, type_probleme, localisation, description, contact_etudiant, est_sensible,
                     statut_id, score_filtrage, motif_filtrage, ip_hash)
                 VALUES
                    (:ref, :type, :loc, :desc, :contact, 0, :statut_id, :score, :motif, :ip_hash)'
            );
            $stmt->execute([
                ':ref' => $ref,
                ':type' => array_key_exists($type, PROBLEM_TYPES) ? $type : 'autre',
                ':loc' => $localisation !== '' ? mb_substr($localisation, 0, 120) : null,
                ':desc' => $description,
                ':contact' => $contact !== '' ? mb_substr($contact, 0, 150) : null,
                ':statut_id' => $statutRejet,
                ':score' => $verdict['score'],
                ':motif' => $verdict['motif'],
                ':ip_hash' => $ipHash,
            ]);

            return [
                'accepted' => false,
                'reference' => null,
                'circuit' => null,
                'message' => 'Votre signalement semble incomplet ou peu sérieux et n\'a pas pu être transmis. Merci de décrire une situation réelle et précise.',
            ];
        }

        $photoFilename = UploadService::handlePhotoUpload($photoFile);
        $estSensible = self::isSensitiveType($type) ? 1 : 0;
        $circuit = $estSensible === 1
            ? 'direction'
            : (string) ($verdict['circuit_effectif'] ?? (PROBLEM_TYPES[$type]['circuit'] ?? 'direction'));
        $promuDirection = !empty($verdict['promu_direction']);

        if ($estSensible === 1) {
            $statutCode = 'confie_direction';
            $histCommentaire = 'Signalement sensible transmis directement à la direction (immuable).';
        } elseif ($circuit === 'sg') {
            $statutCode = 'transmis_sg';
            $histCommentaire = 'Signalement validé par le filtrage et transmis directement au surveillant général.';
        } else {
            $statutCode = 'en_attente';
            $histCommentaire = $promuDirection
                ? 'Signalement promu vers la direction suite à la détection de mots-clés critiques.'
                : 'Signalement validé par le filtrage automatique et transmis à la direction.';
        }

        $statutId = self::getStatusIdByCode($statutCode);
        $reference = self::generateReference();

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO signalements
                    (reference, type_probleme, localisation, description, photo_path, contact_etudiant,
                     est_sensible, statut_id, score_filtrage, motif_filtrage, ip_hash)
                 VALUES
                    (:ref, :type, :loc, :desc, :photo, :contact,
                     :sensible, :statut_id, :score, :motif, :ip_hash)'
            );
            $stmt->execute([
                ':ref' => $reference,
                ':type' => $type,
                ':loc' => $localisation !== '' ? mb_substr($localisation, 0, 120) : null,
                ':desc' => $description,
                ':photo' => $photoFilename,
                ':contact' => $contact !== '' ? mb_substr($contact, 0, 150) : null,
                ':sensible' => $estSensible,
                ':statut_id' => $statutId,
                ':score' => $verdict['score'],
                ':motif' => $verdict['motif'],
                ':ip_hash' => $ipHash,
            ]);

            $signalementId = (int) $pdo->lastInsertId();
            self::addHistory($pdo, $signalementId, null, $statutId, null, $histCommentaire);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($photoFilename !== null) {
                @unlink(UPLOAD_PATH . DIRECTORY_SEPARATOR . $photoFilename);
            }
            throw $e;
        }

        $created = self::findByIdForDirection($signalementId);
        if ($created !== null) {
            if ($estSensible === 1) {
                MailService::sendSensitiveReportAlert($created);
            } elseif ($statutCode === 'transmis_sg') {
                MailService::sendDirectSgNotification($created);
            }
        }

        $confirmationMsg = $statutCode === 'transmis_sg'
            ? 'Merci d\'avoir contacté Vigie. Votre signalement a bien été transmis directement au surveillant général pour prise en charge.'
            : 'Merci d\'avoir contacté Vigie. Votre signalement a bien été envoyé à la direction pour approbation.';

        return [
            'accepted' => true,
            'reference' => $reference,
            'circuit' => $circuit,
            'message' => $confirmationMsg,
        ];
    }

    public static function decideByDirection(
        int $signalementId,
        string $decision,
        array $directionUser,
        string $motif = ''
    ): void {
        if (!in_array($decision, ['approuve', 'refuse'], true)) {
            throw new InvalidArgumentException('Décision invalide.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*, st.code AS statut_code
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $signalementId]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('Signalement introuvable.');
        }
        if ((int) $row['est_sensible'] === 1) {
            throw new RuntimeException('Les signalements sensibles ne peuvent plus être modifiés une fois envoyés.');
        }
        if ($row['statut_code'] !== 'en_attente') {
            throw new RuntimeException('Ce signalement a déjà été traité ou ne relève pas de la file d\'approbation.');
        }

        $nouveauStatutId = self::getStatusIdByCode($decision);
        $motifClean = trim($motif);
        $commentaire = ($decision === 'approuve' ? 'Approuvé par la direction' : 'Refusé par la direction')
            . ($motifClean !== '' ? ' : ' . $motifClean : '.');

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET statut_id = :nouveau_statut,
                     motif_decision = :motif,
                     valide_par = :valide_par,
                     valide_le = NOW()
                 WHERE id = :id AND est_sensible = 0'
            );
            $upd->execute([
                ':nouveau_statut' => $nouveauStatutId,
                ':motif' => $motifClean !== '' ? $motifClean : null,
                ':valide_par' => (int) $directionUser['id'],
                ':id' => $signalementId,
            ]);

            self::addHistory($pdo, $signalementId, (int) $row['statut_id'], $nouveauStatutId, (int) $directionUser['id'], $commentaire);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($decision === 'approuve') {
            $updated = self::findByIdForDirection($signalementId);
            if ($updated !== null) {
                MailService::sendApprovalNotification($updated, (string) $directionUser['nom_complet']);
            }
        }
    }

    public static function assignVacataire(
        int $signalementId,
        int $vacataireId,
        array $surveillantUser,
        string $note = ''
    ): void {
        $pdo = Database::getConnection();

        $vacStmt = $pdo->prepare(
            "SELECT id, nom_complet FROM utilisateurs WHERE id = :id AND role = 'vacataire' AND actif = 1 LIMIT 1"
        );
        $vacStmt->execute([':id' => $vacataireId]);
        $vacataire = $vacStmt->fetch();
        if (!$vacataire) {
            throw new RuntimeException('Le vacataire sélectionné est introuvable ou désactivé.');
        }

        $sigStmt = $pdo->prepare(
            'SELECT s.*, st.code AS statut_code
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.id = :id AND s.est_sensible = 0
             LIMIT 1'
        );
        $sigStmt->execute([':id' => $signalementId]);
        $sig = $sigStmt->fetch();
        if (!$sig) {
            throw new RuntimeException('Signalement introuvable ou confidentiel.');
        }

        if (!in_array($sig['statut_code'], ['approuve', 'transmis_sg', 'assigne', 'en_cours'], true)) {
            throw new RuntimeException('Ce signalement ne peut pas être confié à un vacataire à ce stade.');
        }

        $assigneStatutId = self::getStatusIdByCode('assigne');
        $noteClean = trim($note);
        $commentaire = 'Confié au vacataire ' . $vacataire['nom_complet'] . ($noteClean !== '' ? ' — ' . $noteClean : '');

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET vacataire_id = :vacataire_id,
                     surveillant_id = :surveillant_id,
                     statut_id = :statut_id,
                     assigne_le = NOW(),
                     note_intervention = COALESCE(:note, note_intervention)
                 WHERE id = :id AND est_sensible = 0'
            );
            $upd->execute([
                ':vacataire_id' => $vacataireId,
                ':surveillant_id' => (int) $surveillantUser['id'],
                ':statut_id' => $assigneStatutId,
                ':note' => $noteClean !== '' ? $noteClean : null,
                ':id' => $signalementId,
            ]);

            self::addHistory($pdo, $signalementId, (int) $sig['statut_id'], $assigneStatutId, (int) $surveillantUser['id'], $commentaire);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function updateProgress(
        int $signalementId,
        string $nouveauCode,
        array $actorUser,
        string $note = ''
    ): void {
        if ($actorUser['role'] !== 'surveillant_general') {
            throw new RuntimeException('Cette action est réservée au surveillant général.');
        }

        if (!in_array($nouveauCode, ['assigne', 'en_cours', 'resolu'], true)) {
            throw new InvalidArgumentException('Statut d\'avancement invalide.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*, st.code AS statut_code
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.id = :id AND s.est_sensible = 0
             LIMIT 1'
        );
        $stmt->execute([':id' => $signalementId]);
        $sig = $stmt->fetch();

        if (!$sig) {
            throw new RuntimeException('Signalement introuvable.');
        }
        if (!in_array($sig['statut_code'], ['approuve', 'transmis_sg', 'assigne', 'en_cours', 'resolu'], true)) {
            throw new RuntimeException('Ce signalement ne peut pas être suivi à ce stade.');
        }

        $nouveauStatutId = self::getStatusIdByCode($nouveauCode);
        $noteClean = trim($note);
        $commentaire = $noteClean !== '' ? $noteClean : ('Statut mis à jour : ' . $nouveauCode);

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET statut_id = :statut_id,
                     surveillant_id = COALESCE(surveillant_id, :surveillant_id),
                     note_intervention = COALESCE(:note, note_intervention),
                     resolu_le = CASE WHEN :code_res = \'resolu\' THEN NOW() ELSE resolu_le END
                 WHERE id = :id AND est_sensible = 0'
            );
            $upd->execute([
                ':statut_id' => $nouveauStatutId,
                ':surveillant_id' => (int) $actorUser['id'],
                ':note' => $noteClean !== '' ? $noteClean : null,
                ':code_res' => $nouveauCode,
                ':id' => $signalementId,
            ]);

            self::addHistory($pdo, $signalementId, (int) $sig['statut_id'], $nouveauStatutId, (int) $actorUser['id'], $commentaire);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function findByIdForDirection(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.*, st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur,
                    uv.nom_complet AS vacataire_nom, us.nom_complet AS surveillant_nom, ud.nom_complet AS valideur_nom
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             LEFT JOIN utilisateurs uv ON uv.id = s.vacataire_id
             LEFT JOIN utilisateurs us ON us.id = s.surveillant_id
             LEFT JOIN utilisateurs ud ON ud.id = s.valide_par
             WHERE s.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getDirectionStats(): array
    {
        $pdo = Database::getConnection();

        $summary = $pdo->query(
            "SELECT
                SUM(CASE WHEN st.code <> 'rejete_filtre' THEN 1 ELSE 0 END) AS total_serieux,
                SUM(CASE WHEN st.code = 'en_attente' THEN 1 ELSE 0 END) AS en_attente,
                SUM(CASE WHEN st.code = 'transmis_sg' THEN 1 ELSE 0 END) AS transmis_sg,
                SUM(CASE WHEN s.est_sensible = 0 AND s.valide_par IS NULL AND st.code IN ('transmis_sg', 'assigne', 'en_cours', 'resolu') THEN 1 ELSE 0 END) AS total_circuit_sg,
                SUM(CASE WHEN s.valide_par IS NOT NULL AND st.code IN ('approuve', 'assigne', 'en_cours', 'resolu') THEN 1 ELSE 0 END) AS approuves,
                SUM(CASE WHEN st.code = 'refuse' THEN 1 ELSE 0 END) AS refuses,
                SUM(CASE WHEN st.code = 'resolu' THEN 1 ELSE 0 END) AS resolus,
                SUM(CASE WHEN s.est_sensible = 1 THEN 1 ELSE 0 END) AS sensibles,
                SUM(CASE WHEN st.code = 'rejete_filtre' THEN 1 ELSE 0 END) AS bloques_filtre,
                AVG(CASE WHEN st.code = 'resolu' AND s.resolu_le IS NOT NULL THEN TIMESTAMPDIFF(HOUR, s.created_at, s.resolu_le) ELSE NULL END) AS delai_moyen_heures,
                AVG(CASE WHEN st.code = 'resolu' AND s.resolu_le IS NOT NULL AND s.valide_par IS NULL THEN TIMESTAMPDIFF(HOUR, s.created_at, s.resolu_le) ELSE NULL END) AS delai_moyen_sg_heures
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id"
        )->fetch() ?: [];

        $byType = $pdo->query(
            "SELECT s.type_probleme, COUNT(*) AS total
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE st.code <> 'rejete_filtre'
             GROUP BY s.type_probleme
             ORDER BY total DESC"
        )->fetchAll();

        return [
            'summary' => [
                'total_serieux' => (int) ($summary['total_serieux'] ?? 0),
                'en_attente' => (int) ($summary['en_attente'] ?? 0),
                'transmis_sg' => (int) ($summary['transmis_sg'] ?? 0),
                'total_circuit_sg' => (int) ($summary['total_circuit_sg'] ?? 0),
                'approuves' => (int) ($summary['approuves'] ?? 0),
                'refuses' => (int) ($summary['refuses'] ?? 0),
                'resolus' => (int) ($summary['resolus'] ?? 0),
                'sensibles' => (int) ($summary['sensibles'] ?? 0),
                'bloques_filtre' => (int) ($summary['bloques_filtre'] ?? 0),
                'delai_moyen_heures' => $summary['delai_moyen_heures'] !== null ? round((float) $summary['delai_moyen_heures'], 1) : null,
                'delai_moyen_sg_heures' => $summary['delai_moyen_sg_heures'] !== null ? round((float) $summary['delai_moyen_sg_heures'], 1) : null,
            ],
            'by_type' => $byType,
        ];
    }

    private static function addHistory(
        PDO $pdo,
        int $signalementId,
        ?int $ancienStatutId,
        int $nouveauStatutId,
        ?int $userId,
        string $commentaire
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO historique_statuts (signalement_id, ancien_statut_id, nouveau_statut_id, utilisateur_id, commentaire)
             VALUES (:sid, :ancien, :nouveau, :uid, :commentaire)'
        );
        $stmt->execute([
            ':sid' => $signalementId,
            ':ancien' => $ancienStatutId,
            ':nouveau' => $nouveauStatutId,
            ':uid' => $userId,
            ':commentaire' => $commentaire,
        ]);
    }

    private static function generateReference(): string
    {
        return 'VIG-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}
