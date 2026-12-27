<?php
if (PHP_SAPI !== 'cli' || !preg_match('/_test$/', (string)getenv('VIBEWRITER_DB_NAME'))) {
    exit("Run with a disposable VIBEWRITER_DB_NAME ending in _test.\n");
}
require_once __DIR__ . '/../includes/approve_revision.php';

function verifyDiscussion($condition, string $label) {
    if (!$condition) throw new RuntimeException($label);
    echo "OK $label\n";
}
function refused(callable $operation, int $code, string $label) {
    try {
        $result = $operation();
        verifyDiscussion(($result['status'] ?? 0) === $code && !$result['success'], $label);
    } catch (DomainException $e) {
        verifyDiscussion($e->getCode() === $code, $label);
    }
}
function sampleReply(string $text): array {
    return ['status' => 'completed', 'output' => [
        ['type' => 'reasoning'],
        ['type' => 'message', 'role' => 'assistant', 'phase' => 'commentary',
            'content' => [['type' => 'output_text', 'text' => 'Working']]],
        ['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]],
    ]];
}
$payload = discussionPayload(['model' => 'test', 'provider' => 'OpenAI'], [], false);
verifyDiscussion($payload['store'] === false && !isset($payload['tools']) && isset($payload['input']), 'stateless tool-free Responses request');
verifyDiscussion(discussionReply(sampleReply("Reply"), 'OpenAI') === 'Reply', 'parse only final output text');
refused(fn() => discussionReply(['status' => 'incomplete'] + sampleReply('Cut off'), 'OpenAI'), 502, 'ignore incomplete reply');
refused(fn() => discussionReply(['status' => 'completed', 'output' => [['type' => 'function_call']]], 'OpenAI'), 502, 'no tool execution');
refused(fn() => discussionReply(['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant',
    'content' => [['type' => 'refusal']]]]], 'OpenAI'), 422, 'refusal cannot become a suggestion');
verifyDiscussion(discussionExcerpt('A界Z', 2) === "A\n[Excerpt ends here]", 'UTF-8 context limits');
$history = array_fill(0, 21, ['prompt' => 'Try', 'reply' => 'Yes', 'passage' => null, 'status' => 'chat']);
verifyDiscussion(count(discussionHistory($history)) === 32, 'recent history limited to 16 complete exchanges');
$text = '<p><em>Before</em> the tide.</p><p><br></p><p>The <strong>ship sailed.</strong></p>';
$patched = replacePassage($text, 7, "the tide.\n\nThe ship", "the rain.\nA boat");
verifyDiscussion($patched === '<p><em>Before</em> the rain.</p><p>A boat<strong> sailed.</strong></p>', 'multi-paragraph range preserves surrounding emphasis');

