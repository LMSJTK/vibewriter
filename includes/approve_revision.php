<?php
require_once __DIR__ . '/discussions.php';

/** Only an explicit approval request reaches this path. Never trust a
 * replacement, selection, or base revision supplied by the browser. */
function approveRevision(int $book, int $writer, int $item, array $data): array {
    return writeBook($book, function ($pdo) use ($book, $writer, $item, $data) {
        if (($data['approve'] ?? null) !== true || !is_int($data['thread_id'] ?? null)
            || !is_int($data['turn_id'] ?? null) || !is_int($data['version'] ?? null)) {
            throw new DomainException('Review and approve a specific suggestion first.');
        }
        $thread = discussionThread($book, $writer, $item, $data['thread_id'], $data['version']);
        $turn = pendingSuggestion($thread['id'], $data['turn_id']);
        $row = checkedItem($book, $item);
        requireRevision($row, $data['revision'] ?? null);
        if ((int)$row['revision'] !== $turn['revision'] || !in_array($row['item_type'], ['chapter','scene'], true)) {
            throw new DomainException('The draft has changed. Select the current text and request a new suggestion.', 409);
        }
        [$content, $approved] = applyRevisionParts((string)$row['content'], $turn, $data['parts'] ?? null);
        $snapshot = recordVersion($pdo, $book, $row, (string)$row['content'], 'Before approved revision');
        $pdo->prepare('UPDATE book_items SET content = ?, word_count = ?, revision = revision + 1 WHERE id = ? AND book_id = ?')
            ->execute([$content, manuscriptWordCount($content), $item, $book]);
        updateBookWordCount($book);
        $pdo->prepare("UPDATE writing_turns SET status = 'applied', applied_text = ? WHERE id = ?")
            ->execute([$approved, $turn['id']]);
        $pdo->prepare("UPDATE writing_threads SET version = version + 1 WHERE id = ?")->execute([$thread['id']]);
        return ['snapshot_id' => $snapshot, 'revision' => $turn['revision'] + 1];
    });
}
