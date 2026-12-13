# Vigie IUA — Campus de la Corniche

Application web de signalement des pannes et dégradations pour le **campus de la Corniche de l'Institut Universitaire d'Abidjan (IUA)**, réalisée en **HTML / CSS / Bootstrap 5 / JavaScript / PHP / MySQL**.

## Arborescence du projet

- `index.php` : formulaire de signalement public pour les étudiants (26 types regroupés par catégorie, sans création de compte)
- `signalement.php` : traitement serveur du formulaire (filtrage, promotion par mots-clés critiques, validation de photo, routage à deux voies)
- `confirmation.php` : affichage du message de confirmation après envoi
- `css/style.css` & `js/app.js` : styles personnalisés (avec Bootstrap 5 local dans `vendor/bootstrap/`) et contrôles côté client
- `admin/login.php` : page de connexion du personnel / administration (refuse l'accès aux comptes vacataires)
- `admin/logout.php` : déconnexion sécurisée (`POST` avec jeton CSRF)
- `admin/index.php` : redirection selon le rôle connecté (et refus pour le rôle vacataire)
- `admin/direction.php` : espace Direction (file d'approbation `en_attente`, consultation en lecture seule des signalements routés au SG, statistiques, cas sensibles confidentiels et immuables)
- `admin/directrice.php` : espace Directrice du département de la Corniche (consultation confidentielle et immuable des cas sensibles, alertes e-mail reçues, statistiques et suivi global du campus)
- `admin/surveillant.php` : espace Surveillant général (file des signalements directs `transmis_sg`, demandes approuvées par la Direction, affectation aux vacataires et suivi jusqu'à résolution)
- `admin/comptes.php` : espace Administrateur (création et gestion des comptes, sans inscription libre)
- `admin/media.php` : accès protégé aux photos téléversées (les photos des cas sensibles sont réservées à la direction)
- `includes/` : configuration (`config.php`), connexion PDO (`db.php`), vérification de session (`auth.php`), CSRF (`csrf.php`), filtrage (`filtrage.php`), téléversement (`upload.php`), e-mails (`mail.php`), logique métier (`signalement_service.php`)
- `database.sql` : création complète de la base `vigie_iua`, des tables (`utilisateurs`, `statuts`, `signalements`, `historique_statuts`, `journaux_emails`), des triggers d'immuabilité et des comptes initiaux
- `migration.sql` : script `ALTER TABLE` / `INSERT` pour mettre à niveau une base `vigie_iua` existante sans perte de données

## Circuit de traitement à deux voies

1. **Circuit Direction (`circuit = "direction"`)** :
   - Concerne les pannes d'équipements, sanitaires, infrastructures, sécurité, cantine et cas divers.
   - Passe par le filtrage préalable puis entre en file d'approbation de la Direction (`en_attente` → `approuve` / `refuse`).
   - Chaque approbation envoie un e-mail au Surveillant Général.
2. **Circuit direct Surveillant Général (`circuit = "sg"`)** :
   - Concerne les problèmes réglables rapidement : câble / connectique (`cable_hdmi`), télécommande (`telecommande`) et salle non nettoyée (`salle_non_nettoyee`).
   - Après filtrage, le signalement passe directement au statut `transmis_sg` (*Transmis directement au surveillant général*) avec notification par e-mail au SG.
   - La Direction peut consulter ces demandes et les délais associés en lecture seule dans `admin/direction.php`.
   - **Escalade automatique** : si la description contient des mots-clés graves (`électrique`, `fissure`, `fuite importante`, `danger`, `incendie`, etc.), le filtrage promeut automatiquement le signalement vers le circuit Direction (`en_attente`).
3. **Signalements sensibles (`harcelement`, `mauvais_comportements`)** :
   - Visibles uniquement par la Direction (`confie_direction`), transmis par e-mail à la directrice du département de la Corniche, et verrouillés contre toute modification (applicatif + triggers MySQL).

## Installation & mise à jour (XAMPP / WAMP / Laragon)

1. **Nouvelle installation** : importer `database.sql` dans MySQL / phpMyAdmin.
2. **Base déjà existante** : importer `migration.sql` dans MySQL / phpMyAdmin pour ajouter le statut `transmis_sg` et mettre à jour l'`ENUM` des 26 types sans perdre les données existantes.
3. Vérifier les paramètres dans `includes/config.php` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, et adresses e-mail institutionnelles).

## Comptes initiaux (mots de passe hachés en bcrypt)

| Rôle | E-mail | Mot de passe | Accès |
| --- | --- | --- | --- |
| Administrateur | `admin@vigie-iua.ci` | `Admin@2026` | `admin/comptes.php` |
| Direction | `direction@vigie-iua.ci` | `Direction@2026` | `admin/direction.php` |
| Directrice de la Corniche | `directrice.corniche@iua-ci.org` | `Directrice@2026` | `admin/directrice.php` |
| Surveillant général | `sg@vigie-iua.ci` | `Surveillant@2026` | `admin/surveillant.php` |
| Vacataire 1 | `vacataire1@vigie-iua.ci` | `Vacataire@2026` | *Espace supprimé — utilisé pour l'affectation par le SG* |
| Vacataire 2 | `vacataire2@vigie-iua.ci` | `Vacataire@2026` | *Espace supprimé — utilisé pour l'affectation par le SG* |

## Déploiement sur Render (Docker + MySQL)

1. Pousser le projet sur un dépôt GitHub/GitLab (`Dockerfile`, `.dockerignore`, `.gitignore` et `render.yaml` sont prêts).
2. Disposer d'une base MySQL accessible depuis Render (ex. service MySQL externe gratuit avec `database.sql` importé, ou Private Service MySQL sur Render).
3. Créer un **Blueprint** ou **Web Service (Docker)** sur Render relié au dépôt et renseigner `VIGIE_DB_HOST`, `VIGIE_DB_PORT`, `VIGIE_DB_NAME`, `VIGIE_DB_USER`, `VIGIE_DB_PASS` (et `VIGIE_DB_SSL=1` si la base MySQL cloud impose TLS).
