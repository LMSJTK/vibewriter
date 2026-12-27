<?php
require_once __DIR__ . '/../includes/writing_api.php';
[$bookId, $itemId, $data] = writingRequest();
$action = $data['action'] ?? '';
if ($action === 'trash') {
    jsonResponse(['success' => true, 'items' => listTrash($bookId)]);
}
if ($action === 'recover') {
    $root = filter_var($data['trash_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$root) writingError('Select a deleted item.');
    writingResult(restoreFromTrash($bookId, $root));
}
if (!$itemId && ($data['target'] ?? '') !== 'outline') {
    writingError('Select a section or the outline.');
}
if ($action === 'history') {
    jsonResponse(['success' => true, 'items' => versionHistory($bookId, $itemId)]);
}
$id = filter_var($data['snapshot_id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) writingError('Select a snapshot.');
if ($action === 'restore') {
    writingResult(restoreSnapshot($bookId, $itemId, $data['revision'] ?? null, $id));
}
if ($action === 'preview') {
    $row = versionHistory($bookId, $itemId, $id)[0] ?? null;
    if (!$row) writingError('Snapshot not found.', 404);
    jsonResponse(['success' => true, 'content' => $row['content'], 'synopsis' => $row['synopsis'] ?? null]);
}
writingError('Unknown recovery action.');
