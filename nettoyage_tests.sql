SET FOREIGN_KEY_CHECKS = 0;

DROP TRIGGER IF EXISTS trg_signalement_no_update_sensible;
DROP TRIGGER IF EXISTS trg_signalement_no_delete_sensible;

DELETE FROM journaux_emails;
DELETE FROM historique_statuts;
DELETE FROM signalements;

ALTER TABLE journaux_emails AUTO_INCREMENT = 1;
ALTER TABLE historique_statuts AUTO_INCREMENT = 1;
ALTER TABLE signalements AUTO_INCREMENT = 1;

SET FOREIGN_KEY_CHECKS = 1;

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
