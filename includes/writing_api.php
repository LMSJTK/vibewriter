<?php
require_once __DIR__ . '/books.php';
require_once __DIR__ . '/book_items.php';

function writingError(string $message, int $status = 400): void {
    jsonResponse(['success' => false, 'message' => $message], $status);
}

function writingRequest(bool $needsItem = false): array {
    header('Cache-Control: no-store');
    if (!isLoggedIn()) {
        writingError('Please sign in again.', 401);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        writingError('POST required.', 405);
    }
    if (!verifyCSRFToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        writingError('Your session changed. Keep a copy of your edits and reload.', 403);
    }
    $data = json_decode(file_get_contents('php://input'), true);
    $bookId = filter_var($data['book_id'] ?? null, FILTER_VALIDATE_INT);
    $itemId = filter_var($data['item_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$bookId || !getBook($bookId, getCurrentUserId())) {
        writingError('Book not found.', 404);
    }
    if (($needsItem || isset($data['item_id'])) && (!$itemId || !getBookItem($itemId, $bookId))) {
        writingError('Section not found or in Trash.', 404);
    }
    return [$bookId, $itemId ?: null, $data];
}

function writingResult(array $result): void {
    jsonResponse($result, $result['success'] ? 200 : ($result['status'] ?? 400));
}
