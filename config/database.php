<?php
/**
 * Connexion à la base de données PostgreSQL via PDO.
 * Requêtes préparées activées par défaut (émulation désactivée).
 */

define('DB_HOST', 'aws-0-eu-central-1.pooler.supabase.com');
define('DB_PORT', 5432);
define('DB_NAME', 'postgres');
define('DB_USER', 'postgres.jgcbohgewdlhqhrekvag');
define('DB_PASS', 'BMWS20800303?');

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';sslmode=require';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // vraies requêtes préparées
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Affichage élégant et explicatif en cas d'arrêt de MySQL
            http_response_code(503);
            require __DIR__ . '/db_error.php';
            exit;
        }
    }
    return $pdo;
}
