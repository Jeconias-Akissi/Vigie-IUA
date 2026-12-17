<?php
declare(strict_types=1);

function vigie_env(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false) {
        return (string) $val;
    }
    if (isset($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key])) {
        return (string) $_SERVER[$key];
    }
    return $default;
}

define('APP_NAME', 'Vigie IUA');
define('APP_CAMPUS', 'Campus de la Corniche — Institut Universitaire d\'Abidjan');

define('DB_HOST', vigie_env('VIGIE_DB_HOST') ?: 'localhost');
define('DB_PORT', vigie_env('VIGIE_DB_PORT') ?: '3306');
define('DB_NAME', vigie_env('VIGIE_DB_NAME') ?: 'vigie_iua');
define('DB_USER', vigie_env('VIGIE_DB_USER') ?: 'root');
define('DB_PASS', vigie_env('VIGIE_DB_PASS', ''));
define('DB_SSL', in_array(strtolower(vigie_env('VIGIE_DB_SSL', '0')), ['1', 'true', 'yes'], true));

define('EMAIL_DIRECTRICE_CORNICHE', getenv('VIGIE_EMAIL_DIRECTRICE') ?: 'directrice.corniche@iua-ci.org');
define('EMAIL_SURVEILLANT_GENERAL', getenv('VIGIE_EMAIL_SG') ?: 'surveillant.general@iua-ci.org');
define('EMAIL_DIRECTION_IUA', getenv('VIGIE_EMAIL_DIRECTION') ?: 'direction@vigie-iua.ci');
define('EMAIL_EXPEDITEUR', getenv('VIGIE_EMAIL_FROM') ?: 'ne-pas-repondre@vigie-iua.ci');
define('EMAIL_EXPEDITEUR_NOM', 'Vigie IUA - Campus de la Corniche');

define('ROOT_PATH', dirname(__DIR__));
define('INCLUDES_PATH', __DIR__);
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('LOG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');

define('MAX_PHOTO_SIZE_BYTES', 2 * 1024 * 1024);
define('MAX_PHOTO_SIZE_LABEL', '2 Mo');

define('IP_HASH_SALT', getenv('VIGIE_IP_SALT') ?: 'vigie_iua_corniche_2026_salt');

const PROBLEM_CATEGORIES = [
    'salles_batiments' => 'Salles de classe & bâtiments',
    'sanitaires_eau' => 'Sanitaires & eau',
    'informatique_equipements' => 'Informatique & équipements',
    'campus_securite' => 'Campus & sécurité',
    'restauration' => 'Restauration',
    'comportements_sensibles' => 'Comportements sensibles (Confidentiel)',
    'divers' => 'Divers',
    'reglables_sg' => 'Problèmes réglables rapidement (Surveillant Général)',
];

