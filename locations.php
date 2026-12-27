<?php
require_once 'config/config.php';
require_once 'includes/auth.php';
require_once 'includes/books.php';
require_once 'includes/locations.php';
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

$locations = getLocations($bookId);
$aiVoiceConfig = getAIChatVoiceConfig();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="<?php echo h(generateCSRFToken()); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Locations - <?php echo h($book['title']); ?> - VibeWriter</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/locations.css">
    <link rel="stylesheet" href="assets/css/recovery.css">
    <link rel="stylesheet" href="assets/css/discussions.css">
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar">
        <div class="navbar-left">
            <a href="book.php?id=<?php echo $bookId; ?>" class="back-link">← Back to Book</a>
            <div class="book-title">
                <h1><?php echo h($book['title']); ?> - Locations</h1>
            </div>
        </div>
        <div class="navbar-right">
            <button id="openDiscussion" class="btn btn-sm" aria-expanded="false" aria-controls="aiChatSidebar" onclick="toggleAIChat()">💬 AI Assistant</button>
            <button class="btn btn-sm btn-primary" onclick="showNewLocationModal()">+ New Location</button>
        </div>
    </nav>

    <div class="locations-container">
        <?php if (empty($locations)): ?>
            <div class="empty-state">
                <div class="empty-icon">🗺️</div>
                <h2>No Locations Yet</h2>
                <p>Explore settings in book chat. Add the details you decide to keep here.</p>
                <button class="btn btn-primary btn-lg" onclick="showNewLocationModal()">Create First Location</button>
            </div>
        <?php else: ?>
            <div class="locations-grid">
                <?php foreach ($locations as $location): ?>
                    <div class="location-card" data-location-id="<?php echo $location['id']; ?>">
                        <div class="location-image">
                            <?php if ($location['image']): ?>
                                <img src="<?php echo h($location['image']); ?>" alt="<?php echo h($location['name']); ?>">
                            <?php else: ?>
                                <div class="location-placeholder">
                                    <span class="location-icon">📍</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="location-info">
                            <h3><?php echo h($location['name']); ?></h3>

                            <?php if ($location['atmosphere']): ?>
                                <div class="location-atmosphere">
                                    <span class="label">Atmosphere:</span>
                                    <span class="value"><?php echo h(substr($location['atmosphere'], 0, 50)) . (strlen($location['atmosphere']) > 50 ? '...' : ''); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($location['significance']): ?>
                                <div class="location-significance">
                                    <span class="label">Significance:</span>
                                    <span class="value"><?php echo h(substr($location['significance'], 0, 50)) . (strlen($location['significance']) > 50 ? '...' : ''); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($location['description']): ?>
                                <p class="location-snippet"><?php echo h(substr($location['description'], 0, 100)) . (strlen($location['description']) > 100 ? '...' : ''); ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="location-actions">
                            <button class="btn btn-sm" onclick="viewLocation(<?php echo $location['id']; ?>)">View Details</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php $currentItem = null; require __DIR__ . '/includes/discussion_panel.php'; ?>

    <!-- New Location Modal -->
    <div id="newLocationModal" class="modal">
        <div class="modal-content modal-wide">
            <div class="modal-header">
                <h3>Create New Location</h3>
                <button class="modal-close" onclick="closeNewLocationModal()">&times;</button>
            </div>
            <form id="newLocationForm" onsubmit="createLocation(event)">
                <div class="form-group">
                    <label for="locationName">Name *</label>
                    <input type="text" id="locationName" required>
                </div>

                <div class="form-group">
                    <label for="locationDescription">Description</label>
                    <textarea id="locationDescription" rows="4" placeholder="Describe the location's physical appearance, layout, features..."></textarea>
                </div>

                <div class="form-group">
                    <label for="locationAtmosphere">Atmosphere</label>
                    <textarea id="locationAtmosphere" rows="3" placeholder="The mood, feeling, or vibe of this place..."></textarea>
                </div>

                <div class="form-group">
                    <label for="locationSignificance">Significance</label>
                    <textarea id="locationSignificance" rows="3" placeholder="Why is this location important to the story?"></textarea>
                </div>

                <div class="form-group">
                    <label for="locationNotes">Notes</label>
                    <textarea id="locationNotes" rows="3" placeholder="Any other notes about this location..."></textarea>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeNewLocationModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Location</button>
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
    <script src="assets/js/locations.js"></script>
</body>
</html>
