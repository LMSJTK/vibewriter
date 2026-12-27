<?php
require_once __DIR__ . '/../includes/writing_api.php';
require_once __DIR__ . '/../includes/approve_revision.php';
[$book, $item, $data] = writingRequest(true);
writingResult(approveRevision($book, getCurrentUserId(), $item, $data));