const PROBLEM_TYPES = [
    'climatiseur' => [
        'label' => 'Climatiseur en panne',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'eclairage' => [
        'label' => 'Éclairage défectueux (salle, couloir)',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'prise_electrique' => [
        'label' => 'Prise électrique endommagée',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'tableau' => [
        'label' => 'Tableau blanc défectueux',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'tables_bancs_abimes' => [
        'label' => 'Tables / bancs abîmés',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'porte_cassee' => [
        'label' => 'Porte cassée',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'poignee_gatee' => [
        'label' => 'Poignée / serrure gateuse',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'salles_batiments',
    ],
    'toilettes' => [
        'label' => 'Toilettes bouchées / hors service',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'sanitaires_eau',
    ],
    'pot_toilettes_casse' => [
        'label' => 'Cuvette / pot de toilettes cassé',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'sanitaires_eau',
    ],
    'robinet_casse' => [
        'label' => 'Robinet cassé / fuite d\'eau',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'sanitaires_eau',
    ],
    'pas_eau' => [
        'label' => 'Absence d\'eau / faible pression',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'sanitaires_eau',
    ],
    'hygiene_sanitaires' => [
        'label' => 'Manque de savon / papier / propreté',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'sanitaires_eau',
    ],
    'faible_wifi' => [
        'label' => 'Wi-Fi instable / lent',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'informatique_equipements',
    ],
    'projecteur' => [
        'label' => 'Vidéoprojecteur en panne',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'informatique_equipements',
    ],
    'television' => [
        'label' => 'Télévision en panne',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'informatique_equipements',
    ],
    'fissures' => [
        'label' => 'Fissures dans les murs / plafond qui fuit',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'campus_securite',
    ],
    'danger_electrique' => [
        'label' => 'Danger électrique (fil dénudé, étincelles)',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'campus_securite',
    ],
    'drainage' => [
        'label' => 'Drainage bouché / eau stagnante',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'campus_securite',
    ],
    'escalier_abime' => [
        'label' => 'Escalier / garde-corps abîmé',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'campus_securite',
    ],
    'hygiene_cantine' => [
        'label' => 'Hygiène / propreté de la cantine',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'restauration',
    ],
    'harcelement' => [
        'label' => 'Harcèlement',
        'sensible' => true,
        'circuit' => 'direction',
        'categorie' => 'comportements_sensibles',
    ],
    'mauvais_comportements' => [
        'label' => 'Mauvais comportements',
        'sensible' => true,
        'circuit' => 'direction',
        'categorie' => 'comportements_sensibles',
    ],
    'autre' => [
        'label' => 'Autre problème (préciser dans la description)',
        'sensible' => false,
        'circuit' => 'direction',
        'categorie' => 'divers',
    ],
    'cable_hdmi' => [
        'label' => 'Câble / connectique défectueux (HDMI, etc.)',
        'sensible' => false,
        'circuit' => 'sg',
        'categorie' => 'reglables_sg',
    ],
    'telecommande' => [
        'label' => 'Télécommande qui ne fonctionne pas',
        'sensible' => false,
        'circuit' => 'sg',
        'categorie' => 'reglables_sg',
    ],
    'salle_non_nettoyee' => [
        'label' => 'Salle non nettoyée par les techniciens de surface',
        'sensible' => false,
        'circuit' => 'sg',
        'categorie' => 'reglables_sg',
    ],
];

const SENSITIVE_TYPES = ['harcelement', 'mauvais_comportements'];

const ROLE_LABELS = [
    'admin' => 'Administrateur',
    'direction' => 'Direction IUA',
    'directrice_corniche' => 'Directrice de la Corniche',
    'surveillant_general' => 'Surveillant général',
];

const SENSITIVE_MEASURES = [
    'renvoi' => 'Renvoi définitif',
    'conseil_discipline' => 'Traduction en conseil de discipline',
    'avertissement' => 'Avertissement / Blâme officiel',
    'autre_mesure' => 'Autre mesure administrative',
];

function app_base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptPath = isset($_SERVER['SCRIPT_FILENAME']) ? realpath((string) $_SERVER['SCRIPT_FILENAME']) : false;
    $appRoot = realpath(ROOT_PATH);

    if ($scriptName !== '' && $scriptPath && $appRoot) {
        $scriptNorm = str_replace('\\', '/', $scriptPath);
        $rootNorm = str_replace('\\', '/', rtrim($appRoot, '\\/'));
        if (stripos($scriptNorm, $rootNorm) === 0) {
            $relative = substr($scriptNorm, strlen($rootNorm));
            if ($relative !== '' && substr($scriptName, -strlen($relative)) === $relative) {
                $base = rtrim(substr($scriptName, 0, strlen($scriptName) - strlen($relative)), '/');
                return $base;
            }
        }
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    if ($docRoot && $appRoot) {
        $docNorm = str_replace('\\', '/', rtrim($docRoot, '\\/'));
        $rootNorm = str_replace('\\', '/', rtrim($appRoot, '\\/'));
        if (stripos($rootNorm, $docNorm) === 0) {
            $rel = trim(substr($rootNorm, strlen($docNorm)), '/');
            $base = $rel === '' ? '' : '/' . $rel;
            return $base;
        }
    }

    $base = '';
    return $base;
}

function is_https_request(): bool
{
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off') {
        return true;
    }

    $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    if ($forwardedProto === 'https') {
        return true;
    }

    $requestScheme = strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? ''));
    if ($requestScheme === 'https') {
        return true;
    }

    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function app_origin_url(): string
{
    $scheme = is_https_request() ? 'https' : 'http';
    $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'vigie-iua.onrender.com'));
    if ($host === '') {
        $host = 'vigie-iua.onrender.com';
    }
    return $scheme . '://' . $host;
}

function app_url(string $path = ''): string
{
    $clean = '/' . ltrim($path, '/');
    if ($clean === '//') {
        $clean = '/';
    }
    $base = app_base_url();
    return ($base === '' && $clean === '/') ? '/' : $base . $clean;
}

function app_absolute_url(string $path = ''): string
{
    return app_origin_url() . app_url($path);
}

function secret_login_slug(): string
{
    static $slug = null;
    if ($slug !== null) {
        return $slug;
    }

    $envSlug = trim((string) getenv('VIGIE_SECRET_LOGIN_SLUG'));
    if ($envSlug !== '' && preg_match('/^[a-zA-Z0-9_-]{20,100}$/', $envSlug)) {
        $slug = $envSlug;
        return $slug;
    }

    $localFile = INCLUDES_PATH . DIRECTORY_SEPARATOR . 'local_secrets.php';
    if (is_file($localFile)) {
        include_once $localFile;
        if (defined('LOCAL_SECRET_LOGIN_SLUG')) {
            $localSlug = trim((string) LOCAL_SECRET_LOGIN_SLUG);
            if ($localSlug !== '' && preg_match('/^[a-zA-Z0-9_-]{20,100}$/', $localSlug)) {
                $slug = $localSlug;
                return $slug;
            }
        }
    }

    $slug = '';
    return $slug;
}

function secret_login_url(): string
{
    $slug = secret_login_slug();
    return $slug !== '' ? app_url('/' . $slug) : app_url('/index.php');
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
