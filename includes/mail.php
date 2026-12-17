<?php
declare(strict_types=1);

final class MailService
{
    public static function sendSensitiveReportAlert(array $signalement): void
    {
        $typeLabel = PROBLEM_TYPES[$signalement['type_probleme']]['label'] ?? $signalement['type_probleme'];
        $sujet = sprintf(
            '[Vigie IUA - CONFIDENTIEL] Signalement sensible (%s) — %s',
            $typeLabel,
            $signalement['reference']
        );

        $hasPhoto = !empty($signalement['photo_mime']) || !empty($signalement['photo_path']);
        $corps = implode("\n", [
            'Madame la Directrice du département de la Corniche,',
            '',
            'Un signalement sensible vient d\'être enregistré sur Vigie IUA.',
            'Il est confidentiel et réservé à la Directrice de la Corniche et à la Direction.',
            '',
            'Référence        : ' . $signalement['reference'],
            'Type de problème : ' . $typeLabel,
            'Localisation     : ' . ($signalement['localisation'] ?: 'Non précisée'),
            'Date d\'envoi     : ' . $signalement['created_at'],
            'Contact étudiant : ' . ($signalement['contact_etudiant'] ?: 'Anonyme'),
            'Pièce jointe     : ' . ($hasPhoto ? 'Oui (consultable dans votre espace)' : 'Aucune'),
            '',
            'Description :',
            $signalement['description'],
            '',
            '---',
            'Vigie IUA — Campus de la Corniche (Institut Universitaire d\'Abidjan)',
        ]);

        foreach (self::getDirectriceEmails() as $email) {
            self::dispatch((int) $signalement['id'], $email, $sujet, $corps);
        }
    }

    public static function sendSensitiveEscalationNotification(array $signalement, string $directriceNom): void
    {
        $typeLabel = PROBLEM_TYPES[$signalement['type_probleme']]['label'] ?? $signalement['type_probleme'];
        $sujet = sprintf(
            '[Vigie IUA - ESCALADE] Cas grave monté à la Direction — %s (%s)',
            $signalement['reference'],
            $typeLabel
        );

        $corps = implode("\n", [
            'Direction IUA,',
            '',
            'La Directrice de la Corniche a fait monter un signalement sensible pour décision finale.',
            '',
            'Référence        : ' . $signalement['reference'],
            'Type de problème : ' . $typeLabel,
            'Localisation     : ' . ($signalement['localisation'] ?: 'Non précisée'),
            'Transmis par     : ' . $directriceNom,
            'Observation      : ' . ($signalement['note_intervention'] ?: 'Aucune'),
            '',
            'Description :',
            $signalement['description'],
            '',
            '---',
            'Vigie IUA — Campus de la Corniche (Institut Universitaire d\'Abidjan)',
        ]);

        foreach (self::getDirectionEmails() as $email) {
            self::dispatch((int) $signalement['id'], $email, $sujet, $corps);
        }
    }

    public static function sendApprovalNotification(array $signalement, string $directionNom): void
    {
        $typeLabel = PROBLEM_TYPES[$signalement['type_probleme']]['label'] ?? $signalement['type_probleme'];
        $sujet = sprintf(
            '[Vigie IUA] Signalement approuvé à suivre — %s (%s)',
            $signalement['reference'],
            $typeLabel
        );

        $corps = implode("\n", [
            'Monsieur le Surveillant Général,',
            '',
            'Un signalement vient d\'être approuvé par la Direction IUA pour le campus de la Corniche.',
            'Merci de veiller à la réalisation des travaux et de mettre à jour son avancement.',
            '',
            'Référence        : ' . $signalement['reference'],
            'Type de problème : ' . $typeLabel,
            'Localisation     : ' . ($signalement['localisation'] ?: 'Non précisée'),
            'Approuvé par     : ' . $directionNom,
            'Commentaire dir. : ' . ($signalement['motif_decision'] ?: 'Aucun'),
            '',
            'Description :',
            $signalement['description'],
            '',
            '---',
            'Vigie IUA — Campus de la Corniche (Institut Universitaire d\'Abidjan)',
        ]);

        foreach (self::getSurveillantEmails() as $email) {
            self::dispatch((int) $signalement['id'], $email, $sujet, $corps);
        }
    }

