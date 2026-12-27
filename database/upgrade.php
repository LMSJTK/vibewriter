<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/schema.php';
$pdo = getDBConnection();
installWritingSchema($pdo);
echo "VibeWriter schema is up to date.\n";
