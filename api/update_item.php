<?php
require_once __DIR__ . '/../includes/writing_api.php';
[$bookId, $itemId, $data] = writingRequest(true);
$fields = array_intersect_key($data, array_flip(['title', 'label', 'status', 'metadata']));
writingResult(updateBookItem($itemId, $bookId, $fields));
