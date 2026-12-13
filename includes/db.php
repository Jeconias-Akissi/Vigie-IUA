<?php
declare(strict_types=1);

final class Database
{
    private static $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if (defined('DB_SSL') && DB_SSL) {
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
            if (defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $caCandidates = [
                    (string) (getenv('VIGIE_DB_SSL_CA') ?: ''),
                    '/etc/ssl/certs/ca-certificates.crt',
                    '/etc/pki/tls/certs/ca-bundle.crt',
                ];
                foreach ($caCandidates as $caPath) {
                    if ($caPath !== '' && is_file($caPath)) {
                        $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                        break;
                    }
                }
            }
        }

        try {
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('[Vigie IUA DB] ' . $e->getMessage());
            throw new RuntimeException('Service temporairement indisponible.');
        }

        return self::$instance;
    }
}
