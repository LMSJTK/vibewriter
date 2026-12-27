<?php
require_once __DIR__ . '/../includes/writing_api.php';
[$bookId, $itemId, $data] = writingRequest();
if (!$itemId && ($data['target'] ?? '') !== 'outline') {
    writingError('Select a section or the outline.');
}
$title = $data['title'] ?? '';
if (!is_string($title) || strlen($title) > 255) {
    writingError('Choose a shorter snapshot name.');
}
writingResult(createSnapshot($bookId, $itemId, $data['revision'] ?? null, $title));
