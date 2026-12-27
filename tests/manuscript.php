<?php
// Run on a disposable MySQL / MariaDB database after database/upgrade.php.
if (PHP_SAPI !== 'cli' || !preg_match('/_test$/', (string)getenv('VIBEWRITER_DB_NAME'))) {
    exit("Use a disposable VIBEWRITER_DB_NAME ending in _test.\n");
}
require_once __DIR__ . '/../includes/book_backup.php';
require_once __DIR__ . '/../includes/characters.php';

function check($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
    echo "OK $label\n";
}
$pdo = getDBConnection();
$tag = 'writer' . bin2hex(random_bytes(5));
$pdo->prepare("INSERT INTO users (username,email,password_hash) VALUES (?,?,'test')")
    ->execute([$tag, $tag . '@example.invalid']);
$user = $pdo->lastInsertId();

try {
    $book = createBook($user, 'Test Book')['book_id'];
    $other = createBook($user, 'Other Book')['book_id'];
    $folder = getBookItems($book)[0]['id'];
    $chapter = createBookItem($book, $folder, 'chapter', 'Part one')['item_id'];
    $a = createBookItem($book, $chapter, 'scene', 'Opening')['item_id'];
    $b = createBookItem($book, $chapter, 'scene', 'Ending', '', 'Last line')['item_id'];
    $note = createBookItem($book, $folder, 'note', 'Excluded', '', 'Private research')['item_id'];
    check(!createBookItem($other, $a, 'scene', 'Foreign parent')['success'], 'reject a parent from a different book');
    check(manuscriptWordCount('<p>Café</p><p>O’Neil &amp; 渡船</p>') === 3, 'Unicode word and paragraph boundaries');
    $first = ['content' => '<p>One <b>two</b></p><p>Three &amp; four</p>', 'synopsis' => 'First idea'];
    check(updateBookItem($a, $book, $first, 0)['revision'] === 1, 'save rich text and synopsis');
    check(updateBookItem($a, $book, $first, 0)['revision'] === 1, 'retry after a lost acknowledgement');
    check(updateBookItem($a, $book, ['content' => 'Stale'], 0)['status'] === 409, 'reject stale edits');
    check(updateBookItem($a, $book, ['metadata' => ['POV' => 'June']])['success'] &&
        getItemMetadata($a)['pov'] === 'June', 'metadata-only edit');
    check(!updateBookItem($a, $other, ['metadata' => ['pov' => 'Other']])['success'], 'reject wrong-book edit');
    $snapshot = createSnapshot($book, $a, 1, 'First')['snapshot_id'];
    check(!restoreSnapshot($book, $b, 0, $snapshot)['success'], 'snapshots scoped to a section');
    check(!restoreSnapshot($other, $a, 1, $snapshot)['success'], 'snapshots scoped to a book');
    $second = ['content' => 'Revised', 'synopsis' => 'Second idea'];
    check(updateBookItem($a, $book, $second, 1)['success'], 'save second draft');
    check(count(versionHistory($book, $a)) === 2, 'automatic pre-edit backup');
    check(!restoreSnapshot($book, $a, 1, $snapshot)['success'], 'stale restore rejected');
    check(restoreSnapshot($book, $a, 2, $snapshot)['success'], 'restore snapshot');
    $now = getBookItem($a, $book);
    check($now['content'] === $first['content'] && $now['synopsis'] === 'First idea', 'restore exact markup and synopsis');
    $undo = versionHistory($book, $a)[0]['id'];
    check(versionHistory($book, $a, $undo)[0]['content'] === 'Revised', 'restoration makes an undo copy');
    $pdo->prepare('INSERT INTO snapshots (item_id, content) VALUES (?, ?)')->execute([$a, 'Legacy']);
    $legacy = $pdo->lastInsertId();
    check(restoreSnapshot($book, $a, 3, $legacy)['success'] && getBookItem($a, $book)['synopsis'] === 'First idea',
        'old snapshots keep the current synopsis');
    restoreSnapshot($book, $a, 4, $snapshot);
    check(getBookStats($book)['word_count'] === 6, 'note excluded from word count');
    check(saveOutline($book, '<p>Before</p>', 0)['revision'] === 1, 'save outline');
    $outline = createSnapshot($book, null, 1, 'Plan')['snapshot_id'];
    saveOutline($book, 'After', 1);
    check(!saveOutline($book, 'Stale', 1)['success'], 'outline conflict');
    check(restoreSnapshot($book, null, 2, $outline)['success'] && readOutline($book)['content'] === '<p>Before</p>', 'outline restore');
    $info = getBook($book, $user);
    reorderBookItems($book, $chapter, [$b, $a]);
    $text = exportManuscript($info, false);
    check(str_contains($text, "One two\nThree & four") && !str_contains($text, 'Private') &&
        strpos($text, 'Ending') < strpos($text, 'Opening'), 'plain export in binder order');
    check(str_contains(exportManuscript($info, true), '### Opening'), 'Markdown export');
    deleteBookItem($b, $book);
    deleteBookItem($chapter, $book);
    check(!getBookItem($a, $book) && getBookStats($book)['word_count'] === 0 &&
        !str_contains(exportManuscript($info, false), 'Opening'), 'nested trash excluded from views, counts and export');
    check(!updateBookItem($a, $book, ['content' => 'Late'], 5)['success'], 'trashed scenes reject late writes');
    check(restoreFromTrash($book, $chapter)['success'] && getBookItem($a, $book) && !getBookItem($b, $book),
        'recover subtree without independently deleted child');
    check(versionHistory($book, $a, $snapshot)[0]['content'] === $first['content'], 'snapshots survive trash');
    check(createCharacter($book, ['name' => 'Jules', 'speech_patterns' => 'Spare'])['success'] &&
        count(getCharacters($book)) === 1, 'character schema and gallery query');
    $backup = json_decode(json_encode(bookBackup($book, $user), JSON_THROW_ON_ERROR), true);
    $copy = restoreBookBackup($backup, $user);
    $copyInfo = getBook($copy, $user);
    check($copy != $book && exportManuscript($copyInfo, false) === exportManuscript($info, false), 'restore new book and preserve order');
    $copyA = array_values(array_filter(getBookItems($copy), fn($i) => $i['title'] === 'Opening'))[0]['id'];
    check(count(versionHistory($copy, $copyA)) === count(versionHistory($book, $a)) &&
        getItemMetadata($copyA)['pov'] === 'June' && readOutline($copy)['content'] === '<p>Before</p>' &&
        getCharacters($copy)[0]['speech_patterns'] === 'Spare', 'restore versions, metadata, outline and story records');
    $copyB = listTrash($copy)[0]['id'];
    check(restoreFromTrash($copy, $copyB)['success'] && !getBookItem($b, $book), 'backup trash independent from original');
    $backup['book_items'][0]['parent_id'] = $backup['book_items'][0]['id'];
    try {
        restoreBookBackup($backup, $user);
        throw new RuntimeException('Cycle accepted');
    } catch (DomainException $e) {
        check(count(getUserBooks($user)) === 3, 'malformed backup rolls back');
    }
} finally {
    $pdo->prepare('DELETE FROM users WHERE id = ? AND username = ?')->execute([$user, $tag]);
}