$pdo = getDBConnection();
$tag = 'chat' . bin2hex(random_bytes(5));
$pdo->prepare("INSERT INTO users (username,email,password_hash) VALUES (?,?,'test')")->execute([$tag,$tag.'@example.invalid']);
$writer = (int)$pdo->lastInsertId();
try {
    $book = createBook($writer, 'The crossing')['book_id'];
    $other = createBook($writer, 'A different story')['book_id'];
    $html = '<p><strong>🌊 Café</strong> &amp; fog. Go. Go. <i>Now!</i></p>';
    $item = createBookItem($book, null, 'scene', 'Fog', 'Synopsis', $html)['item_id'];
    $next = createBookItem($book, null, 'scene', 'Tomorrow', '', 'Another secret')['item_id'];
    $pdo->prepare("INSERT INTO ai_conversations (user_id, book_id, message, response) VALUES (?, ?, 'Legacy', 'Archive secret')")
        ->execute([$writer, $book]);
    $input = ['action' => 'create', 'title' => 'First choice', 'notes' => 'Close third person'];
    $thread = discussionChange($book, $writer, $item, $input)['id'];
    $before = checkedItem($book, $item);
    $data = ['thread_id' => $thread, 'version' => 0, 'revision' => 0, 'message' => 'Give me two options.'];
    $intercept = function ($config, $payload) use (&$captured) {
        $captured = $payload['input'] ?? $payload['messages'];
        return 'Try a lantern or a bell.';
    };
    verifyDiscussion(sendDiscussion($book, $writer, $item, $data, $intercept)['success'], 'first turn');
    verifyDiscussion(str_contains($captured[0]['content'], 'Synopsis') && str_contains($captured[0]['content'], 'Close third person')
        && str_contains($captured[0]['content'], '🌊 Café & fog') && !str_contains($captured[0]['content'], 'secret'), 'only current scene and curated notes');
    $open = discussionState($book, $writer, $item, null);
    verifyDiscussion($open['archive'] && $open['thread']['id'] === $thread && count($open['turns']) === 1 && !isset($open['key']), 'reopen recent discussion with archive separate');
    refused(fn() => discussionThread($book, $writer + 1, $item, $thread), 404, 'different writer');
    refused(fn() => discussionThread($book, $writer, $next, $thread), 404, 'different scene');
    refused(fn() => discussionThread($other, $writer, $item, $thread), 404, 'different book');
    refused(fn() => sendDiscussion($book, $writer, $item, $data, $intercept), 409, 'stale thread');
    $data['version']++;
    $data['message'] = 'Use the second. Apply it now.';
    $chat = sendDiscussion($book, $writer, $item, $data, $intercept);
    verifyDiscussion($captured[0]['role'] === 'user' && $captured[1]['role'] === 'assistant'
        && $captured[1]['content'] === 'Try a lantern or a bell.' && str_contains($captured[2]['content'], 'Use the second.'), 'follow-up includes previous user and assistant turns');
    $data['version']++;
    $apply = ['turn_id' => $chat['turn_id'], 'approve' => true, 'parts' => [0]];
    refused(fn() => approveRevision($book, $writer, $item, $apply + $data), 409, 'normal chat never applicable');
    $data += ['mode' => 'propose', 'passage' => 'Go.', 'passage_start' => mb_strlen('🌊 Café & fog. Go. ', 'UTF-8')];
    refused(fn() => sendDiscussion($book, $writer, $item, ['passage_start'=>0] + $data, $intercept), 409, 'wrong passage');
    $proposal = sendDiscussion($book, $writer, $item, $data, $intercept);
    $data['version']++;
    $apply['turn_id'] = $proposal['turn_id'];
    verifyDiscussion($before === checkedItem($book, $item) && !versionHistory($book, $item), 'brainstorm and propose without manuscript writes');
    $alternative = sendDiscussion($book, $writer, $item, $data, fn() => 'A different alternative.');
    $data['version']++;
    $refine = ['refine_id' => $proposal['turn_id']] + $data;
    $context = discussionInput($book, $writer, $item, $refine)['context'];
    verifyDiscussion(str_ends_with($context, 'Try a lantern or a bell.') && !str_contains($context, 'A different alternative.'),
        'another pass targets the chosen suggestion even when it is not the latest');
    verifyDiscussion(discussionChange($book, $writer, $item, ['action'=>'dismiss'] + $apply + $data)['success'], 'dismiss proposal');
    $data['version']++;
    refused(fn() => discussionInput($book, $writer, $item, ['version'=>$data['version']] + $refine), 409, 'dismissed alternative cannot be refined');
    refused(fn() => approveRevision($book, $writer, $item, $apply + $data), 409, 'dismissed suggestion blocked');
    $proposal = sendDiscussion($book, $writer, $item, $data, fn() => 'Listen <bell> & wait.');
    $data['version']++;
    $apply['turn_id'] = $proposal['turn_id'];
    refused(fn() => approveRevision($book, $writer, $item, ['approve'=>false] + $apply + $data), 400, 'explicit approval required');
    refused(fn() => approveRevision($book, $writer, $next, $apply + $data), 404, 'approval scope');
    $result = approveRevision($book, $writer, $item, ['reply' => 'Override', 'content'=>'Override'] + $apply + $data);
    $now = checkedItem($book, $item);
    verifyDiscussion($result['success'] && $now['content'] === '<p><strong>🌊 Café</strong> &amp; fog. Go. Listen &lt;bell&gt; &amp; wait. <i>Now!</i></p>'
        && $now['synopsis'] === 'Synopsis', 'only the chosen occurrence changes using escaped stored text');
    verifyDiscussion(versionHistory($book, $item, $result['snapshot_id'])[0]['content'] === $html, 'exact pre-approval snapshot');
    $data['version']++;
    refused(fn() => approveRevision($book, $writer, $item, $apply + $data), 409, 'cannot double apply');
    restoreSnapshot($book, $item, 1, $result['snapshot_id']);
    $data['revision'] = 2;
    $proposal = sendDiscussion($book, $writer, $item, $data, $intercept);
    $data['version']++;
    $apply['turn_id'] = $proposal['turn_id'];
    updateBookItem($item, $book, ['content' => 'Later draft'], 2);
    refused(fn() => approveRevision($book, $writer, $item, ['revision' => 3] + $apply + $data), 409, 'current tab revision cannot override stale proposal');
    verifyDiscussion(checkedItem($book, $item)['content'] === 'Later draft', 'newer draft survives');
    deleteBookItem($item, $book);
    verifyDiscussion(!discussionThreads($book, $writer), 'trashed scenes leave the discussion list');
    restoreFromTrash($book, $item);
    verifyDiscussion(count(discussionState($book, $writer, $item, $thread)['turns']) === 6, 'restored scene keeps conversations');
    $general = discussionChange($book, $writer, null, ['title'=>'Book plan'] + $input)['id'];
    $generalData = ['version'=>0, 'thread_id'=>$general, 'message'=>'Plan a setting.'];
    sendDiscussion($book, $writer, null, $generalData, $intercept);
    verifyDiscussion(count($captured) === 1 && !str_contains($captured[0]['content'], 'Later draft') &&
        discussionState($book, $writer, null, null)['thread']['id'] === $general, 'book discussion stays distinct from the scene');
    $generalData['version']++;
    $failure = function () { throw new DomainException('No connection', 502); };
    refused(fn() => sendDiscussion($book, $writer, null, $generalData, $failure), 502, 'provider failure');
    verifyDiscussion(count(discussionTurns($general)['turns']) === 1 &&
        discussionThread($book, $writer, null, $general)['version'] === 1, 'no phantom exchange on provider failure');
    $delayed = function () use ($book, $writer, $generalData, $intercept) {
        sendDiscussion($book, $writer, null, $generalData, $intercept);
        return 'Late result';
    };
    refused(fn() => sendDiscussion($book, $writer, null, $generalData, $delayed), 409, 'late reply after another tab sent a message');
    verifyDiscussion(count(discussionTurns($general)['turns']) === 2, 'each committed question has one reply');

    // The trial scene has fixed bookends. Keep the italic first sentence
    // inside the selection and accept only the two changes after it.
    $before = 'I counted the till. ';
    $original = 'It was folded. I flattened it. The ink was wet.';
    $after = ' Outside, the last ferry was pulling away.';
    $markup = '<p>' . $before . '<em>It was folded.</em> I flattened it. The ink was wet.' . $after . '</p>';
    $trial = createBookItem($book, null, 'scene', 'Ferry ticket', '', $markup)['item_id'];
    $trialThread = discussionChange($book, $writer, $trial, $input)['id'];
    $request = ['mode'=>'propose', 'message'=>'Hint at the origin.', 'thread_id'=>$trialThread, 'version'=>0,
        'revision'=>0, 'passage'=>$original, 'passage_start'=>strlen($before)];
    $one = sendDiscussion($book, $writer, $trial, $request, fn() => 'It had a crease. I smoothed the fold. Blue stained my thumb.');
    $request['version']++;
    $two = sendDiscussion($book, $writer, $trial, $request, fn() => 'My hands shook. I read the date. It ran.');
    $request['version']++;
    $review = reviewSuggestion($book, $trial, $trialThread, $one['turn_id']);
    verifyDiscussion(count($review['alternatives']) === 2 && $review['before'] === $before && $review['after'] === $after,
        'compare only alternatives for the selected passage with original bookends');
    verifyDiscussion(array_column($review['parts'], 'index') === [0,null,1,null,2], 'sentence choices keep exact separators');
    $decision = ['approve'=>true, 'turn_id'=>$one['turn_id']] + $request;
    foreach ([[], [1,1], ['2'], [3], [-1]] as $invalid) {
        refused(fn() => approveRevision($book, $writer, $trial, ['parts'=>$invalid] + $decision), 400, 'reject invalid change selection ' . json_encode($invalid));
    }
    verifyDiscussion(!versionHistory($book, $trial) && checkedItem($book, $trial)['content'] === $markup,
        'invalid approval leaves no snapshot or edit');
    $ok = approveRevision($book, $writer, $trial, ['parts'=>[1,2]] + $decision);
    $applied = 'It was folded. I smoothed the fold. Blue stained my thumb.';
    verifyDiscussion($ok['success'] && checkedItem($book, $trial)['content'] ===
        '<p>' . $before . '<em>It was folded.</em> I smoothed the fold. Blue stained my thumb.' . $after . '</p>',
        'multiple changes in one approval retain unchosen words and emphasis');
    $saved = discussionTurns($trialThread)['turns'];
    verifyDiscussion($saved[0]['applied_text'] === $applied && str_contains(discussionHistory($saved)[1]['content'], $applied),
        'the model sees the actual accepted wording');
    verifyDiscussion(reviewSuggestion($book, $trial, $trialThread, $two['turn_id'])['stale'], 'sibling suggestion is stale after approval');
    verifyDiscussion(count(versionHistory($book, $trial)) === 1 &&
        restoreSnapshot($book, $trial, 1, $ok['snapshot_id'])['success'] && checkedItem($book, $trial)['content'] === $markup,
        'one restore undoes all chosen changes');
    $request['version']++;
    $request['revision'] = 2;
    $three = sendDiscussion($book, $writer, $trial, $request, fn() => 'A single changed sentence.');
    $request['version']++;
    sendDiscussion($book, $writer, $trial, $request, fn() => 'A different length.');
    $request['version']++;
    $different = ['passage'=>'I counted', 'passage_start'=>0] + $request;
    sendDiscussion($book, $writer, $trial, $different, fn() => 'I checked');
    $request['version']++;
    $merged = reviewSuggestion($book, $trial, $trialThread, $three['turn_id']);
    verifyDiscussion(count($merged['parts']) === 1 && count($merged['alternatives']) === 2, 'group merged sentences and separate other passages');
    $result = discussionChange($book, $writer, $trial, ['action'=>'dismiss_all','turn_id'=>$three['turn_id']] + $request);
    verifyDiscussion($result['success'] && array_column(discussionTurns($trialThread)['turns'], 'status') ===
        ['applied','pending','dismissed','dismissed','pending'] && checkedItem($book, $trial)['content'] === $markup,
        'dismiss alternatives only for the same passage and revision');
    $multi = ['passage'=>"The room was dark.\n\nShe paused.\nHe watched.",'reply'=>"Moonlight.\n\nShe paused.\nHe left.",
        'passage_start'=>0];
    [$kept] = applyRevisionParts('<p>The room was dark.</p><p><br></p><p>She paused.</p><p>He watched.</p>', $multi, [1]);
    verifyDiscussion($kept === '<p>The room was dark.</p><p><br></p><p>She paused.</p><p>He left.</p>', 'select a single paragraph and preserve blank lines');
} finally {
    $pdo->prepare('DELETE FROM users WHERE id = ? AND username = ?')->execute([$writer, $tag]);
}
