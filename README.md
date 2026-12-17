# Vigie IUA — Campus de la Corniche

Application web de signalement et de suivi des pannes, dégradations et incidents du **campus de la Corniche de l'Institut Universitaire d'Abidjan (IUA)**, réalisée en **HTML / CSS / Bootstrap 5 / JavaScript / PHP 8.3 / MySQL**.

## Arborescence du projet

- `index.php` : formulaire de signalement public pour les étudiants (26 types groupés par catégorie, localisation bâtiment/salle obligatoire, photo optionnelle jusqu'à 2 Mo, sans création de compte)
- `signalement.php` : traitement serveur du formulaire (validation, filtrage, stockage photo en base MySQL `MEDIUMBLOB`, routage)
- `confirmation.php` : confirmation après envoi avec numéro de suivi
- `suivi.php` : page publique de suivi par numéro de référence (n'affiche que « Reçu » sans détail pour les cas sensibles)
- `404.php` : page d'erreur 404 uniforme (renvoyée aussi pour tout accès non connecté à `/admin*`)
- `portail.php` : point d'entrée caché de connexion du personnel (accessible uniquement via la route définie par `VIGIE_SECRET_LOGIN_SLUG`)
- `ping.php` : route légère de disponibilité renvoyant `OK` sans requête SQL
- `robots.txt` & `sitemap.php` (`/sitemap.xml`) : fichiers d'indexation pour les moteurs de recherche
- `img/logo-iua.png` : logo officiel de l'IUA
- `css/style.css` & `js/app.js` : interface harmonisée sur la charte IUA (`#5092c2` sur fond blanc), Bootstrap 5 local dans `vendor/bootstrap/`
- `admin/logout.php` : déconnexion sécurisée (`POST` avec jeton CSRF)
- `admin/changer_mot_de_passe.php` : changement de mot de passe obligatoire à la première connexion (et accessible à tout moment)
- `admin/index.php` & `admin/login.php` : redirection selon le rôle connecté (renvoient `404` aux visiteurs non authentifiés)
- `admin/direction.php` : espace **Direction IUA** (file d'approbation, décision finale sur les cas graves montés par la Directrice, suivi en lecture seule des demandes routées au SG, historique des décisions)
- `admin/directrice.php` : espace **Directrice de la Corniche** (gestion des cas sensibles avec escalade vers la Direction, alertes e-mail, statistiques par type et par bâtiment)
- `admin/surveillant.php` : espace **Surveillant général** (liste unifiée filtrée par onglets, mise à jour directe : *Bien reçu*, *En cours de résolution*, *Résolu*, *Non résolu* avec compte-rendu facultatif)
- `admin/comptes.php` : espace **Administrateur** (création et gestion des comptes autorisés, réinitialisation des mots de passe, sans inscription libre ni « mot de passe oublié »)
- `admin/journal_connexions.php` : journal des tentatives de connexion (compte, IP, date/heure, résultat) avec purge automatique au-delà de 6 mois
- `admin/media.php` : diffusion sécurisée des photos stockées en base (`MEDIUMBLOB`), avec restriction stricte des cas sensibles à la Direction et à la Directrice
- `includes/` : configuration (`config.php`), PDO (`db.php`), authentification (`auth.php`), CSRF (`csrf.php`), filtrage (`filtrage.php`), validation photo (`upload.php`), notifications (`mail.php`), logique métier (`signalement_service.php`), mise en page (`header.php`, `footer.php`)
- `database.sql` : schéma complet pour une nouvelle installation
- `migration.sql` : mise à niveau d'une base existante sans perte de données

## Rôles et circuit de traitement

### Rôles (sans compte vacataire)
Les vacataires interviennent physiquement sur le campus sans compte sur la plateforme :
- **Administrateur (`admin`)** : crée les comptes du personnel et réinitialise les mots de passe.
- **Directrice de la Corniche (`directrice_corniche`)** : reçoit et gère les signalements sensibles (*harcèlement*, *mauvais comportements*), peut les traiter ou les faire monter à la Direction IUA.
- **Direction IUA (`direction`)** : approuve ou refuse les pannes nécessitant validation/financement et décide en dernier ressort (renvoi ou autre mesure) sur les cas graves montés par la Directrice.
- **Surveillant général (`surveillant_general`)** : reçoit directement les petits signalements (*câble HDMI*, *télécommande*, *salle non nettoyée*) et les demandes approuvées par la Direction, puis met à jour l'avancement.

### Circuit à deux voies
1. **Circuit Direction** : les pannes générales passent par le filtrage puis arrivent en file d'approbation (`en_attente` → `approuve` / `refuse`). Chaque approbation notifie le Surveillant général par e-mail.
2. **Circuit direct Surveillant général** : les petits signalements passent directement au statut `transmis_sg` avec e-mail au Surveillant général. En cas de mots-clés graves dans la description (*électrique*, *fissure*, *fuite importante*, *danger*, *incendie*, etc.), le filtrage promeut automatiquement la demande vers la Direction (`en_attente`).
3. **Circuit sensible** : les cas de *harcèlement* et *mauvais comportements* sont envoyés par e-mail à la Directrice de la Corniche (`confie_direction`), peuvent être escaladés (`monte_direction`) à la Direction IUA pour décision finale, et restent protégés contre toute modification des données étudiantes (triggers MySQL).

### Statuts enregistrés dans la table `statuts`
`rejete_filtre`, `en_attente`, `transmis_sg`, `confie_direction`, `monte_direction`, `approuve`, `refuse`, `bien_recu`, `en_cours`, `resolu`, `non_resolu`.

## Sécurité des comptes et accès administration

- Aucun mot de passe, identifiant sensible ni URL secrète de connexion n'est conservé dans ce document ou dans le dépôt GitHub.
- Aucun lien « Espace Administration » ni « mot de passe oublié » n'est exposé sur les pages publiques : seul l'administrateur peut créer un compte ou réinitialiser un mot de passe.
- Tout accès non authentifié à une URL commençant par `/admin` renvoie une erreur `404`.
- La connexion du personnel s'effectue uniquement via une adresse secrète définie par la variable d'environnement `VIGIE_SECRET_LOGIN_SLUG`.
- Chaque tentative de connexion est enregistrée dans `journal_connexions` (purge automatique au-delà de 6 mois), et la connexion est bloquée pendant **15 minutes** après **5 mauvais essais** par compte et par adresse IP.
- **Action obligatoire après mise en ligne** : connectez-vous aux comptes initiaux et modifiez immédiatement tous leurs mots de passe via `/admin/changer_mot_de_passe.php` ou depuis `/admin/comptes.php`.
- Tout nouvel utilisateur créé (ou dont le mot de passe est réinitialisé) possède `doit_changer_mdp = 1` et est automatiquement redirigé vers `/admin/changer_mot_de_passe.php` lors de sa connexion avant d'accéder à son espace.

## Installation, migration et déploiement sur Render

1. **Nouvelle base** : importer `database.sql` dans MySQL.
2. **Base déjà en production** : exécuter `migration.sql` pour mettre à niveau les statuts, supprimer le rôle vacataire, ajouter `doit_changer_mdp`, `photo_data` (`MEDIUMBLOB`), `photo_mime`, `escalade_par` et `journal_connexions` sans perdre les données existantes.
3. **Variables d'environnement sur Render** (`Web Service Docker`) :
   - `VIGIE_DB_HOST`, `VIGIE_DB_PORT`, `VIGIE_DB_NAME`, `VIGIE_DB_USER`, `VIGIE_DB_PASS`, `VIGIE_DB_SSL=1`
   - `VIGIE_IP_SALT`
   - `VIGIE_SECRET_LOGIN_SLUG` *(slug secret de connexion, ex. `acces-personnel-...`, défini uniquement sur Render)*
   - `VIGIE_EMAIL_DIRECTRICE`, `VIGIE_EMAIL_DIRECTION`, `VIGIE_EMAIL_SG`, `VIGIE_EMAIL_FROM`

## Éviter la mise en veille sur Render (UptimeRobot)

Sur l'offre gratuite de Render, le conteneur s'endort après inactivité. Pour éviter le temps de démarrage :
1. Créez un compte gratuit sur [UptimeRobot](https://uptimerobot.com/).
2. Ajoutez un moniteur de type **HTTP(s)** pointant vers : `https://vigie-iua.onrender.com/ping.php`
3. Réglez l'intervalle de vérification sur **5 minutes** (ou 10 minutes).
4. La route `/ping.php` renvoie simplement `OK` (`200 OK`) sans solliciter la base MySQL.
