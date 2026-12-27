<?php
$canRevise = in_array($currentItem['item_type'] ?? '', ['chapter','scene'], true);
?>
<aside class="ai-chat-sidebar" id="aiChatSidebar" aria-label="Writing assistant" data-writer="<?php echo (int)$user['id']; ?>"
    data-section="<?php echo (int)($currentItem['id'] ?? 0); ?>">
    <div class="ai-chat-header">
        <div>
            <h3><?php echo h(ucfirst($currentItem['item_type'] ?? 'book')); ?> chat</h3>
            <div class="discussion-section"><?php echo h($currentItem['title'] ?? $book['title']); ?></div>
        </div>
        <button type="button" class="close-btn" aria-label="Close chat" onclick="toggleAIChat()">×</button>
    </div>
    <div class="discussion-bar">
        <div class="discussion-row">
            <select id="discussionSelect" aria-label="Resume a discussion"></select>
            <button type="button" class="btn btn-sm" id="discussionNew">+ New</button>
        </div>
        <div class="discussion-row discussion-links">
            <button id="discussionEdit">Notes &amp; name</button>
            <button id="discussionContext">What’s shared</button>
            <button id="discussionArchive" hidden>Older chats</button>
            <button id="discussionRefresh" title="Refresh discussion" aria-label="Refresh discussion">↻</button>
        </div>
    </div>
    <div id="discussionSetup" hidden></div>
    <div class="ai-chat-messages" id="aiChatMessages" role="log" aria-label="Discussion"></div>

    <div class="ai-chat-input-area">
        <div id="discussionStatus" role="status"></div>
        <?php if ($canRevise): ?>
        <div class="discussion-modes" role="group" aria-label="Message type">
            <button id="discussionTalk" aria-pressed="true">Brainstorm</button>
            <button id="discussionPropose" aria-pressed="false">Suggest a revision</button>
        </div>
        <div id="discussionPassage" hidden>
            <span></span><button aria-label="Clear selected passage">×</button>
        </div>
        <?php endif; ?>
        <div class="ai-chat-input-row">
            <textarea id="aiChatInput" aria-label="Message to the writing assistant" placeholder="Ask about a choice, a line, a motivation…" rows="3"></textarea>
            <button type="button" class="btn btn-primary" id="discussionSend">Send</button>
        </div>
        <div class="ai-chat-tools">
            <button type="button" class="btn btn-sm dictation-btn" data-target="aiChatInput" data-status-target="aiDictationStatus" data-status-idle="Tap the mic to speak">🎙️ Dictate</button>
            <button type="button" class="btn btn-sm ai-voice-toggle" id="aiVoiceToggle" aria-pressed="false" data-tts-mode="<?php echo h($aiVoiceConfig['mode']); ?>">
                <span class="icon" aria-hidden="true">🔈</span>
                <span class="label">Voice replies off</span>
            </button>
            <?php if (in_array($aiVoiceConfig['mode'], ['google', 'elevenlabs'], true) && !empty($aiVoiceConfig['voices'])): ?>
                <label for="aiVoiceSelect" class="sr-only">AI voice</label>
                <select id="aiVoiceSelect" class="ai-voice-select">
                    <?php foreach ($aiVoiceConfig['voices'] as $voiceIndex => $voiceOption): ?>
                        <option value="<?php echo h($voiceOption['id'] ?? $voiceOption['name']); ?>"
                            data-name="<?php echo h($voiceOption['name'] ?? ''); ?>"
                            data-language="<?php echo h($voiceOption['languageCode'] ?? ''); ?>"
                            data-model="<?php echo h($voiceOption['model'] ?? ''); ?>"
                            data-prompt="<?php echo h($voiceOption['prompt'] ?? ''); ?>"
                            data-audio="<?php echo h($voiceOption['audioEncoding'] ?? ''); ?>"
                            data-voice-id="<?php echo h($voiceOption['voiceId'] ?? ''); ?>"
                            data-output-format="<?php echo h($voiceOption['outputFormat'] ?? ''); ?>"
                            <?php echo $voiceIndex === 0 ? 'selected' : ''; ?>>
                            <?php echo h($voiceOption['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <div class="ai-dictation-status" id="aiDictationStatus" data-default-text="Tap the mic to speak">Tap the mic to speak</div>
        </div>
        <div class="discussion-foot" id="discussionProvider"></div>
    </div>
</aside>

<dialog class="writing-dialog compact" id="discussionSettings" aria-labelledby="discussionSettingsTitle">
    <div class="dialog-head">
        <h2 id="discussionSettingsTitle">Discussion notes</h2>
        <form method="dialog"><button class="close-btn" aria-label="Close">×</button></form>
    </div>
    <form id="discussionNotesForm">
        <label for="discussionTitle">Discussion name</label>
        <input id="discussionTitle" required maxlength="160" placeholder="The choice at the pier">
        <label for="discussionNotes">Decisions, story facts and voice</label>
        <p>Keep the details you want the assistant to remember as this chat grows. They stay in this discussion and never change the book.</p>
        <textarea rows="7" id="discussionNotes" placeholder="Use close third person. She knows who sent the letter, but the reader doesn’t."></textarea>
        <p role="status"></p>
        <div class="dialog-row"><button class="btn btn-primary" type="submit">Save discussion</button></div>
    </form>
</dialog>

<dialog class="writing-dialog" id="discussionPreview" aria-labelledby="discussionPreviewTitle">
    <div class="dialog-head">
        <h2 id="discussionPreviewTitle">What’s shared</h2>
        <form method="dialog"><button class="close-btn" aria-label="Close">×</button></form>
    </div>
    <p id="discussionPreviewInfo"></p>
    <div id="discussionPreviewBody"></div>
    <p role="status"></p>
</dialog>

<dialog class="writing-dialog" id="revisionReview" aria-labelledby="revisionTitle">
    <div class="dialog-head">
        <h2 id="revisionTitle">Review the passage</h2>
        <form method="dialog"><button class="close-btn" aria-label="Close without applying">×</button></form>
    </div>
    <label id="revisionAlternatives">Compare versions of this passage
        <select id="revisionChoice" aria-label="Suggestion to review"></select>
    </label>
    <div class="version-pair">
        <div><h3>Original</h3><pre id="revisionOriginal"></pre></div>
        <div><h3>After approval</h3><pre id="revisionDraft"></pre></div>
    </div>
    <fieldset id="revisionParts">
        <legend>Choose changes to use</legend>
        <div id="revisionChecks"></div>
    </fieldset>
    <p id="revisionInfo"></p>
    <p role="status"></p>
    <div class="dialog-row">
        <button class="btn" id="revisionDismiss">Dismiss</button>
        <button class="btn" id="revisionDismissAll">Dismiss all versions</button>
        <button class="btn" id="revisionRefine">Ask for another pass</button>
        <button class="btn btn-primary" id="revisionApply">Approve &amp; replace</button>
    </div>
</dialog>
