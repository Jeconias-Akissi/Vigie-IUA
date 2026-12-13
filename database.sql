CREATE DATABASE IF NOT EXISTS vigie_iua
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE vigie_iua;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom_complet VARCHAR(120) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    mot_de_passe_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'direction', 'directrice_corniche', 'surveillant_general', 'vacataire') NOT NULL,
    telephone VARCHAR(30) NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    cree_par INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_utilisateur_createur
        FOREIGN KEY (cree_par) REFERENCES utilisateurs(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS statuts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    libelle VARCHAR(80) NOT NULL,
    description VARCHAR(255) NULL,
    couleur VARCHAR(20) NOT NULL DEFAULT 'secondary',
    ordre SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO statuts (code, libelle, description, couleur, ordre) VALUES
('rejete_filtre', 'Bloqué par le filtrage', 'Demande jugée non sérieuse ou spam par le contrôle préalable avant transmission.', 'secondary', 1),
('en_attente', 'En attente de la direction', 'Signalement sérieux transmis à la direction pour approbation.', 'warning', 2),
('transmis_sg', 'Transmis directement au surveillant général', 'Signalement réglable routé directement au surveillant général sans passage par la direction.', 'info', 3),
('confie_direction', 'Confidentiel — Direction uniquement', 'Signalement sensible envoyé par e-mail à la directrice du département de la Corniche (non modifiable).', 'dark', 4),
('approuve', 'Approuvé', 'Signalement approuvé par la direction et transmis par e-mail au surveillant général.', 'primary', 5),
('refuse', 'Refusé', 'Signalement refusé par la direction.', 'danger', 6),
('assigne', 'Confié à un vacataire', 'Demande prise en charge et confiée à un vacataire par le surveillant général.', 'info', 7),
('en_cours', 'En cours de résolution', 'Intervention technique en cours sur le campus.', 'info', 8),
('resolu', 'Résolu', 'Problème réparé et clôturé.', 'success', 9)
ON DUPLICATE KEY UPDATE
    libelle = VALUES(libelle),
    description = VALUES(description),
    couleur = VALUES(couleur),
    ordre = VALUES(ordre);

CREATE TABLE IF NOT EXISTS signalements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(24) NOT NULL UNIQUE,
    type_probleme ENUM(
        'climatiseur',
        'eclairage',
        'prise_electrique',
        'tableau',
        'tables_bancs_abimes',
        'porte_cassee',
        'poignee_gatee',
        'toilettes',
        'pot_toilettes_casse',
        'robinet_casse',
        'pas_eau',
        'hygiene_sanitaires',
        'faible_wifi',
        'projecteur',
        'television',
        'fissures',
        'danger_electrique',
        'drainage',
        'escalier_abime',
        'hygiene_cantine',
        'harcelement',
        'mauvais_comportements',
        'autre',
        'cable_hdmi',
        'telecommande',
        'salle_non_nettoyee'
    ) NOT NULL,
    localisation VARCHAR(120) NULL,
    description TEXT NOT NULL,
    photo_path VARCHAR(255) NULL,
    contact_etudiant VARCHAR(150) NULL,
    est_sensible TINYINT(1) NOT NULL DEFAULT 0,
    statut_id INT UNSIGNED NOT NULL,
    score_filtrage TINYINT UNSIGNED NOT NULL DEFAULT 100,
    motif_filtrage VARCHAR(255) NULL,
    motif_decision TEXT NULL,
    note_intervention TEXT NULL,
    valide_par INT UNSIGNED NULL,
    valide_le DATETIME NULL,
    surveillant_id INT UNSIGNED NULL,
    vacataire_id INT UNSIGNED NULL,
    assigne_le DATETIME NULL,
    resolu_le DATETIME NULL,
    ip_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_signalement_sensible_statut (est_sensible, statut_id),
    INDEX idx_signalement_vacataire (vacataire_id),
    INDEX idx_signalement_created (created_at),
    INDEX idx_signalement_ip_created (ip_hash, created_at),
    CONSTRAINT fk_signalement_statut
        FOREIGN KEY (statut_id) REFERENCES statuts(id),
    CONSTRAINT fk_signalement_valideur
        FOREIGN KEY (valide_par) REFERENCES utilisateurs(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_signalement_surveillant
        FOREIGN KEY (surveillant_id) REFERENCES utilisateurs(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_signalement_vacataire
        FOREIGN KEY (vacataire_id) REFERENCES utilisateurs(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS historique_statuts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    signalement_id INT UNSIGNED NOT NULL,
    ancien_statut_id INT UNSIGNED NULL,
    nouveau_statut_id INT UNSIGNED NOT NULL,
    utilisateur_id INT UNSIGNED NULL,
    commentaire TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hist_signalement
        FOREIGN KEY (signalement_id) REFERENCES signalements(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_hist_ancien_statut
        FOREIGN KEY (ancien_statut_id) REFERENCES statuts(id),
    CONSTRAINT fk_hist_nouveau_statut
        FOREIGN KEY (nouveau_statut_id) REFERENCES statuts(id),
    CONSTRAINT fk_hist_utilisateur
        FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journaux_emails (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    signalement_id INT UNSIGNED NULL,
    destinataire VARCHAR(180) NOT NULL,
    sujet VARCHAR(255) NOT NULL,
    corps TEXT NOT NULL,
    statut_envoi ENUM('envoye', 'simule_local', 'echec') NOT NULL DEFAULT 'simule_local',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mail_signalement
        FOREIGN KEY (signalement_id) REFERENCES signalements(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS trg_signalement_no_update_sensible;
DROP TRIGGER IF EXISTS trg_signalement_no_delete_sensible;

DELIMITER $$
CREATE TRIGGER trg_signalement_no_update_sensible
BEFORE UPDATE ON signalements
FOR EACH ROW
BEGIN
    IF OLD.est_sensible = 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Un signalement sensible ne peut plus etre modifie une fois envoye.';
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

INSERT INTO utilisateurs (nom_complet, email, mot_de_passe_hash, role, telephone, actif) VALUES
('Administrateur Vigie IUA', 'admin@vigie-iua.ci', '$2y$10$MN0LaDQlYMj5Zu6sDBE8kuACXELVw7IBNTcjzOxunVU3cqB5Xq5cK', 'admin', '+225 0100000001', 1),
('Direction du Campus de la Corniche', 'direction@vigie-iua.ci', '$2y$10$FwQDgtZJtpfcgn.OB1o0x.SU2fgar1gIjNWZtMPSuYO6UrNC5uNta', 'direction', '+225 0100000002', 1),
('Directrice du Département de la Corniche', 'directrice.corniche@iua-ci.org', '$2y$10$BCCqvdQlcRKYO.79GSNuIuMHXNacQr5vVKL6pjDO5zLdZWf9Iehhi', 'directrice_corniche', '+225 0100000004', 1),
('Surveillant Général Corniche', 'sg@vigie-iua.ci', '$2y$10$W/.hQBtxIl31PMwPK/KWTOH7Ts0eRp7aDlNsRT6BKW7VoilDj1ZBW', 'surveillant_general', '+225 0100000003', 1),
('Kouassi Jean-Marc (Vacataire)', 'vacataire1@vigie-iua.ci', '$2y$10$siRvm9W5XidGzaE9I4GVquJ0RPKO/jwtygtkAhHwGngzOvMPqqwje', 'vacataire', '+225 0700000011', 1),
('Traoré Aminata (Vacataire)', 'vacataire2@vigie-iua.ci', '$2y$10$siRvm9W5XidGzaE9I4GVquJ0RPKO/jwtygtkAhHwGngzOvMPqqwje', 'vacataire', '+225 0700000012', 1)
ON DUPLICATE KEY UPDATE
    nom_complet = VALUES(nom_complet),
    role = VALUES(role),
    actif = VALUES(actif);
