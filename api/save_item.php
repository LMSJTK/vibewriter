<?php
require_once __DIR__ . '/../includes/writing_api.php';
require_once __DIR__ . '/../includes/vibes.php';
[$bookId, $itemId, $data] = writingRequest(true);
if (!is_string($data['content'] ?? null) || !is_string($data['synopsis'] ?? null) || !is_int($data['revision'] ?? null)) {
    writingError('Content, synopsis and revision are required.');
}
$result = updateBookItem($itemId, $bookId, [
    'content' => $data['content'], 'synopsis' => $data['synopsis']
], $data['revision']);
if ($result['success']) {
    $book = getBook($bookId, getCurrentUserId());
    $milestone = detectVibeMilestone($book, $result['book_word_count']);
    $result['vibe_needed'] = (bool)$milestone;
    $result['vibe_label'] = $milestone['label'] ?? null;
    $result['vibe_value'] = $milestone['value'] ?? null;
}
writingResult($result);
