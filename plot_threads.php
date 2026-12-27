<?php
require_once 'config/config.php';
require_once 'includes/auth.php';
require_once 'includes/books.php';
require_once 'includes/plot_threads.php';
require_once 'includes/tts_client.php';

requireLogin();

$bookId = $_GET['id'] ?? null;
if (!$bookId) {
    redirect('dashboard.php');
}

$user = getCurrentUser();
$book = getBook($bookId, $user['id']);

if (!$book) {
    redirect('dashboard.php');
}

$plotThreads = getPlotThreads($bookId);
$aiVoiceConfig = getAIChatVoiceConfig();

// Organize threads by status
$openThreads = array_filter($plotThreads, fn($t) => $t['status'] === 'open');
$resolvedThreads = array_filter($plotThreads, fn($t) => $t['status'] === 'resolved');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="<?php echo h(generateCSRFToken()); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plot Threads - <?php echo h($book['title']); ?> - VibeWriter</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/plot_threads.css">
    <link rel="stylesheet" href="assets/css/recovery.css">
    <link rel="stylesheet" href="assets/css/discussions.css">
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar">
        <div class="navbar-left">
            <a href="book.php?id=<?php echo $bookId; ?>" class="back-link">← Back to Book</a>
            <div class="book-title">
                <h1><?php echo h($book['title']); ?> - Plot Threads</h1>
            </div>
        </div>
        <div class="navbar-right">
            <button id="openDiscussion" class="btn btn-sm" aria-expanded="false" aria-controls="aiChatSidebar" onclick="toggleAIChat()">💬 AI Assistant</button>
            <button class="btn btn-sm btn-primary" onclick="showNewThreadModal()">+ New Plot Thread</button>
        </div>
    </nav>

    <div class="plot-threads-container">
        <?php if (empty($plotThreads)): ?>
            <div class="empty-state">
                <div class="empty-icon">🧵</div>
                <h2>No Plot Threads Yet</h2>
                <p>Explore plot threads in book chat. Add the details you decide to keep here.</p>
                <button class="btn btn-primary btn-lg" onclick="showNewThreadModal()">Create First Plot Thread</button>
            </div>
        <?php else: ?>
            <!-- Kanban Board -->
            <div class="kanban-board">
                <!-- Open Threads Column -->
                <div class="kanban-column">
                    <div class="kanban-header">
                        <h3>🔓 Open Threads</h3>
                        <span class="thread-count"><?php echo count($openThreads); ?></span>
                    </div>
                    <div class="kanban-cards">
                        <?php if (empty($openThreads)): ?>
                            <div class="empty-column">
                                <p>No open threads</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($openThreads as $thread): ?>
                                <div class="thread-card" data-thread-id="<?php echo $thread['id']; ?>" style="border-left: 4px solid <?php echo h($thread['color'] ?: '#3b82f6'); ?>">
                                    <div class="thread-header">
                                        <h4><?php echo h($thread['title']); ?></h4>
                                        <span class="thread-type type-<?php echo h($thread['thread_type']); ?>">
                                            <?php
                                            $types = [
                                                'main' => '⭐ Main',
                                                'subplot' => '🔀 Subplot',
                                                'character_arc' => '👤 Character Arc'
                                            ];
                                            echo $types[$thread['thread_type']] ?? ucfirst($thread['thread_type']);
                                            ?>
                                        </span>
                                    </div>
                                    <?php if ($thread['description']): ?>
                                        <p class="thread-description"><?php echo h(substr($thread['description'], 0, 150)) . (strlen($thread['description']) > 150 ? '...' : ''); ?></p>
                                    <?php endif; ?>
                                    <div class="thread-actions">
                                        <button class="btn btn-sm" onclick="viewThread(<?php echo $thread['id']; ?>)">View Details</button>
                                        <button class="btn btn-sm btn-success" onclick="markThreadResolved(<?php echo $thread['id']; ?>)">✓ Resolve</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Resolved Threads Column -->
                <div class="kanban-column">
                    <div class="kanban-header">
                        <h3>✅ Resolved Threads</h3>
                        <span class="thread-count"><?php echo count($resolvedThreads); ?></span>
                    </div>
                    <div class="kanban-cards">
                        <?php if (empty($resolvedThreads)): ?>
                            <div class="empty-column">
                                <p>No resolved threads yet</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($resolvedThreads as $thread): ?>
                                <div class="thread-card resolved" data-thread-id="<?php echo $thread['id']; ?>" style="border-left: 4px solid <?php echo h($thread['color'] ?: '#10b981'); ?>">
                                    <div class="thread-header">
                                        <h4><?php echo h($thread['title']); ?></h4>
                                        <span class="thread-type type-<?php echo h($thread['thread_type']); ?>">
                                            <?php
                                            $types = [
                                                'main' => '⭐ Main',
                                                'subplot' => '🔀 Subplot',
                                                'character_arc' => '👤 Character Arc'
                                            ];
                                            echo $types[$thread['thread_type']] ?? ucfirst($thread['thread_type']);
                                            ?>
                                        </span>
                                    </div>
                                    <?php if ($thread['description']): ?>
                                        <p class="thread-description"><?php echo h(substr($thread['description'], 0, 150)) . (strlen($thread['description']) > 150 ? '...' : ''); ?></p>
                                    <?php endif; ?>
                                    <div class="thread-actions">
                                        <button class="btn btn-sm" onclick="viewThread(<?php echo $thread['id']; ?>)">View Details</button>
                                        <button class="btn btn-sm" onclick="markThreadOpen(<?php echo $thread['id']; ?>)">↶ Reopen</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php $currentItem = null; require __DIR__ . '/includes/discussion_panel.php'; ?>

    <!-- New Plot Thread Modal -->
    <div id="newThreadModal" class="modal">
        <div class="modal-content modal-wide">
            <div class="modal-header">
                <h3>Create New Plot Thread</h3>
                <button class="modal-close" onclick="closeNewThreadModal()">&times;</button>
            </div>
            <form id="newThreadForm" onsubmit="createThread(event)">
                <div class="form-row">
                    <div class="form-group">
                        <label for="threadTitle">Title *</label>
                        <input type="text" id="threadTitle" required>
                    </div>
                    <div class="form-group">
                        <label for="threadType">Type *</label>
                        <select id="threadType" required>
                            <option value="main">⭐ Main Plot</option>
                            <option value="subplot" selected>🔀 Subplot</option>
                            <option value="character_arc">👤 Character Arc</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="threadDescription">Description</label>
                    <textarea id="threadDescription" rows="4" placeholder="What is this plot thread about?"></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="threadStatus">Status *</label>
                        <select id="threadStatus" required>
                            <option value="open" selected>🔓 Open</option>
                            <option value="resolved">✅ Resolved</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="threadColor">Color</label>
                        <input type="color" id="threadColor" value="#3b82f6">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeNewThreadModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Plot Thread</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        window.aiVoiceConfig = <?php echo json_encode($aiVoiceConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="assets/js/writing.js"></script>
    <script src="assets/js/book.js"></script>
    <script src="assets/js/discussions.js"></script>
    <script src="assets/js/plot_threads.js"></script>
</body>
</html>
