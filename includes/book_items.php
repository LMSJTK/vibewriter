<?php
/**
 * Book Items Management (Hierarchical Structure)
 * VibeWriter - AI-Powered Book Writing Tool
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/manuscript.php';

/**
 * Get all items for a book in hierarchical structure
 */
function getBookItems($bookId) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT * FROM book_items
        WHERE book_id = ? AND trash_root_id IS NULL
        ORDER BY position ASC, id ASC
    ");
    $stmt->execute([$bookId]);
    return $stmt->fetchAll();
}

/**
 * Get a single book item
 */
function getBookItem($itemId, $bookId) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT * FROM book_items
        WHERE id = ? AND book_id = ? AND trash_root_id IS NULL
    ");
    $stmt->execute([$itemId, $bookId]);
    return $stmt->fetch();
}

/**
 * Create a new book item (chapter, scene, note, etc.)
 */
function createBookItem($bookId, $parentId, $itemType, $title, $synopsis = '', $content = '') {
    return writeBook($bookId, function ($pdo) use ($bookId, $parentId, $itemType, $title, $synopsis, $content) {
        if ($parentId !== null) {
            checkedItem($bookId, $parentId);
        }
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM book_items
            WHERE book_id = ? AND parent_id <=> ?');
        $stmt->execute([$bookId, $parentId]);
        $position = $stmt->fetchColumn();
        $stmt = $pdo->prepare('INSERT INTO book_items
            (book_id, parent_id, item_type, title, synopsis, content, position, word_count)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$bookId, $parentId, $itemType, $title, $synopsis, $content, $position, manuscriptWordCount($content)]);
        $id = $pdo->lastInsertId();
        updateBookWordCount($bookId);
        return ['item_id' => $id];
    });
}

/** Both the editor and existing assistant tools go through this writer.
 * Metadata-only changes never advance or overwrite the editor revision. */
function updateBookItem($itemId, $bookId, $data, $revision = null) {
    return writeBook($bookId, function ($pdo) use ($itemId, $bookId, $data, $revision) {
        $item = checkedItem($bookId, $itemId);
        $metadata = $data['metadata'] ?? [];
        $updates = array_intersect_key($data, array_flip(['title', 'synopsis', 'content', 'status', 'label']));
        if (!is_array($metadata) || (!$updates && !$metadata)) {
            throw new DomainException('No fields to update.');
        }
        foreach ($updates as $value) {
            if (!is_string($value)) {
                throw new DomainException('Invalid item value.');
            }
        }
        if (isset($updates['synopsis']) && strlen($updates['synopsis']) > 65535) {
            throw new DomainException('The synopsis is too long. Shorten it or move text into the draft.');
        }
        $textChanged = false;
        foreach (['content', 'synopsis'] as $key) {
            if (isset($updates[$key]) && $updates[$key] !== (string)$item[$key]) {
                $textChanged = true;
            }
        }
        $next = (int)$item['revision'];
        if ($textChanged) {
            if ($revision !== null) {
                requireRevision($item, $revision);
            }
            recordVersion($pdo, $bookId, $item, (string)$item['content'],
                $revision === null ? 'Before assistant edit' : 'Automatic backup', $revision !== null);
            $updates['revision'] = ++$next;
        }
        if (isset($updates['content'])) {
            $updates['word_count'] = manuscriptWordCount($updates['content']);
        }
        if ($updates) {
            $set = implode(' = ?, ', array_keys($updates)) . ' = ?';
            $stmt = $pdo->prepare("UPDATE book_items SET $set WHERE id = ? AND book_id = ?");
            $stmt->execute(array_merge(array_values($updates), [$itemId, $bookId]));
        }
        foreach ($metadata as $key => $value) {
            if (!is_string($key) || !is_string($value) || strlen($value) > 65535) {
                throw new DomainException('Invalid metadata value.');
            }
            setItemMetadata($itemId, strtolower(trim($key)), $value);
        }
        return ['revision' => $next, 'word_count' => (int)($updates['word_count'] ?? $item['word_count']),
            'book_word_count' => updateBookWordCount($bookId)];
    });
}

