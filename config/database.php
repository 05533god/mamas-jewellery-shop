<?php
/**
 * PDO MySQL Database Connection
 */

require_once __DIR__ . '/app.php';

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = envVal('DB_HOST', '127.0.0.1');
    $port = envVal('DB_PORT', '3306');
    $db   = envVal('DB_NAME', 'mamas_jewelry_db');
    $user = envVal('DB_USER', 'root');
    $pass = envVal('DB_PASS', '');

    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        if (php_sapi_name() === 'cli') {
            throw $e;
        }
        http_response_code(500);
        die('Database connection error. Please ensure MySQL is running and mamas_jewelry_db is imported.');
    }

    return $pdo;
}
