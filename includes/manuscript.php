<?php
// Loaded by book_items.php.

/** Serialize writes per book, including the aggregate word count and the
 * initially missing outline row. Always check user ownership at the API. */
function writeBook($bookId, callable $operation): array {
    $pdo = getDBConnection();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id FROM books WHERE id = ? FOR UPDATE");
        $stmt->execute([$bookId]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Book not found.', 404);
        }
        $result = $operation($pdo);
        $pdo->commit();
        return ['success' => true] + $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof DomainException) {
            return ['success' => false, 'message' => $e->getMessage(), 'status' => $e->getCode() ?: 400];
        }
        error_log('VibeWriter book write failed. ' . $e->getMessage());
        return ['success' => false, 'message' => 'Save failed. Your changes are still in the editor.', 'status' => 500];
    }
}

function writingText(string $html): string {
    // Keep paragraph boundaries and literal angle brackets encoded by Quill.
    $text = preg_replace('~<(?:br\b[^>]*|/(?:p|div|li|h[1-6]|blockquote|pre))>~i', "\n", $html);
    $text = preg_replace('~<li\b[^>]*>~i', '• ', $text);
    $text = preg_replace('~</?[a-z][a-z0-9:-]*(?:\s[^>]*)?/?>~i', '', $text);
    return trim(str_replace(["\r\n", "\r", "\u{00a0}"], ["\n", "\n", ' '],
        html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function manuscriptWordCount(string $html): int {
    return preg_match_all("/[\\p{L}\\p{N}][\\p{L}\\p{M}\\p{N}’'-]*/u", writingText($html));
}

function checkedItem($bookId, $itemId): array {
    $item = getBookItem($itemId, $bookId);
    if (!$item) {
        throw new DomainException('This section is missing or in the trash.', 404);
    }
    return $item;
}

function readOutline($bookId): array {
    $stmt = getDBConnection()->prepare("SELECT outline_text AS content, revision FROM book_outline_notes WHERE book_id = ?");
    $stmt->execute([$bookId]);
    return $stmt->fetch() ?: ['content' => '', 'revision' => 0];
}

function requireRevision($row, $revision): void {
    if (!is_int($revision) || $revision < 0) {
        throw new DomainException('Reload this page to get a current revision.', 400);
    }
    if ((int)$row['revision'] !== $revision) {
        throw new DomainException('A newer version exists. Copy your changes before reloading.', 409);
    }
}

/** A null item means the book outline. Old snapshots have a null synopsis,
 * which means that a restore must leave the current synopsis intact. */
function recordVersion(PDO $pdo, $bookId, $item, string $content, string $title, bool $automatic = false): ?int {
    if ($automatic) {
        if ($content === '' && empty($item['synopsis'])) {
            return null;
        }
        $source = $item ? 'snapshots WHERE item_id' : 'outline_snapshots WHERE book_id';
        $recent = $pdo->prepare("SELECT id FROM $source = ? AND automatic = 1
            AND snapshot_date >= CURRENT_TIMESTAMP - INTERVAL 5 MINUTE LIMIT 1");
        $recent->execute([$item['id'] ?? $bookId]);
        if ($recent->fetchColumn()) {
            return null;
        }
    }
    if ($item) {
        $insert = $pdo->prepare("INSERT INTO snapshots (item_id, title, content, synopsis, automatic) VALUES (?, ?, ?, ?, ?)");
        $insert->execute([$item['id'], $title, $content, $item['synopsis'] ?? '', (int)$automatic]);
    } else {
        $insert = $pdo->prepare("INSERT INTO outline_snapshots (book_id, title, content, automatic) VALUES (?, ?, ?, ?)");
        $insert->execute([$bookId, $title, $content, (int)$automatic]);
    }
    return (int)$pdo->lastInsertId();
}

function storeOutline(PDO $pdo, $bookId, string $content): void {
    $stmt = $pdo->prepare("INSERT INTO book_outline_notes (book_id, outline_text, revision)
        VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE outline_text = VALUES(outline_text), revision = revision + 1");
    $stmt->execute([$bookId, $content]);
}

function saveOutline($bookId, string $content, $revision): array {
    return writeBook($bookId, function ($pdo) use ($bookId, $content, $revision) {
        $old = readOutline($bookId);
        if ($content === (string)$old['content']) {
            return ['revision' => (int)$old['revision']];
        }
        requireRevision($old, $revision);
        recordVersion($pdo, $bookId, null, (string)$old['content'], 'Automatic backup', true);
        storeOutline($pdo, $bookId, $content);
        return ['revision' => $revision + 1];
    });
}

function createSnapshot($bookId, $itemId, $revision, string $title): array {
    return writeBook($bookId, function ($pdo) use ($bookId, $itemId, $revision, $title) {
        $row = $itemId ? checkedItem($bookId, $itemId) : readOutline($bookId);
        requireRevision($row, $revision);
        $id = recordVersion($pdo, $bookId, $itemId ? $row : null, (string)$row['content'], trim($title) ?: 'Snapshot');
        return ['snapshot_id' => $id];
    });
}

function versionHistory($bookId, $itemId, $id = null): array {
    $source = $itemId ? 'snapshots WHERE item_id' : 'outline_snapshots WHERE book_id';
    $cols = 'id, title, snapshot_date, automatic';
    if ($id) {
        $cols .= $itemId ? ', content, synopsis' : ', content';
    }
    $stmt = getDBConnection()->prepare("SELECT $cols FROM $source = ?" .
        ($id ? ' AND id = ?' : ' ORDER BY id DESC'));
    $params = [$itemId ?: $bookId];
    if ($id) {
        $params[] = $id;
    }
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function restoreSnapshot($bookId, $itemId, $revision, $id): array {
    return writeBook($bookId, function ($pdo) use ($bookId, $itemId, $revision, $id) {
        $row = $itemId ? checkedItem($bookId, $itemId) : readOutline($bookId);
        requireRevision($row, $revision);
        $saved = versionHistory($bookId, $itemId, $id)[0] ?? null;
        if (!$saved || !$id) {
            throw new DomainException('Snapshot not found.', 404);
        }
        recordVersion($pdo, $bookId, $itemId ? $row : null, (string)$row['content'], 'Before restore');
        if ($itemId) {
            $stmt = $pdo->prepare("UPDATE book_items SET content = ?, synopsis = COALESCE(?, synopsis),
                word_count = ?, revision = revision + 1 WHERE id = ? AND book_id = ?");
            $stmt->execute([$saved['content'], $saved['synopsis'], manuscriptWordCount($saved['content']), $itemId, $bookId]);
            updateBookWordCount($bookId);
        } else {
            storeOutline($pdo, $bookId, $saved['content']);
        }
        return ['revision' => $revision + 1];
    });
}

function listTrash($bookId): array {
    $stmt = getDBConnection()->prepare("SELECT id, title, item_type, trashed_at FROM book_items
        WHERE book_id = ? AND trash_root_id = id ORDER BY trashed_at DESC, id DESC");
    $stmt->execute([$bookId]);
    return $stmt->fetchAll();
}

function restoreFromTrash($bookId, $rootId): array {
    return writeBook($bookId, function ($pdo) use ($bookId, $rootId) {
        $stmt = $pdo->prepare("SELECT parent_id FROM book_items WHERE book_id = ? AND id = ? AND trash_root_id = id");
        $stmt->execute([$bookId, $rootId]);
        $root = $stmt->fetch();
        if (!$root) {
            throw new DomainException('This item is no longer in the trash.', 404);
        }
        // Do not revive a parent or sibling deleted in a separate operation.
        if ($root['parent_id'] && !getBookItem($root['parent_id'], $bookId)) {
            $pdo->prepare('UPDATE book_items SET parent_id = NULL WHERE id = ? AND book_id = ?')
                ->execute([$rootId, $bookId]);
        }
        $pdo->prepare('UPDATE book_items SET trash_root_id = NULL, trashed_at = NULL,
            revision = revision + 1 WHERE book_id = ? AND trash_root_id = ?')->execute([$bookId, $rootId]);
        updateBookWordCount($bookId);
        return ['item_id' => $rootId];
    });
}
