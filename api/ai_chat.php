<?php
require_once __DIR__ . '/../includes/writing_api.php';
require_once __DIR__ . '/../includes/discussions.php';

[$book, $item, $data] = writingRequest();
$writer = getCurrentUserId();
session_write_close(); // Do not block autosave while waiting for OpenAI.
ini_set('display_errors', '0');
try {
    $action = $data['action'] ?? '';
    $id = $data['thread_id'] ?? null;
    if ($id !== null && (!is_int($id) || $id < 1)) writingError('Check the discussion ID.');
    if ($action === 'open') {
        jsonResponse(['success' => true] + discussionState($book, $writer, $item, $id));
    }
    if ($action !== 'create' && !($action === 'context' && !$id) && (!$id || !is_int($data['version'] ?? null))) {
        writingError('Open or refresh the discussion first.');
    }
    if ($action === 'earlier') {
        discussionThread($book, $writer, $item, $id, $data['version']);
        if (!is_int($data['before'] ?? null)) writingError('Choose a starting message.');
        jsonResponse(['success' => true] + discussionTurns($id, $data['before']));
    }
    if ($action === 'context') {
        $input = discussionInput($book, $writer, $item, $data);
        jsonResponse(['success' => true, 'context' => $input['context'], 'history' => $input['history']]);
    }
    if (in_array($action, ['review','dismiss','dismiss_all'], true) && !is_int($data['turn_id'] ?? null)) {
        writingError('Choose a suggestion.');
    }
    if ($action === 'review') {
        if (!$item) writingError('Choose a scene or chapter.');
        discussionThread($book, $writer, $item, $id, $data['version']);
        jsonResponse(['success' => true] + reviewSuggestion($book, $item, $id, $data['turn_id']));
    }
    if ($action === 'send' && !in_array($data['mode'] ?? '', ['chat', 'propose'], true)) writingError('Choose a writing mode.');
    if (!in_array($action, ['create','edit','dismiss','dismiss_all','send'], true)) writingError('Unknown discussion action.');
    $result = $action === 'send' ? sendDiscussion($book, $writer, $item, $data) : discussionChange($book, $writer, $item, $data);
    if (!$result['success']) writingResult($result);
    jsonResponse($result + discussionState($book, $writer, $item, $result['id']));
} catch (DomainException $error) {
    writingError($error->getMessage(), $error->getCode() ?: 400);
} catch (Throwable $error) {
    writingError('Could not load the discussion. Check the database upgrade and refresh the discussion.', 500);
}
