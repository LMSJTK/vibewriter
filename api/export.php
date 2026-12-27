<?php
require_once __DIR__ . '/../includes/book_backup.php';
header('Cache-Control: private, no-store');
if (!isLoggedIn() || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(403);
    exit;
}
$book = getBook((int)($_GET['book_id'] ?? 0), getCurrentUserId());
if (!$book) {
    http_response_code(404);
    exit;
}
$format = $_GET['format'] ?? '';
$types = ['txt' => 'text/plain', 'md' => 'text/markdown', 'backup' => 'application/json'];
if (!isset($types[$format])) {
    http_response_code(400);
    exit;
}
$extension = $format === 'backup' ? 'json' : $format;
$body = $format === 'backup'
    ? json_encode(bookBackup($book['id'], getCurrentUserId()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
    : exportManuscript($book, $format === 'md');
header('Content-Type: ' . $types[$format] . '; charset=utf-8');
header('Content-Disposition: attachment; filename="vibewriter-' . $book['id'] . '.' . $extension . '"');
echo $body;
