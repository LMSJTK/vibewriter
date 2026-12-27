<?php
/**
 * Database Configuration
 * VibeWriter - AI-Powered Book Writing Tool
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'vibewriter');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Create PDO connection
function getDBConnection() {
    static $pdo = null;

    if ($pdo === null) {
        try {
            $host = getenv('VIBEWRITER_DB_HOST') ?: DB_HOST;
            $name = getenv('VIBEWRITER_DB_NAME') ?: DB_NAME;
            $dsn = "mysql:host=" . $host . ";dbname=" . $name . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $user = getenv('VIBEWRITER_DB_USER') ?: DB_USER;
            $pass = getenv('VIBEWRITER_DB_PASS');
            $pdo = new PDO($dsn, $user, $pass === false ? DB_PASS : $pass, $options);
        } catch (PDOException $e) {
            throw new RuntimeException("Database connection failed.", 0, $e);
        }
    }

    return $pdo;
}

// Test connection
function testConnection() {
    try {
        $pdo = getDBConnection();
        return true;
    } catch (Exception $e) {
        return false;
    }
}
?>