    public static function sendDirectSgNotification(array $signalement): void
    {
        $typeLabel = PROBLEM_TYPES[$signalement['type_probleme']]['label'] ?? $signalement['type_probleme'];
        $sujet = sprintf(
            '[Vigie IUA] Nouveau signalement direct — %s (%s)',
            $signalement['reference'],
            $typeLabel
        );

        $corps = implode("\n", [
            'Monsieur le Surveillant Général,',
            '',
            'Un signalement réglable rapidement vient de vous être transmis directement sur Vigie IUA.',
            'Merci de suivre son traitement depuis votre espace.',
            '',
            'Référence        : ' . $signalement['reference'],
            'Type de problème : ' . $typeLabel,
            'Localisation     : ' . ($signalement['localisation'] ?: 'Non précisée'),
            'Date d\'envoi     : ' . $signalement['created_at'],
            'Contact étudiant : ' . ($signalement['contact_etudiant'] ?: 'Non fourni'),
            '',
            'Description :',
            $signalement['description'],
            '',
            '---',
            'Vigie IUA — Campus de la Corniche (Institut Universitaire d\'Abidjan)',
        ]);

        foreach (self::getSurveillantEmails() as $email) {
            self::dispatch((int) $signalement['id'], $email, $sujet, $corps);
        }
    }

    private static function getDirectriceEmails(): array
    {
        return self::getRoleEmails('directrice_corniche', EMAIL_DIRECTRICE_CORNICHE);
    }

    private static function getDirectionEmails(): array
    {
        return self::getRoleEmails('direction', EMAIL_DIRECTION_IUA);
    }

    private static function getSurveillantEmails(): array
    {
        return self::getRoleEmails('surveillant_general', EMAIL_SURVEILLANT_GENERAL);
    }

    private static function getRoleEmails(string $role, string $defaultEmail): array
    {
        $emails = [$defaultEmail];
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare('SELECT email FROM utilisateurs WHERE role = :role AND actif = 1');
            $stmt->execute([':role' => $role]);
            foreach ($stmt->fetchAll() as $row) {
                if (!empty($row['email']) && !in_array($row['email'], $emails, true)) {
                    $emails[] = (string) $row['email'];
                }
            }
        } catch (Throwable $e) {
            error_log('[Vigie IUA Mail] ' . $e->getMessage());
        }
        return $emails;
    }

    private static function dispatch(?int $signalementId, string $destinataire, string $sujet, string $corps): void
    {
        $statutEnvoi = 'simule_local';

        if (self::isLocalSmtpReachable()) {
            $headers = [
                'From: ' . EMAIL_EXPEDITEUR_NOM . ' <' . EMAIL_EXPEDITEUR . '>',
                'Reply-To: ' . EMAIL_EXPEDITEUR,
                'Content-Type: text/plain; charset=UTF-8',
                'MIME-Version: 1.0',
            ];
            $ok = @mail($destinataire, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $corps, implode("\r\n", $headers));
            $statutEnvoi = $ok ? 'envoye' : 'echec';
        }

        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO journaux_emails (signalement_id, destinataire, sujet, corps, statut_envoi)
                 VALUES (:signalement_id, :destinataire, :sujet, :corps, :statut_envoi)'
            );
            $stmt->execute([
                ':signalement_id' => $signalementId,
                ':destinataire' => $destinataire,
                ':sujet' => $sujet,
                ':corps' => $corps,
                ':statut_envoi' => $statutEnvoi,
            ]);
        } catch (Throwable $e) {
            error_log('[Vigie IUA Mail Log] ' . $e->getMessage());
        }

        if (!is_dir(LOG_PATH)) {
            @mkdir(LOG_PATH, 0750, true);
        }
        $logEntry = sprintf(
            "[%s] [%s] TO: %s | SUBJECT: %s\n%s\n%s\n\n",
            date('Y-m-d H:i:s'),
            $statutEnvoi,
            $destinataire,
            $sujet,
            $corps,
            str_repeat('-', 60)
        );
        @file_put_contents(LOG_PATH . DIRECTORY_SEPARATOR . 'emails.log', $logEntry, FILE_APPEND | LOCK_EX);
    }

    private static function isLocalSmtpReachable(): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return function_exists('mail');
        }

        $host = (string) ini_get('SMTP');
        $port = (int) ini_get('smtp_port');
        if ($host === '' || $port <= 0) {
            return false;
        }

        $errno = 0;
        $errstr = '';
        $sock = @fsockopen($host, $port, $errno, $errstr, 0.8);
        if (is_resource($sock)) {
            fclose($sock);
            return true;
        }
        return false;
    }
}
