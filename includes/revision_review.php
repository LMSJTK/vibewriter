<?php
// The caller resolves the thread against the authenticated writer and section.
function pendingSuggestion(int $thread, int $turn): array {
    $stmt = getDBConnection()->prepare("SELECT id, thread_id, revision, prompt, reply, passage, passage_start
        FROM writing_turns WHERE id = ? AND thread_id = ? AND status = 'pending'");
    $stmt->execute([$turn, $thread]);
    $row = $stmt->fetch();
    if (!$row) throw new DomainException('This suggestion is no longer available.', 409);
    return $row;
}

function passageAlternatives(array $turn): array {
    $stmt = getDBConnection()->prepare("SELECT id, prompt FROM writing_turns
        WHERE thread_id = ? AND revision = ? AND passage_start = ? AND BINARY passage = BINARY ?
        AND status = 'pending' ORDER BY id");
    $stmt->execute([$turn['thread_id'], $turn['revision'], $turn['passage_start'], $turn['passage']]);
    return $stmt->fetchAll();
}

/** Split only where the two versions have matching boundaries. Keep every
 * separator exactly, including blank lines. A changed paragraph structure
 * makes the whole passage one choice. A changed sentence structure keeps
 * that paragraph together. Never guess which of two sentences was removed. */
function alignedPassage(string $original, string $suggestion, bool $paragraphs = true): array {
    $whole = [[$original, $suggestion]];
    if ($original === $suggestion) return $whole;
    $pattern = $paragraphs ? '/(\n+)/u' : '/((?:(?<=[.!?…])|(?<=[.!?…]["”’»]))\h+)/u';
    $a = preg_split($pattern, $original, -1, PREG_SPLIT_DELIM_CAPTURE);
    $b = preg_split($pattern, $suggestion, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$a || !$b || count($a) !== count($b)) return $whole;
    foreach ($a as $i => $text) {
        if ($i % 2 && $text !== $b[$i]) return $whole;
        if (!($i % 2) && (trim($text) === '' || trim($b[$i]) === '')) return $whole;
    }
    $pairs = [];
    foreach ($a as $i => $text) {
        if ($paragraphs && !($i % 2)) {
            foreach (alignedPassage($text, $b[$i], false) as $pair) $pairs[] = $pair;
        } else {
            $pairs[] = [$text, $b[$i]];
        }
    }
    return $pairs;
}

function revisionParts(array $turn): array {
    $parts = [];
    $number = 0;
    foreach (alignedPassage($turn['passage'], $turn['reply']) as [$original, $suggestion]) {
        $index = $original === $suggestion ? null : $number++;
        // Keep approval work bounded on unusually long or fragmented prose.
        if ($number > 24) {
            return [['index' => 0, 'original' => $turn['passage'], 'suggestion' => $turn['reply']]];
        }
        $parts[] = ['index' => $index, 'original' => $original, 'suggestion' => $suggestion];
    }
    return $parts;
}

function reviewSuggestion(int $book, int $item, int $thread, int $turnId): array {
    $turn = pendingSuggestion($thread, $turnId);
    $scene = checkedItem($book, $item);
    $stale = $scene['revision'] !== $turn['revision'];
    $before = $after = '';
    if (!$stale) {
        $text = passageDocument((string)$scene['content'])[3];
        $start = $turn['passage_start'];
        $end = $start + mb_strlen($turn['passage'], 'UTF-8');
        $before = ($start > 240 ? '…' : '') . mb_substr($text, max(0, $start - 240), min(240, $start), 'UTF-8');
        $after = mb_substr($text, $end, 240, 'UTF-8') . (mb_strlen($text, 'UTF-8') > $end + 240 ? '…' : '');
    }
    return [
        'turn' => $turn, 'alternatives' => passageAlternatives($turn), 'parts' => revisionParts($turn),
        'stale' => $stale, 'before' => $before, 'after' => $after,
    ];
}

function applyRevisionParts(string $html, array $turn, $choices): array {
    $parts = revisionParts($turn);
    $available = array_column($parts, 'index');
    if (!is_array($choices) || !array_is_list($choices) || !$choices || count($choices) > 24) {
        throw new DomainException('Choose at least one change to approve.');
    }
    $chosen = [];
    foreach ($choices as $id) {
        if (!is_int($id) || !in_array($id, $available, true) || isset($chosen[$id])) {
            throw new DomainException('Review the available changes again.');
        }
        $chosen[$id] = true;
    }
    $offset = $turn['passage_start'];
    $approved = '';
    $edits = [];
    foreach ($parts as $part) {
        $change = $part['index'] !== null && isset($chosen[$part['index']]);
        $approved .= $change ? $part['suggestion'] : $part['original'];
        if ($change) $edits[] = [$offset, $part['original'], $part['suggestion']];
        $offset += mb_strlen($part['original'], 'UTF-8');
    }
    // Work from right to left so even a longer replacement cannot shift
    // any earlier position. Keep the markup of every unselected sentence.
    replacePassage($html, $turn['passage_start'], $turn['passage']);
    foreach (array_reverse($edits) as [$start, $old, $new]) {
        $html = replacePassage($html, $start, $old, $new);
    }
    return [$html, $approved];
}