/** Keep every child, snapshot and metadata row. A separate trash operation
 * on a child must stay separate when its parent is removed later. */
function deleteBookItem($itemId, $bookId) {
    return writeBook($bookId, function ($pdo) use ($bookId, $itemId) {
        checkedItem($bookId, $itemId);
        $stmt = $pdo->prepare('SELECT id, parent_id FROM book_items WHERE book_id = ? AND trash_root_id IS NULL');
        $stmt->execute([$bookId]);
        $children = [];
        foreach ($stmt as $row) {
            $children[$row['parent_id']][] = $row['id'];
        }
        $stack = [$itemId];
        $ids = [];
        while ($stack) {
            $id = array_pop($stack);
            if (!isset($ids[$id])) {
                $ids[$id] = $id;
                foreach ($children[$id] ?? [] as $child) {
                    $stack[] = $child;
                }
            }
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE book_items SET trash_root_id = ?, trashed_at = NOW()
            WHERE book_id = ? AND id IN ($marks)")->execute(array_merge([$itemId, $bookId], array_values($ids)));
        updateBookWordCount($bookId);
        return [];
    });
}

/**
 * Reorder book items
 */
function reorderBookItems($bookId, $parentId, $items) {
    $pdo = getDBConnection();

    try {
        $pdo->beginTransaction();

        $positionedItems = array_values($items);

        foreach ($positionedItems as $position => $itemId) {
            $stmt = $pdo->prepare("
                UPDATE book_items
                SET position = ?, parent_id = ?
                WHERE id = ? AND book_id = ? AND trash_root_id IS NULL
            ");
            $stmt->execute([
                $position,
                $parentId,
                $itemId,
                $bookId
            ]);
        }

        $pdo->commit();
        return ['success' => true];
    } catch (PDOException $e) {
        $pdo->rollBack();
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Build hierarchical tree structure from flat array
 */
function buildTree($items, $parentId = null) {
    $branch = [];

    foreach ($items as $item) {
        if ($item['parent_id'] == $parentId) {
            $children = buildTree($items, $item['id']);
            if ($children) {
                $item['children'] = $children;
            }
            $branch[] = $item;
        }
    }

    return $branch;
}

/**
 * Update book's total word count
 */
function updateBookWordCount($bookId) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        UPDATE books
        SET current_word_count = (
            SELECT COALESCE(SUM(word_count), 0)
            FROM book_items
            WHERE book_id = ? AND trash_root_id IS NULL AND item_type IN ('scene', 'chapter')
        )
        WHERE id = ?
    ");
    $stmt->execute([$bookId, $bookId]);

    $stmt = $pdo->prepare("SELECT current_word_count FROM books WHERE id = ?");
    $stmt->execute([$bookId]);
    return (int)($stmt->fetchColumn() ?: 0);
}

/**
 * Get item metadata
 */
function getItemMetadata($itemId) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT meta_key, meta_value
        FROM item_metadata
        WHERE item_id = ?
    ");
    $stmt->execute([$itemId]);
    $metadata = [];
    foreach ($stmt->fetchAll() as $row) {
        $metadata[strtolower($row['meta_key'])] = $row['meta_value'];
    }
    return $metadata;
}

/**
 * Set item metadata
 */
function setItemMetadata($itemId, $metaKey, $metaValue) {
    $pdo = getDBConnection();

    // Check if exists
    $stmt = $pdo->prepare("
        SELECT id FROM item_metadata
        WHERE item_id = ? AND meta_key = ?
    ");
    $stmt->execute([$itemId, $metaKey]);

    if ($stmt->fetch()) {
        // Update
        $stmt = $pdo->prepare("
            UPDATE item_metadata
            SET meta_value = ?
            WHERE item_id = ? AND meta_key = ?
        ");
        $stmt->execute([$metaValue, $itemId, $metaKey]);
    } else {
        // Insert
        $stmt = $pdo->prepare("
            INSERT INTO item_metadata (item_id, meta_key, meta_value)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$itemId, $metaKey, $metaValue]);
    }
}
?>
