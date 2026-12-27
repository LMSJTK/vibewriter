<?php
require_once __DIR__ . '/../includes/writing_api.php';
[$bookId, , $data] = writingRequest();
if (!is_string($data['outline'] ?? null) || !is_int($data['revision'] ?? null)) {
    writingError('Outline and revision are required.');
}
writingResult(saveOutline($bookId, $data['outline'], $data['revision']));
