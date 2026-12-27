<?php
require_once __DIR__ . '/books.php';
require_once __DIR__ . '/book_items.php';
require_once __DIR__ . '/discussion_model.php';
require_once __DIR__ . '/passage.php';
require_once __DIR__ . '/revision_review.php';

function discussionThreads(int $book, int $writer): array {
    $stmt = getDBConnection()->prepare("SELECT t.id, t.item_id, t.title, b.title AS section
        FROM writing_threads t LEFT JOIN book_items b ON t.item_id = b.id AND t.book_id = b.book_id
        WHERE t.book_id = ? AND t.user_id = ?
        AND (t.item_id IS NULL OR (b.id IS NOT NULL AND b.trash_root_id IS NULL))
        ORDER BY t.updated_at DESC, t.id DESC");
    $stmt->execute([$book, $writer]);
    return $stmt->fetchAll();
}

function discussionThread(int $book, int $writer, ?int $item, int $id, ?int $version = null): array {
    $stmt = getDBConnection()->prepare("SELECT id, title, notes, version FROM writing_threads
        WHERE id = ? AND book_id = ? AND user_id = ? AND item_id <=> ?");
    $stmt->execute([$id, $book, $writer, $item]);
    $row = $stmt->fetch();
    if (!$row) throw new DomainException('Discussion not found for this section.', 404);
    if ($version !== null && $version !== (int)$row['version']) {
        throw new DomainException('The discussion changed in another tab. Refresh the discussion and try again.', 409);
    }
    return $row;
}

function discussionTurns(int $id, int $before = 0): array {
    $stmt = getDBConnection()->prepare("SELECT id, prompt, reply, applied_text, passage, passage_start, revision, status, model, created_at
        FROM writing_turns WHERE thread_id = ? AND (? = 0 OR id < ?) ORDER BY id DESC LIMIT 31");
    $stmt->execute([$id, $before, $before]);
    $rows = $stmt->fetchAll();
    return ['turns' => array_reverse(array_slice($rows, 0, 30)), 'earlier' => count($rows) > 30];
}

/** Only complete pairs from this thread go into the provider request.
 * Writer-curated notes stay in context even when older ideas fall out. */
function discussionHistory(array $turns): array {
    $bytes = 0;
    $pairs = [];
    foreach (array_reverse(array_slice($turns, -16)) as $turn) {
        $user = $turn['prompt'];
        if ($turn['passage'] !== null) $user .= "\nPassage discussed then\n" . $turn['passage'];
        $reply = $turn['applied_text'] ?? $turn['reply'];
        if ($turn['status'] !== 'chat') $reply = "[Suggested revision, " . $turn['status'] . "]\n" . $reply;
        $bytes += strlen($user) + strlen($reply);
        if ($bytes > 96000) break;
        array_unshift($pairs, ['role' => 'user', 'content' => $user], ['role' => 'assistant', 'content' => $reply]);
    }
    return $pairs;
}

function discussionExcerpt(string $text, int $bytes): string {
    if (strlen($text) <= $bytes) return $text;
    // Keep the cut at a UTF-8 character boundary.
    while ((ord($text[$bytes]) & 0xc0) === 0x80) $bytes--;
    return substr($text, 0, $bytes) . "\n[Excerpt ends here]";
}

function discussionContext(array $book, ?array $item, array $thread, ?string $passage): string {
    $context = ['Book' => $book['title']];
    if ($item) {
        $context['Section'] = $item['title'];
        $context['Synopsis'] = discussionExcerpt(writingText((string)$item['synopsis']), 8000);
        $context['Draft'] = discussionExcerpt(writingText((string)$item['content']), 64000);
    }
    if ($thread['notes'] !== '') $context['Decisions, story facts and style notes kept by the writer'] = $thread['notes'];
    if ($passage !== null) $context['Selected passage'] = $passage;
    $parts = [];
    foreach ($context as $key => $value) {
        if ($value !== '') $parts[] = "## $key\n$value";
    }
    return implode("\n\n", $parts);
}

function discussionState(int $book, int $writer, ?int $item, ?int $id): array {
    $list = discussionThreads($book, $writer);
    if ($id === null) {
        foreach ($list as $option) {
            if ($option['item_id'] === $item) { $id = $option['id']; break; }
        }
    }
    $thread = $id ? discussionThread($book, $writer, $item, $id) : null;
    $config = discussionModel();
    $configured = $config['key'] !== '' && function_exists('curl_init');
    $archive = getDBConnection()->prepare('SELECT 1 FROM ai_conversations WHERE book_id = ? AND user_id = ? LIMIT 1');
    $archive->execute([$book, $writer]);
    return [
        'threads' => $list, 'thread' => $thread, 'archive' => (bool)$archive->fetchColumn(),
        'model' => $config['model'], 'provider' => $config['provider'], 'configured' => $configured,
    ] + ($id ? discussionTurns($id) : ['turns' => [], 'earlier' => false]);
}

function discussionField(array $data, string $key, int $limit, bool $optional = false): string {
    $value = $data[$key] ?? '';
    if (!is_string($value) || (!$optional && trim($value) === '') || strlen($value) > $limit) {
        throw new DomainException("Check the $key field. The limit is $limit UTF-8 bytes.");
    }
    return trim($value);
}

function discussionChange(int $book, int $writer, ?int $item, array $data): array {
    return writeBook($book, function ($pdo) use ($book, $writer, $item, $data) {
        if ($item) checkedItem($book, $item);
        $action = $data['action'];
        if ($action === 'create' || $action === 'edit') {
            $title = discussionField($data, 'title', 640);
            if (preg_match('/^.{1,160}$/uD', $title) !== 1) throw new DomainException('Use a name up to 160 characters.');
            $notes = discussionField($data, 'notes', 12000, true);
        }
        if ($action === 'create') {
            $pdo->prepare('INSERT INTO writing_threads (book_id, user_id, item_id, title, notes) VALUES (?, ?, ?, ?, ?)')
                ->execute([$book, $writer, $item, $title, $notes]);
            return ['id' => (int)$pdo->lastInsertId()];
        }
        $id = $data['thread_id'];
        discussionThread($book, $writer, $item, $id, $data['version']);
        if ($action === 'edit') {
            $pdo->prepare('UPDATE writing_threads SET title = ?, notes = ?, version = version + 1 WHERE id = ?')
                ->execute([$title, $notes, $id]);
        } elseif ($action === 'dismiss' || $action === 'dismiss_all') {
            $target = pendingSuggestion($id, $data['turn_id']);
            $ids = $action === 'dismiss_all' ? array_column(passageAlternatives($target), 'id') : [$target['id']];
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("UPDATE writing_turns SET status = 'dismissed' WHERE thread_id = ? AND id IN ($marks) AND status = 'pending'");
            $stmt->execute([$id, ...$ids]);
            if (!$stmt->rowCount()) throw new DomainException('This suggestion is no longer pending.', 409);
            $pdo->prepare('UPDATE writing_threads SET version = version + 1 WHERE id = ?')->execute([$id]);
        } else {
            throw new DomainException('Unknown discussion action.');
        }
        return ['id' => $id];
    });
}

/** Resolve the context on the server. Neither the previous messages nor the
 * draft used for prompting are supplied by the browser. */
function discussionInput(int $book, int $writer, ?int $item, array $data): array {
    $thread = empty($data['thread_id']) ? ['id' => null, 'notes' => '']
        : discussionThread($book, $writer, $item, $data['thread_id'], $data['version']);
    $bookRow = getBook($book, $writer);
    if (!$bookRow) throw new DomainException('Book not found.', 404);
    $row = $item ? checkedItem($book, $item) : null;
    if ($row) requireRevision($row, $data['revision'] ?? null);
    $selection = $data['passage'] ?? null;
    $start = $data['passage_start'] ?? null;
    if ($selection !== null && (!$row || !is_string($selection) || trim($selection) === ''
        || strlen($selection) > 16000 || !is_int($start) || $start < 0 || $start > 2147483647)) {
        throw new DomainException('Choose a shorter passage, up to 16,000 UTF-8 bytes.');
    }
    $history = $thread['id'] ? discussionHistory(discussionTurns($thread['id'])['turns']) : [];
    $context = discussionContext($bookRow, $row, $thread, $selection);
    // A writer may refine an older alternative even after a long discussion.
    // Look it up by ID so another pending reply cannot silently take its place.
    if (isset($data['refine_id'])) {
        if (!is_int($data['refine_id']) || !$thread['id'] || !$row || $selection === null) {
            throw new DomainException('Select a suggestion in this discussion.');
        }
        $stmt = getDBConnection()->prepare("SELECT passage, passage_start, reply, revision FROM writing_turns
            WHERE thread_id = ? AND id = ? AND status = 'pending'");
        $stmt->execute([$thread['id'], $data['refine_id']]);
        $target = $stmt->fetch();
        if (!$target || $target['passage'] !== $selection || $target['passage_start'] !== $start
            || $target['revision'] !== $row['revision']) {
            throw new DomainException('The selected suggestion or scene has changed. Review it again.', 409);
        }
        $context .= "\n\n## Specific alternative to refine\n" . $target['reply'];
    }
    return [
        'history' => $history, 'context' => $context,
        'passage' => $selection, 'start' => $selection !== null ? $start : null, 'row' => $row,
    ];
}

function sendDiscussion(int $book, int $writer, ?int $item, array $data, ?callable $request = null): array {
    $request ??= 'requestDiscussionReply';
    $prompt = discussionField($data, 'message', 12000);
    $input = discussionInput($book, $writer, $item, $data);
    $propose = ($data['mode'] ?? 'chat') === 'propose';
    if ($propose) {
        if ($input['passage'] === null || !in_array($input['row']['item_type'] ?? '', ['chapter','scene'], true)) {
            throw new DomainException('Select text in a scene or chapter to request a revision.');
        }
        replacePassage((string)$input['row']['content'], $input['start'], $input['passage']);
    }
    $messages = $input['history'];
    $messages[] = ['role' => 'user', 'content' => $input['context'] . "\n\n## Current request\n" . $prompt];
    $config = discussionModel();
    // Do not hold a DB transaction or a PHP session lock during model calls.
    $reply = $request($config, discussionPayload($config, $messages, $propose));
    if ($propose && $reply === $input['passage']) throw new DomainException('The suggestion is unchanged. Try a different request.');
    if ($propose) replacePassage((string)$input['row']['content'], $input['start'], $input['passage'], $reply);

    return writeBook($book, function ($pdo) use ($book, $writer, $item, $data, $input, $prompt, $reply, $propose, $config) {
        if ($item) checkedItem($book, $item);
        $id = $data['thread_id'];
        // If two tabs sent concurrently, only one reply can extend this version.
        discussionThread($book, $writer, $item, $id, $data['version']);
        $pdo->prepare('INSERT INTO writing_turns
            (thread_id, prompt, reply, model, revision, passage, passage_start, status) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$id, $prompt, $reply, $config['model'], $input['row']['revision'] ?? null,
                $input['passage'], $input['start'], $propose ? 'pending' : 'chat']);
        $turn = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE writing_threads SET version = version + 1 WHERE id = ?')->execute([$id]);
        return ['id' => $id, 'turn_id' => $turn];
    });
}
