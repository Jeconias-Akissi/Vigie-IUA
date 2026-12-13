USE vigie_iua;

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

ALTER TABLE signalements
    MODIFY COLUMN type_probleme ENUM(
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
        'salle_non_nettoyee',
        'defauts_construction_sante'
    ) NOT NULL;

UPDATE signalements
SET type_probleme = 'fissures'
WHERE type_probleme = 'defauts_construction_sante';

ALTER TABLE signalements
    MODIFY COLUMN type_probleme ENUM(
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
    ) NOT NULL;
