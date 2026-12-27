function selectedPassage(quill, range) {
    if (!range?.length) return null;
    const raw = quill.getText(range.index, range.length);
    // Keep surrounding whitespace and translate Quill offsets into code points.
    const text = raw.trim();
    const leading = raw.length - raw.trimStart().length;
    return text ? {
        passage: text, passage_start: Array.from(quill.getText(0, range.index + leading)).length
    } : null;
}

// Only the review dialog can submit an approval. The server resolves the
// exact stored suggestion, independently of the message composer.
document.addEventListener('DOMContentLoaded', () => {
    const el = id => document.getElementById(id);
    const sidebar = el('aiChatSidebar');
    if (!sidebar) return;
    const section = Number(sidebar.dataset.section) || null;
    const scope = { book_id: bookId, item_id: section };
    const select = el('discussionSelect');
    const messages = el('aiChatMessages');
    const input = el('aiChatInput');
    const submit = el('discussionSend');
    const status = el('discussionStatus');
    const settings = el('discussionSettings');
    const preview = el('discussionPreview');
    const review = el('revisionReview');
    const quill = richTextEditors.content?.quill;
    const canRevise = !!el('discussionPropose');
    let state, selection = null, mode = 'chat', busy = false, creating = false, reviewing = null;
    let comparison;

    // A failed send should survive a reload without posting the same question
    // again. Keep drafts in this tab only, separated by writer and discussion.
    function draftKey() {
        return ['vibewriter', sidebar.dataset.writer, bookId, section || 'book', 'chat', state?.thread?.id || 'new'].join('/');
    }

    function saveQuestion() {
        try {
            if (!input.value.trim()) sessionStorage.removeItem(draftKey());
            else sessionStorage.setItem(draftKey(), JSON.stringify({
                message: input.value, selection, mode, revision: sceneQueue?.revision,
                last: state?.turns.at(-1)?.id || 0
            }));
            return true;
        } catch (_) { return false; }
    }

    function loadQuestion() {
        let draft;
        try { draft = JSON.parse(sessionStorage.getItem(draftKey())); } catch (_) {}
        if (typeof draft?.message !== 'string') return;
        if (state.turns.some(t => t.id > draft.last && t.prompt === draft.message.trim())) {
            // The server may have saved the reply just before a timeout.
            input.value = '';
            saveQuestion();
            return;
        }
        input.value = draft.message;
        if (canRevise) {
            selection = !sceneQueue?.dirty && draft.revision === sceneQueue?.revision ? draft.selection : null;
            setMode(draft.mode === 'propose' ? 'propose' : 'chat');
        }
    }

    function node(tag, text, css) {
        const element = document.createElement(tag);
        if (css) element.className = css;
        element.textContent = text;
        return element;
    }

    function button(label, click, css = 'chat-link') {
        const control = node('button', label, css);
        control.type = 'button';
        control.onclick = click;
        return control;
    }

    function post(action, extra = {}) {
        return writingPost('ai_chat', {
            ...scope, action, thread_id: state?.thread?.id ?? null, version: state?.thread?.version, ...extra
        }, action === 'send' ? 95000 : 30000);
    }

    function controls() {
        const enabled = !!state?.configured && !busy;
        submit.disabled = !enabled || !input.value.trim() || (mode === 'propose' && !selection);
        input.readOnly = busy;
        select.disabled = busy || !state;
        for (const id of ['discussionNew','discussionEdit','discussionContext','discussionRefresh','discussionArchive']) {
            el(id).disabled = busy || (id !== 'discussionRefresh' && !state);
        }
        sidebar.querySelectorAll('.discussion-modes button, .ai-chat-messages button, .dictation-btn:not(.disabled), #discussionPassage button')
            .forEach(b => { b.disabled = busy; });
        settings.querySelector('button[type=submit]').disabled = busy;
        if (review.open) {
            const stale = comparison.stale || reviewing.revision !== sceneQueue?.revision || sceneQueue?.dirty;
            el('revisionRefine').disabled = busy || stale;
            el('revisionApply').disabled = busy || stale || selectedChanges().length === 0;
            el('revisionParts').disabled = busy || stale;
            el('revisionDismiss').disabled = el('revisionDismissAll').disabled = busy;
            el('revisionChoice').disabled = busy;
            review.querySelector('.close-btn').disabled = busy;
        }
    }

    async function run(task, message = '') {
        if (busy) return;
        busy = true;
        status.textContent = message;
        status.classList.remove('chat-error');
        const dialog = [settings, preview, review].find(d => d.open);
        if (dialog) dialog.querySelector('[role=status]').textContent = '';
        controls();
        try {
            await task();
            status.textContent = '';
        } catch (error) {
            const notice = dialog?.open ? dialog.querySelector('[role=status]') : status;
            notice.textContent = error.message;
            notice.classList.add('chat-error');
        } finally {
            busy = false;
            controls();
        }
    }

    function remember() {
        const url = new URL(location.href);
        if (sidebar.classList.contains('active')) url.searchParams.set('discussion', state?.thread?.id ?? 'latest');
        else url.searchParams.delete('discussion');
        history.replaceState(null, '', url);
    }

    function showState(next, moveDraft = false) {
        const switching = !state || state.thread?.id !== next.thread?.id;
        if (moveDraft) {
            try { sessionStorage.removeItem(draftKey()); } catch (_) {}
        } else if (switching && state) {
            input.value = '';
            selection = null;
            setMode('chat');
        }
        state = next;
        if (moveDraft) saveQuestion();
        else if (switching) loadQuestion();
        select.replaceChildren();
        if (!state.thread) select.add(new Option('Start a discussion', ''));
        const others = document.createElement('optgroup');
        others.label = 'Elsewhere in this book';
        for (const entry of state.threads) {
            const here = entry.item_id === section;
            const label = here ? entry.title : (entry.section || 'Book') + ' · ' + entry.title;
            const option = new Option(label, String(entry.id));
            (here ? select : others).append(option);
        }
        if (section) others.append(new Option('Open book chat', 'book'));
        if (others.childNodes.length) select.append(others);
        select.value = state.thread?.id || '';
        el('discussionArchive').hidden = !state.archive;
        el('discussionSetup').hidden = state.configured;
        el('discussionSetup').textContent = 'To send messages, set OPENAI_API_KEY and enable PHP cURL on the server. Saved discussions remain available.';
        el('discussionProvider').textContent = state.provider + ' · ' + state.model + ' · ' + (section ? 'Current section' : 'Book title') + ' + recent chat';
        el('discussionEdit').textContent = state.thread?.notes ? 'Notes saved' : 'Notes & name';
        renderTurns();
        remember();
    }

    function load(id) {
        return run(async () => showState(await post('open', { thread_id: id || null })), 'Opening discussion…');
    }

    window.toggleAIChat = function () {
        const active = sidebar.classList.toggle('active');
        el('openDiscussion').setAttribute('aria-expanded', String(active));
        if (!active) cancelAIVoicePlayback();
        if (active && !state) load(Number(new URL(location.href).searchParams.get('discussion')));
        else remember();
    };

    select.onchange = () => {
        const id = select.value;
        const choice = state.threads.find(t => String(t.id) === id);
        select.value = state.thread?.id || '';
        if (!saveQuestion() && input.value.trim() && !confirm('Tab storage is unavailable. Leave this unsent message?')) return;
        if (id === 'book' || choice?.item_id !== section) {
            const url = new URL('book.php', location.href);
            url.searchParams.set('id', bookId);
            if (choice?.item_id) url.searchParams.set('item', choice.item_id);
            url.searchParams.set('discussion', choice?.id || 'latest');
            navigateBook(url.href);
        } else {
            load(choice.id);
        }
    };
    el('discussionRefresh').onclick = () => load(state?.thread?.id);

    function messageBlock(name, text, writer = false) {
        const box = node('article', '', writer ? 'discussion-message writer' : 'discussion-message');
        box.append(node('strong', name), node('div', text, 'discussion-text'));
        return box;
    }

    function renderTurns() {
        messages.replaceChildren();
        if (state.earlier) messages.append(button('Show earlier messages', () => run(async () => {
            const height = messages.scrollHeight;
            const result = await post('earlier', { before: state.turns[0].id });
            state.earlier = result.earlier;
            state.turns.unshift(...result.turns);
            renderTurns();
            messages.scrollTop = messages.scrollHeight - height;
        })));
        if (!state.turns.length) {
            const empty = node('div', '', 'discussion-empty');
            empty.append(node('h4', 'Talk it through'), node('p', 'Explore an idea here. Your draft stays as written until you review and approve a revision.'));
            for (const prompt of [
                'What are three ways to raise the stakes?',
                'What might the reader suspect here?',
                'Help me find a quieter ending.'
            ]) empty.append(button(prompt, () => {
                setMode('chat');
                input.value = prompt;
                saveQuestion();
                input.focus();
                controls();
            }, 'discussion-prompt'));
            messages.append(empty);
        }
        for (const turn of state.turns) {
            const user = messageBlock('You', turn.prompt, true);
            if (turn.passage !== null) {
                const excerpt = node('details', '');
                excerpt.append(node('summary', 'Selected passage'), node('div', turn.passage, 'discussion-text'));
                user.append(excerpt);
            }
            const labels = { chat: 'Writing partner', pending: 'Suggested revision', applied: 'Revision approved', dismissed: 'Suggestion dismissed' };
            const reply = messageBlock(labels[turn.status], turn.applied_text ?? turn.reply);
            if (turn.applied_text != null && turn.applied_text !== turn.reply) {
                const proposed = node('details', '');
                proposed.append(node('summary', 'See the full suggestion'), node('div', turn.reply, 'discussion-text'));
                reply.append(proposed);
            }
            reply.title = turn.model + ' · ' + turn.created_at + ' UTC';
            const actions = node('div', '', 'discussion-actions');
            if (turn.status === 'pending') {
                actions.append(button('Review revision', () => showReview(turn.id), 'btn btn-sm btn-primary'));
            }
            if (turn.status === 'chat') actions.append(button('Keep in notes', () => openSettings(false, turn.reply)));
            if (actions.childElementCount) reply.append(actions);
            messages.append(user, reply);
        }
        messages.scrollTop = messages.scrollHeight;
    }

    function openSettings(isNew, idea = '') {
        creating = isNew || !state.thread;
        const notes = creating ? '' : state.thread.notes;
        el('discussionTitle').value = creating ? '' : state.thread.title;
        el('discussionNotes').value = [notes, idea].filter(Boolean).join('\n\n');
        el('discussionSettingsTitle').textContent = creating ? 'New discussion' : 'Discussion notes';
        settings.querySelector('[role=status]').textContent = '';
        settings.showModal();
    }
    el('discussionNew').onclick = () => openSettings(true);
    el('discussionEdit').onclick = () => openSettings(false);
    el('discussionNotesForm').onsubmit = event => {
        event.preventDefault();
        run(async () => {
            const result = await post(creating ? 'create' : 'edit', {
                title: el('discussionTitle').value, notes: el('discussionNotes').value
            });
            showState(result, creating && !state.thread);
            settings.close();
            input.focus();
        });
    };

    function setMode(next) {
        mode = next;
        if (!canRevise) return;
        const proposal = next === 'propose';
        if (!proposal && selection) delete selection.refine_id;
        el('discussionTalk').setAttribute('aria-pressed', String(!proposal));
        el('discussionPropose').setAttribute('aria-pressed', String(proposal));
        input.placeholder = proposal ? 'How should this passage change?' : 'Explore an idea or ask a follow-up…';
        submit.textContent = proposal ? 'Suggest' : 'Send';
        const target = el('discussionPassage');
        target.hidden = !selection && !proposal;
        const label = target.querySelector('span');
        label.textContent = selection ? (selection.refine_id ? 'Another pass on ' : '') + '“' + selection.passage + '”' :
            (quill ? 'Highlight text in the scene to suggest a revision.' : 'Load the rich-text editor to select a passage.');
        label.title = label.textContent;
        target.querySelector('button').hidden = !selection;
        if (!busy && state && input.value.trim()) saveQuestion();
        controls();
    }
    function setSelection(next) {
        selection = next;
        setMode(mode);
    }
    if (canRevise) {
        el('discussionTalk').onclick = () => setMode('chat');
        el('discussionPropose').onclick = () => setMode('propose');
        el('discussionPassage').querySelector('button').onclick = () => setSelection(null);
        quill?.on('selection-change', range => {
            if (!range) return; // Moving focus into chat keeps the highlighted text.
            setSelection(selectedPassage(quill, range));
        });
        quill?.on('text-change', () => setSelection(null));
    }

    async function currentDraft() {
        if (!await flushWriting()) throw new Error('Save your writing before continuing.');
        return { revision: sceneQueue?.revision, ...selection };
    }

    el('discussionContext').onclick = () => {
        el('discussionPreviewTitle').textContent = 'What’s shared';
        const content = el('discussionPreviewBody');
        content.replaceChildren();
        el('discussionPreviewInfo').textContent = 'Reading the saved draft…';
        preview.showModal();
        run(async () => {
            const result = await post('context', await currentDraft());
            el('discussionPreviewInfo').textContent = state.provider + ' will receive this reference text, the ' +
                result.history.length / 2 + ' most recent exchanges below and your next message. Changes to the draft update this context.';
            content.append(node('pre', result.context));
            for (const part of result.history) content.append(messageBlock(part.role === 'user' ? 'You' : 'Writing partner', part.content, part.role === 'user'));
        });
    };

    el('discussionArchive').onclick = () => {
        el('discussionPreviewTitle').textContent = 'Earlier book chats';
        el('discussionPreviewInfo').textContent = 'These messages predate scene discussions and stay out of new conversations.';
        const content = el('discussionPreviewBody');
        content.replaceChildren();
        preview.showModal();
        const page = (before = 0) => run(async () => {
            const response = await fetch('api/get_ai_conversations.php?book_id=' + encodeURIComponent(bookId) + '&before=' + before);
            const result = await response.json();
            if (!result.success) throw new Error('Could not open earlier chats.');
            content.querySelector('button')?.remove();
            const batch = document.createDocumentFragment();
            const turns = result.conversations;
            if (turns.length === 50) batch.append(button('Show earlier messages', () => page(turns[0].id)));
            for (const turn of turns) batch.append(messageBlock('You', turn.message, true), messageBlock('Assistant', turn.response));
            content.prepend(batch);
        });
        page();
    };

    function send() {
        const message = input.value.trim();
        if (!message || busy || submit.disabled) return;
        run(async () => {
            const current = await currentDraft();
            if (!state.thread) {
                const title = Array.from(message.replace(/\s+/g, ' ')).slice(0, 64).join('');
                showState(await post('create', { title, notes: '' }), true);
            }
            saveQuestion();
            const result = await post('send', { ...current, message, mode });
            const turn = result.turns.find(row => row.id === result.turn_id);
            input.value = '';
            saveQuestion();
            showState(result);
            setMode('chat');
            if (sidebar.classList.contains('active') && turn) {
                input.focus();
                speakAIResponse(turn.reply);
            }
        }, mode === 'chat' ? 'Thinking through your idea…' : 'Drafting a suggestion…');
    }
    submit.onclick = send;
    input.addEventListener('input', () => { saveQuestion(); controls(); });
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            send();
        }
    });

    function selectedChanges() {
        return Array.from(el('revisionChecks').querySelectorAll('input:checked'), input => Number(input.value));
    }

    function paintComparison() {
        const chosen = selectedChanges();
        const left = el('revisionOriginal'), right = el('revisionDraft');
        const positions = [left.scrollTop, right.scrollTop];
        for (const pane of [left, right]) {
            pane.replaceChildren(node('span', comparison.before, 'revision-context'));
            for (const part of comparison.parts) {
                const use = chosen.includes(part.index);
                const text = pane === right && use ? part.suggestion : part.original;
                const span = node(use ? 'mark' : 'span', text);
                if (part.index !== null) {
                    span.dataset.change = part.index;
                    span.title = 'Change ' + (part.index + 1);
                }
                pane.append(span);
            }
            pane.append(node('span', comparison.after, 'revision-context'));
            pane.scrollTop = positions[pane === left ? 0 : 1];
        }
        const many = el('revisionChecks').children.length > 1;
        el('revisionApply').textContent = many ? 'Approve ' + chosen.length + (chosen.length === 1 ? ' change' : ' changes') : 'Approve & replace';
        controls();
    }

    function showReview(id) {
        return run(async () => {
            const result = await post('review', { turn_id: id });
            comparison = result;
            reviewing = result.turn;
            const picker = el('revisionChoice');
            picker.replaceChildren();
            result.alternatives.forEach((option, i) => picker.add(new Option((i + 1) + ' · ' + option.prompt, option.id)));
            picker.value = String(id);
            el('revisionAlternatives').hidden = el('revisionDismissAll').hidden = result.alternatives.length < 2;
            const changes = el('revisionChecks');
            changes.replaceChildren();
            for (const part of result.parts) {
                if (part.index === null) continue;
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.checked = true;
                box.value = part.index;
                const label = node('label', '');
                const text = part.suggestion;
                label.append(box, node('span', (part.index + 1) + ' · ' + text));
                label.title = text;
                changes.append(label);
            }
            el('revisionParts').hidden = changes.children.length < 2;
            review.querySelector('[role=status]').textContent = '';
            const stale = result.stale || reviewing.revision !== sceneQueue?.revision || sceneQueue?.dirty;
            el('revisionInfo').textContent = stale
                ? 'The draft has changed. Select the current text and ask for a new revision.'
                : 'Only highlighted text will be replaced. New words use plain text. Undo from Version history.';
            el('revisionOriginal').scrollTop = el('revisionDraft').scrollTop = 0;
            paintComparison();
            if (!review.open) review.showModal();
        }, 'Preparing comparison…');
    }
    el('revisionChoice').onchange = event => {
        const chosen = Number(event.target.value);
        event.target.value = String(reviewing.id);
        showReview(chosen);
    };
    el('revisionChecks').onchange = event => {
        paintComparison();
        for (const pane of [el('revisionOriginal'), el('revisionDraft')]) {
            const target = pane.querySelector('[data-change="' + event.target.value + '"]');
            target?.scrollIntoView({ block: 'nearest' });
        }
    };
    review.oncancel = event => { if (busy) event.preventDefault(); };
    el('revisionDismiss').onclick = () => run(async () => {
        showState(await post('dismiss', { turn_id: reviewing.id }));
        review.close();
    });
    el('revisionDismissAll').onclick = () => {
        if (!confirm('Dismiss all pending versions of this passage in this discussion? Your draft will stay as written.')) return;
        run(async () => {
            showState(await post('dismiss_all', { turn_id: reviewing.id }));
            review.close();
        });
    };
    el('revisionRefine').onclick = () => {
        selection = { passage: reviewing.passage, passage_start: reviewing.passage_start, refine_id: reviewing.id };
        setMode('propose');
        review.close();
        input.focus();
    };
    el('revisionApply').onclick = () => run(async () => {
        if (!await flushWriting() || sceneQueue.revision !== reviewing.revision || sceneQueue.dirty) {
            throw new Error('Save and reselect the latest passage before requesting a new suggestion.');
        }
        await writingPost('approve_revision', {
            ...scope, thread_id: state.thread.id, version: state.thread.version, turn_id: reviewing.id,
            revision: reviewing.revision, approve: true, parts: selectedChanges()
        });
        // The modal blocks editing through the commit. Reload the new revision,
        // Quill undo stack, planning data and counts together, reopening this chat.
        location.reload();
    });

    controls();
    if (new URL(location.href).searchParams.has('discussion')) window.toggleAIChat();
});
