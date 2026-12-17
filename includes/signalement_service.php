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
        $localisation = trim(preg_replace('/\s+/u', ' ', (string) ($input['localisation'] ?? '')) ?? '');
        $description = trim((string) ($input['description'] ?? ''));
        $contact = trim((string) ($input['contact_etudiant'] ?? ''));
        $honeypot = (string) ($input['website'] ?? '');
        $formLoadedAt = (int) ($input['form_loaded_at'] ?? 0);

        if (mb_strlen($localisation, 'UTF-8') < 3) {
            return [
                'accepted' => false,
                'reference' => null,
                'circuit' => null,
                'message' => 'Veuillez préciser la localisation (bâtiment et salle).',
            ];
        }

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
                ':loc' => mb_substr($localisation, 0, 120),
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

        $photo = UploadService::handlePhotoUpload($photoFile);
        $estSensible = self::isSensitiveType($type) ? 1 : 0;
        $circuit = $estSensible === 1
            ? 'direction'
            : (string) ($verdict['circuit_effectif'] ?? (PROBLEM_TYPES[$type]['circuit'] ?? 'direction'));
        $promuDirection = !empty($verdict['promu_direction']);

        if ($estSensible === 1) {
            $statutCode = 'confie_direction';
            $histCommentaire = 'Signalement sensible transmis à la Directrice de la Corniche.';
        } elseif ($circuit === 'sg') {
            $statutCode = 'transmis_sg';
            $histCommentaire = 'Signalement transmis directement au surveillant général.';
        } else {
            $statutCode = 'en_attente';
            $histCommentaire = $promuDirection
                ? 'Signalement promu vers la direction suite à la détection de mots-clés critiques.'
                : 'Signalement transmis à la direction pour approbation.';
        }

        $statutId = self::getStatusIdByCode($statutCode);
        $reference = self::generateReference();

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO signalements
                    (reference, type_probleme, localisation, description, photo_path, photo_data, photo_mime,
                     contact_etudiant, est_sensible, statut_id, score_filtrage, motif_filtrage, ip_hash)
                 VALUES
                    (:ref, :type, :loc, :desc, :photo_path, :photo_data, :photo_mime,
                     :contact, :sensible, :statut_id, :score, :motif, :ip_hash)'
            );

            $stmt->bindValue(':ref', $reference, PDO::PARAM_STR);
            $stmt->bindValue(':type', $type, PDO::PARAM_STR);
            $stmt->bindValue(':loc', mb_substr($localisation, 0, 120), PDO::PARAM_STR);
            $stmt->bindValue(':desc', $description, PDO::PARAM_STR);
            $stmt->bindValue(':photo_path', $photo['name'] ?? null, $photo !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':photo_data', $photo['data'] ?? null, $photo !== null ? PDO::PARAM_LOB : PDO::PARAM_NULL);
            $stmt->bindValue(':photo_mime', $photo['mime'] ?? null, $photo !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':contact', $contact !== '' ? mb_substr($contact, 0, 150) : null, $contact !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':sensible', $estSensible, PDO::PARAM_INT);
            $stmt->bindValue(':statut_id', $statutId, PDO::PARAM_INT);
            $stmt->bindValue(':score', (int) $verdict['score'], PDO::PARAM_INT);
            $stmt->bindValue(':motif', $verdict['motif'], PDO::PARAM_STR);
            $stmt->bindValue(':ip_hash', $ipHash, PDO::PARAM_STR);
            $stmt->execute();

            $signalementId = (int) $pdo->lastInsertId();
            self::addHistory($pdo, $signalementId, null, $statutId, null, $histCommentaire);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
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
            'SELECT s.id, s.est_sensible, s.statut_id, st.code AS statut_code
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
            throw new RuntimeException('Utilisez la décision spécifique aux cas graves montés.');
        }
        if ($row['statut_code'] !== 'en_attente') {
            throw new RuntimeException('Ce signalement a déjà été traité ou ne relève pas de la file d\'approbation.');
        }

        $nouveauStatutId = self::getStatusIdByCode($decision);
        $motifClean = trim($motif);
        $commentaire = ($decision === 'approuve' ? 'Approuvé par ' : 'Refusé par ')
            . $directionUser['nom_complet']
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

    public static function escalateSensitiveByDirectrice(
        int $signalementId,
        array $directriceUser,
        string $note = ''
    ): void {
        if ($directriceUser['role'] !== 'directrice_corniche') {
            throw new RuntimeException('Action réservée à la Directrice de la Corniche.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.id, s.est_sensible, s.statut_id, st.code AS statut_code
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.id = :id AND s.est_sensible = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $signalementId]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('Signalement sensible introuvable.');
        }
        if ($row['statut_code'] !== 'confie_direction') {
            throw new RuntimeException('Ce signalement a déjà été monté à la Direction ou clôturé.');
        }

        $monteStatutId = self::getStatusIdByCode('monte_direction');
        $noteClean = trim($note);
        $commentaire = 'Monté à la Direction par ' . $directriceUser['nom_complet']
            . ($noteClean !== '' ? ' : ' . $noteClean : '.');

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET statut_id = :statut_id,
                     escalade_par = :escalade_par,
                     escalade_le = NOW(),
                     note_intervention = COALESCE(:note, note_intervention)
                 WHERE id = :id AND est_sensible = 1'
            );
            $upd->execute([
                ':statut_id' => $monteStatutId,
                ':escalade_par' => (int) $directriceUser['id'],
                ':note' => $noteClean !== '' ? $noteClean : null,
                ':id' => $signalementId,
            ]);

            self::addHistory($pdo, $signalementId, (int) $row['statut_id'], $monteStatutId, (int) $directriceUser['id'], $commentaire);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $updated = self::findByIdForDirection($signalementId);
        if ($updated !== null) {
            MailService::sendSensitiveEscalationNotification($updated, (string) $directriceUser['nom_complet']);
        }
    }

    public static function resolveSensitiveByDirectrice(
        int $signalementId,
        array $directriceUser,
        string $motif = ''
    ): void {
        if ($directriceUser['role'] !== 'directrice_corniche') {
            throw new RuntimeException('Action réservée à la Directrice de la Corniche.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.id, s.est_sensible, s.statut_id, st.code AS statut_code
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.id = :id AND s.est_sensible = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $signalementId]);
        $row = $stmt->fetch();

        if (!$row || $row['statut_code'] !== 'confie_direction') {
            throw new RuntimeException('Ce signalement ne peut plus être clôturé directement.');
        }

        $resoluStatutId = self::getStatusIdByCode('resolu');
        $motifClean = trim($motif);
        $decisionTexte = 'Traité par la Directrice de la Corniche'
            . ($motifClean !== '' ? ' : ' . $motifClean : '.');

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET statut_id = :statut_id,
                     motif_decision = :motif,
                     valide_par = :valide_par,
                     valide_le = NOW(),
                     resolu_le = NOW()
                 WHERE id = :id AND est_sensible = 1'
            );
            $upd->execute([
                ':statut_id' => $resoluStatutId,
                ':motif' => $decisionTexte,
                ':valide_par' => (int) $directriceUser['id'],
                ':id' => $signalementId,
            ]);

            self::addHistory($pdo, $signalementId, (int) $row['statut_id'], $resoluStatutId, (int) $directriceUser['id'], $decisionTexte);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function decideSensitiveByDirection(
        int $signalementId,
        string $mesure,
        array $directionUser,
        string $motif = ''
    ): void {
        if ($directionUser['role'] !== 'direction') {
            throw new RuntimeException('Décision finale réservée à la Direction IUA.');
        }

        if (!array_key_exists($mesure, SENSITIVE_MEASURES)) {
            throw new InvalidArgumentException('Veuillez choisir une mesure valide.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.id, s.est_sensible, s.statut_id, st.code AS statut_code
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.id = :id AND s.est_sensible = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => $signalementId]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new RuntimeException('Signalement sensible introuvable.');
        }
        if ($row['statut_code'] !== 'monte_direction') {
            throw new RuntimeException('Seuls les cas graves montés par la Directrice peuvent recevoir une décision finale ici.');
        }

        $resoluStatutId = self::getStatusIdByCode('resolu');
        $motifClean = trim($motif);
        $mesureLabel = SENSITIVE_MEASURES[$mesure];
        $decisionTexte = $mesureLabel . ($motifClean !== '' ? ' — ' . $motifClean : '');
        $commentaire = 'Décision finale (' . $directionUser['nom_complet'] . ') : ' . $decisionTexte;

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET statut_id = :statut_id,
                     motif_decision = :motif,
                     valide_par = :valide_par,
                     valide_le = NOW(),
                     resolu_le = NOW()
                 WHERE id = :id AND est_sensible = 1'
            );
            $upd->execute([
                ':statut_id' => $resoluStatutId,
                ':motif' => $decisionTexte,
                ':valide_par' => (int) $directionUser['id'],
                ':id' => $signalementId,
            ]);

            self::addHistory($pdo, $signalementId, (int) $row['statut_id'], $resoluStatutId, (int) $directionUser['id'], $commentaire);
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

        if (!in_array($nouveauCode, ['bien_recu', 'en_cours', 'resolu', 'non_resolu'], true)) {
            throw new InvalidArgumentException('Statut d\'avancement invalide.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.id, s.est_sensible, s.statut_id, st.code AS statut_code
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
        if (!in_array($sig['statut_code'], ['approuve', 'transmis_sg', 'bien_recu', 'en_cours', 'resolu', 'non_resolu'], true)) {
            throw new RuntimeException('Ce signalement ne peut pas être suivi à ce stade.');
        }

        $nouveauStmt = $pdo->prepare('SELECT id, libelle FROM statuts WHERE code = :code LIMIT 1');
        $nouveauStmt->execute([':code' => $nouveauCode]);
        $nouveauStatut = $nouveauStmt->fetch();
        if (!$nouveauStatut) {
            throw new RuntimeException('Statut introuvable : ' . $nouveauCode);
        }

        $nouveauStatutId = (int) $nouveauStatut['id'];
        $noteClean = trim($note);
        $commentaire = $nouveauStatut['libelle'] . ($noteClean !== '' ? ' — ' . $noteClean : '');

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE signalements
                 SET statut_id = :statut_id,
                     surveillant_id = COALESCE(surveillant_id, :surveillant_id),
                     note_intervention = COALESCE(:note, note_intervention),
                     resolu_le = CASE WHEN :code_res = \'resolu\' THEN NOW() ELSE NULL END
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
            'SELECT s.id, s.reference, s.type_probleme, s.localisation, s.description, s.photo_path, s.photo_mime,
                    s.contact_etudiant, s.est_sensible, s.statut_id, s.score_filtrage, s.motif_filtrage,
                    s.motif_decision, s.note_intervention, s.escalade_par, s.escalade_le,
                    s.valide_par, s.valide_le, s.surveillant_id, s.resolu_le, s.created_at,
                    st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur,
                    us.nom_complet AS surveillant_nom, ud.nom_complet AS valideur_nom, ue.nom_complet AS escaladeur_nom
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             LEFT JOIN utilisateurs us ON us.id = s.surveillant_id
             LEFT JOIN utilisateurs ud ON ud.id = s.valide_par
             LEFT JOIN utilisateurs ue ON ue.id = s.escalade_par
             WHERE s.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findPublicTracking(string $reference): ?array
    {
        $ref = strtoupper(trim($reference));
        if ($ref === '' || !preg_match('/^VIG-[0-9]{8}-[A-F0-9]{6}$/', $ref)) {
            return null;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT s.reference, s.type_probleme, s.localisation, s.est_sensible, s.created_at, s.resolu_le,
                    st.code AS statut_code, st.libelle AS statut_libelle, st.couleur AS statut_couleur
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE s.reference = :ref
               AND st.code <> 'rejete_filtre'
             LIMIT 1"
        );
        $stmt->execute([':ref' => $ref]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        if ((int) $row['est_sensible'] === 1) {
            return [
                'reference' => $row['reference'],
                'est_sensible' => true,
                'statut_public' => 'Reçu',
            ];
        }

        return [
            'reference' => $row['reference'],
            'est_sensible' => false,
            'type_label' => PROBLEM_TYPES[$row['type_probleme']]['label'] ?? $row['type_probleme'],
            'localisation' => $row['localisation'],
            'statut_libelle' => $row['statut_libelle'],
            'statut_couleur' => $row['statut_couleur'],
            'created_at' => $row['created_at'],
            'resolu_le' => $row['resolu_le'],
        ];
    }

    public static function extractBuilding(?string $localisation): string
    {
        $loc = trim((string) $localisation);
        if ($loc === '') {
            return 'Non précisé';
        }

        if (preg_match('/\bb[âa]t(?:i?e?ment)?\s*([a-z0-9]+)/iu', $loc, $m)) {
            return 'Bâtiment ' . mb_strtoupper($m[1], 'UTF-8');
        }

        foreach (['Bibliothèque', 'Cantine', 'Administration', 'Amphi', 'Cour', 'Toilettes'] as $zone) {
            if (mb_stripos($loc, $zone, 0, 'UTF-8') !== false) {
                return $zone;
            }
        }

        $parts = preg_split('/[,;\-\/]/', $loc);
        $first = trim((string) ($parts[0] ?? ''));
        return $first !== '' ? mb_substr($first, 0, 35) : 'Autre zone';
    }

    public static function getDirectionStats(): array
    {
        $pdo = Database::getConnection();

        $summary = $pdo->query(
            "SELECT
                SUM(CASE WHEN st.code <> 'rejete_filtre' THEN 1 ELSE 0 END) AS total_serieux,
                SUM(CASE WHEN st.code = 'en_attente' AND s.est_sensible = 0 THEN 1 ELSE 0 END) AS a_approuver,
                SUM(CASE WHEN st.code = 'transmis_sg' THEN 1 ELSE 0 END) AS transmis_sg,
                SUM(CASE WHEN st.code IN ('en_attente', 'transmis_sg', 'approuve', 'bien_recu', 'en_cours', 'confie_direction', 'monte_direction') THEN 1 ELSE 0 END) AS en_cours_total,
                SUM(CASE WHEN st.code IN ('transmis_sg', 'approuve', 'bien_recu', 'en_cours', 'monte_direction') THEN 1 ELSE 0 END) AS en_cours_traitement,
                SUM(CASE WHEN s.est_sensible = 0 AND s.valide_par IS NULL AND st.code IN ('transmis_sg', 'bien_recu', 'en_cours', 'resolu', 'non_resolu') THEN 1 ELSE 0 END) AS total_circuit_sg,
                SUM(CASE WHEN st.code = 'resolu' THEN 1 ELSE 0 END) AS resolus,
                SUM(CASE WHEN st.code = 'non_resolu' THEN 1 ELSE 0 END) AS non_resolus,
                SUM(CASE WHEN s.est_sensible = 1 THEN 1 ELSE 0 END) AS sensibles,
                SUM(CASE WHEN s.est_sensible = 1 AND st.code = 'monte_direction' THEN 1 ELSE 0 END) AS sensibles_montes,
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

        $locRows = $pdo->query(
            "SELECT s.localisation
             FROM signalements s
             INNER JOIN statuts st ON st.id = s.statut_id
             WHERE st.code <> 'rejete_filtre'"
        )->fetchAll();

        $buildingCounts = [];
        foreach ($locRows as $r) {
            $bat = self::extractBuilding((string) ($r['localisation'] ?? ''));
            $buildingCounts[$bat] = ($buildingCounts[$bat] ?? 0) + 1;
        }
        arsort($buildingCounts);

        $byBuilding = [];
        foreach ($buildingCounts as $bat => $total) {
            $byBuilding[] = ['batiment' => $bat, 'total' => $total];
        }

        return [
            'summary' => [
                'total_serieux' => (int) ($summary['total_serieux'] ?? 0),
                'a_approuver' => (int) ($summary['a_approuver'] ?? 0),
                'transmis_sg' => (int) ($summary['transmis_sg'] ?? 0),
                'en_cours_total' => (int) ($summary['en_cours_total'] ?? 0),
                'en_cours_traitement' => (int) ($summary['en_cours_traitement'] ?? 0),
                'total_circuit_sg' => (int) ($summary['total_circuit_sg'] ?? 0),
                'resolus' => (int) ($summary['resolus'] ?? 0),
                'non_resolus' => (int) ($summary['non_resolus'] ?? 0),
                'sensibles' => (int) ($summary['sensibles'] ?? 0),
                'sensibles_montes' => (int) ($summary['sensibles_montes'] ?? 0),
                'delai_moyen_heures' => $summary['delai_moyen_heures'] !== null ? round((float) $summary['delai_moyen_heures'], 1) : null,
                'delai_moyen_sg_heures' => $summary['delai_moyen_sg_heures'] !== null ? round((float) $summary['delai_moyen_sg_heures'], 1) : null,
            ],
            'by_type' => $byType,
            'by_building' => $byBuilding,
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
