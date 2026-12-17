INSERT INTO statuts (code, libelle, description, couleur, ordre) VALUES
('rejete_filtre', 'Bloqué par le filtrage', 'Demande jugée non sérieuse ou spam par le contrôle préalable avant transmission.', 'secondary', 1),
('en_attente', 'En attente de la direction', 'Signalement sérieux transmis à la direction pour approbation.', 'warning', 2),
('transmis_sg', 'Transmis directement au surveillant général', 'Signalement réglable routé directement au surveillant général sans passage par la direction.', 'info', 3),
('confie_direction', 'Transmis à la Directrice (Confidentiel)', 'Signalement sensible envoyé par e-mail à la directrice du département de la Corniche.', 'dark', 4),
('monte_direction', 'Monté à la Direction', 'Cas grave escaladé par la directrice de la Corniche vers la Direction pour décision finale.', 'danger', 5),
('approuve', 'Approuvé', 'Signalement approuvé par la direction et transmis par e-mail au surveillant général.', 'primary', 6),
('refuse', 'Refusé', 'Signalement refusé par la direction.', 'danger', 7),
('bien_recu', 'Bien reçu', 'Signalement pris en compte par le surveillant général.', 'info', 8),
('en_cours', 'En cours de résolution', 'Intervention en cours sur le campus.', 'primary', 9),
('resolu', 'Résolu', 'Problème résolu et clôturé.', 'success', 10),
('non_resolu', 'Non résolu', 'Intervention marquée comme non résolue.', 'danger', 11)
ON DUPLICATE KEY UPDATE
    libelle = VALUES(libelle),
    description = VALUES(description),
    couleur = VALUES(couleur),
    ordre = VALUES(ordre);

UPDATE signalements s
INNER JOIN statuts old_st ON old_st.id = s.statut_id AND old_st.code = 'assigne'
INNER JOIN statuts new_st ON new_st.code = 'en_cours'
SET s.statut_id = new_st.id;

UPDATE historique_statuts h
INNER JOIN statuts old_st ON old_st.id = h.ancien_statut_id AND old_st.code = 'assigne'
INNER JOIN statuts new_st ON new_st.code = 'en_cours'
SET h.ancien_statut_id = new_st.id;

UPDATE historique_statuts h
INNER JOIN statuts old_st ON old_st.id = h.nouveau_statut_id AND old_st.code = 'assigne'
INNER JOIN statuts new_st ON new_st.code = 'en_cours'
SET h.nouveau_statut_id = new_st.id;

DELETE FROM statuts WHERE code = 'assigne';

UPDATE signalements SET vacataire_id = NULL WHERE vacataire_id IS NOT NULL;

ALTER TABLE signalements
    DROP FOREIGN KEY fk_signalement_vacataire,
    DROP INDEX idx_signalement_vacataire,
    DROP COLUMN vacataire_id,
    DROP COLUMN assigne_le;

UPDATE historique_statuts h
INNER JOIN utilisateurs u ON u.id = h.utilisateur_id AND u.role = 'vacataire'
SET h.utilisateur_id = NULL;

DELETE FROM utilisateurs WHERE role = 'vacataire';

ALTER TABLE utilisateurs
    MODIFY COLUMN role ENUM('admin', 'direction', 'directrice_corniche', 'surveillant_general') NOT NULL,
    ADD COLUMN doit_changer_mdp TINYINT(1) NOT NULL DEFAULT 0 AFTER actif;

ALTER TABLE utilisateurs
    MODIFY COLUMN doit_changer_mdp TINYINT(1) NOT NULL DEFAULT 1;

UPDATE utilisateurs
SET nom_complet = 'Direction IUA'
WHERE email = 'direction@vigie-iua.ci' OR role = 'direction';

UPDATE utilisateurs
SET nom_complet = 'Directrice de la Corniche'
WHERE email = 'directrice.corniche@iua-ci.org' OR role = 'directrice_corniche';

UPDATE signalements
SET localisation = 'Non précisée'
WHERE localisation IS NULL OR TRIM(localisation) = '';

ALTER TABLE signalements
    MODIFY COLUMN localisation VARCHAR(120) NOT NULL,
    ADD COLUMN photo_data MEDIUMBLOB NULL AFTER photo_path,
    ADD COLUMN photo_mime VARCHAR(50) NULL AFTER photo_data,
    ADD COLUMN escalade_par INT UNSIGNED NULL AFTER note_intervention,
    ADD COLUMN escalade_le DATETIME NULL AFTER escalade_par,
    ADD CONSTRAINT fk_signalement_escalade
        FOREIGN KEY (escalade_par) REFERENCES utilisateurs(id)
        ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS journal_connexions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    compte VARCHAR(180) NOT NULL,
    utilisateur_id INT UNSIGNED NULL,
    adresse_ip VARCHAR(45) NOT NULL,
    reussite TINYINT(1) NOT NULL DEFAULT 0,
    motif VARCHAR(120) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_journal_compte_created (compte, reussite, created_at),
    INDEX idx_journal_ip_created (adresse_ip, reussite, created_at),
    INDEX idx_journal_created (created_at),
    CONSTRAINT fk_journal_conn_user
        FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS trg_signalement_no_update_sensible;
DROP TRIGGER IF EXISTS trg_signalement_no_delete_sensible;

DELIMITER $$
CREATE TRIGGER trg_signalement_no_update_sensible
BEFORE UPDATE ON signalements
FOR EACH ROW
BEGIN
    IF OLD.est_sensible = 1 AND (
        NOT (NEW.reference <=> OLD.reference) OR
        NOT (NEW.type_probleme <=> OLD.type_probleme) OR
        NOT (NEW.localisation <=> OLD.localisation) OR
        NOT (NEW.description <=> OLD.description) OR
        NOT (NEW.photo_path <=> OLD.photo_path) OR
        NOT (NEW.photo_mime <=> OLD.photo_mime) OR
        NOT (OCTET_LENGTH(NEW.photo_data) <=> OCTET_LENGTH(OLD.photo_data)) OR
        NOT (NEW.contact_etudiant <=> OLD.contact_etudiant) OR
        NOT (NEW.est_sensible <=> OLD.est_sensible) OR
        NOT (NEW.score_filtrage <=> OLD.score_filtrage) OR
        NOT (NEW.motif_filtrage <=> OLD.motif_filtrage) OR
        NOT (NEW.ip_hash <=> OLD.ip_hash) OR
        NOT (NEW.created_at <=> OLD.created_at)
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Les informations d un signalement sensible ne peuvent plus etre modifiees.';
    END IF;
END$$

CREATE TRIGGER trg_signalement_no_delete_sensible
BEFORE DELETE ON signalements
FOR EACH ROW
BEGIN
    IF OLD.est_sensible = 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Un signalement sensible ne peut pas etre supprime une fois envoye.';
    END IF;
END$$
DELIMITER ;
