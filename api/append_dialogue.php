<?php
require_once __DIR__ . '/../includes/writing_api.php';
[$bookId, $itemId, $data] = writingRequest(true);
$text = $data['text'] ?? null;
if (!is_string($text) || trim($text) === '') writingError('Enter the dialogue to append.');
writingResult(writeBook($bookId, function ($pdo) use ($bookId, $itemId, $data, $text) {
    $item = checkedItem($bookId, $itemId);
    if ($item['item_type'] !== 'scene') throw new DomainException('Choose a scene.');
    requireRevision($item, $data['revision'] ?? null);
    recordVersion($pdo, $bookId, $item, (string)$item['content'], 'Before adding dialogue');
    $content = $item['content'] ?? '';
    foreach (preg_split('/\R/u', trim($text)) as $line) {
        $content .= '<p>' . ($line === '' ? '<br>' : h($line)) . '</p>';
    }
    $pdo->prepare('UPDATE book_items SET content = ?, word_count = ?, revision = revision + 1 WHERE id = ? AND book_id = ?')
        ->execute([$content, manuscriptWordCount($content), $itemId, $bookId]);
    updateBookWordCount($bookId);
    return [];
}));
