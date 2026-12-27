<?php
require_once __DIR__ . '/book_items.php';
require_once __DIR__ . '/books.php';

// Deliberately omit account information, server file paths, chat and credentials.
const BOOK_FIELDS = 'title, description, genre, target_word_count, status';
const BACKUP_TABLES = [
    'book_items' => 'id, parent_id, item_type, title, synopsis, content, position, status, label, trash_root_id, trashed_at',
    'item_metadata' => 'item_id, meta_key, meta_value',
    'snapshots' => 'item_id, title, content, synopsis, automatic, snapshot_date',
    'book_outline_notes' => 'outline_text',
    'outline_snapshots' => 'title, content, automatic, snapshot_date',
    'characters' => 'name, role, age, gender, physical_description, personality, speech_patterns, voice_description, dialogue_examples, background, motivation, arc, relationships, notes, ai_generated',
    'locations' => 'name, description, atmosphere, significance, notes',
    'plot_threads' => 'title, description, thread_type, status, color',
];

function bookBackup($bookId, $userId): array {
    $pdo = getDBConnection();
    $pdo->beginTransaction();
    try {
        $book = getBook($bookId, $userId);
        if (!$book) throw new DomainException('Book not found.');
        $backup = [
            'format' => 'vibewriter-book-v1',
            'book' => array_intersect_key($book, array_flip(explode(', ', BOOK_FIELDS))),
        ];
        foreach (BACKUP_TABLES as $table => $fields) {
            $itemScoped = in_array($table, ['item_metadata', 'snapshots'], true);
            $where = $itemScoped ? 'item_id IN (SELECT id FROM book_items WHERE book_id = ?)' : 'book_id = ?';
            $order = $table === 'book_outline_notes' ? '' : ' ORDER BY id';
            $stmt = $pdo->prepare("SELECT $fields FROM $table WHERE $where$order");
            $stmt->execute([$bookId]);
            $backup[$table] = $stmt->fetchAll();
        }
        $pdo->commit();
        return $backup;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function backupFields($row, string $fields): array {
    if (!is_array($row)) throw new DomainException('Invalid backup row.');
    $values = [];
    foreach (explode(', ', $fields) as $key) {
        if (!array_key_exists($key, $row) || !(is_string($row[$key]) || is_int($row[$key]) || $row[$key] === null)) {
            throw new DomainException('Missing or invalid backup field.');
        }
        $values[$key] = $row[$key];
    }
    return $values;
}

function backupInsert(PDO $pdo, string $table, array $values): int {
    // Names come exclusively from the column lists above.
    $fields = implode(', ', array_keys($values));
    $marks = implode(',', array_fill(0, count($values), '?'));
    $pdo->prepare("INSERT INTO $table ($fields) VALUES ($marks)")->execute(array_values($values));
    return (int)$pdo->lastInsertId();
}

function restoreBookBackup(array $backup, $userId): int {
    if (($backup['format'] ?? '') !== 'vibewriter-book-v1') {
        throw new DomainException('Choose a VibeWriter book backup.');
    }
    $book = backupFields($backup['book'] ?? null, BOOK_FIELDS);
    foreach (BACKUP_TABLES as $table => $_) {
        if (!isset($backup[$table]) || !is_array($backup[$table]) || !array_is_list($backup[$table])) {
            throw new DomainException('Incomplete backup.');
        }
    }

    $pdo = getDBConnection();
    $pdo->beginTransaction();
    try {
        // Never modify an existing book, even when IDs or titles match.
        $newBook = backupInsert($pdo, 'books', ['user_id' => $userId] + $book);
        $ids = [];
        $parents = [];
        $trash = [];
        foreach ($backup['book_items'] as $entry) {
            $row = backupFields($entry, BACKUP_TABLES['book_items']);
            $old = $row['id'];
            if (!is_int($old) || $old < 1 || isset($ids[$old])) throw new DomainException('Invalid section identifier.');
            $parents[$old] = $row['parent_id'];
            $trash[$old] = $row['trash_root_id'];
            unset($row['id'], $row['parent_id'], $row['trash_root_id']);
            $row['word_count'] = manuscriptWordCount((string)$row['content']);
            $ids[$old] = backupInsert($pdo, 'book_items', ['book_id' => $newBook] + $row);
        }
        // A child can precede its parent in the backup. Validate the entire
        // tree and map every reference to a row in the newly created book.
        $valid = [];
        $link = $pdo->prepare('UPDATE book_items SET parent_id = ?, trash_root_id = ? WHERE id = ? AND book_id = ?');
        foreach ($ids as $old => $id) {
            $seen = [];
            $cursor = $old;
            while ($cursor !== null && !isset($valid[$cursor])) {
                if (!isset($ids[$cursor]) || isset($seen[$cursor])) throw new DomainException('Invalid binder hierarchy.');
                $seen[$cursor] = true;
                $cursor = $parents[$cursor];
            }
            $valid += $seen;
            $root = $trash[$old];
            $parent = $parents[$old];
            if (($root !== null && ($trash[$root] ?? null) !== $root) ||
                ($root !== $old && ($trash[$parent] ?? null) !== $root)) {
                throw new DomainException('Invalid trash hierarchy.');
            }
            $link->execute([$ids[$parent] ?? null, $ids[$root] ?? null, $id, $newBook]);
        }
        foreach (BACKUP_TABLES as $table => $fields) {
            if ($table === 'book_items') continue;
            foreach ($backup[$table] as $entry) {
                $row = backupFields($entry, $fields);
                if (array_key_exists('item_id', $row)) {
                    $row['item_id'] = $ids[$row['item_id']] ?? throw new DomainException('Missing section.');
                } else {
                    $row['book_id'] = $newBook;
                }
                backupInsert($pdo, $table, $row);
            }
        }
        updateBookWordCount($newBook);
        $pdo->commit();
        return $newBook;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function exportManuscript(array $book, bool $markdown): string {
    $parts = [($markdown ? '# ' : '') . $book['title']];
    $walk = function (array $nodes) use (&$walk, &$parts, $markdown) {
        foreach ($nodes as $item) {
            if (in_array($item['item_type'], ['chapter', 'scene'], true)) {
                $heading = $item['item_type'] === 'chapter' ? '## ' : '### ';
                $parts[] = ($markdown ? $heading : '') . $item['title'];
                $text = writingText((string)$item['content']);
                if ($text !== '') {
                    $parts[] = $markdown ? preg_replace("/\n+/", "\n\n", $text) : $text;
                }
            }
            if (isset($item['children'])) $walk($item['children']);
        }
    };
    $walk(buildTree(getBookItems($book['id'])));
    $text = implode("\n\n", $parts) . "\n";
    return $markdown ? str_replace('<', '&lt;', $text) : $text;
}
