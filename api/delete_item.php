<?php
require_once __DIR__ . '/../includes/writing_api.php';
[$bookId, $itemId] = writingRequest(true);
writingResult(deleteBookItem($itemId, $bookId));
