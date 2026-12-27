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
            const stale = reviewing.revision !== sceneQueue?.revision || sceneQueue?.dirty;
            el('revisionApply').disabled = el('revisionRefine').disabled = busy || stale;
            el('revisionDismiss').disabled = busy;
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

    function showState(next) {
        if (state?.thread?.id !== next.thread?.id && selection?.refine_id) setSelection(null);
        state = next;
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
        if (input.value.trim() && !confirm('Leave this unsent message and switch discussions?')) return;
        if (id === 'book' || choice?.item_id !== section) {
            const url = new URL('book.php', location.href);
            url.searchParams.set('id', bookId);
            if (choice?.item_id) url.searchParams.set('item', choice.item_id);
            url.searchParams.set('discussion', choice?.id || 'latest');
            navigateBook(url.href);
        } else {
            input.value = '';
            setMode('chat');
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
            const reply = messageBlock(labels[turn.status], turn.reply);
            reply.title = turn.model + ' · ' + turn.created_at + ' UTC';
            const actions = node('div', '', 'discussion-actions');
            if (turn.status === 'pending') {
                actions.append(button('Review revision', () => showReview(turn), 'btn btn-sm btn-primary'));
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
            showState(result);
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
                showState(await post('create', { title, notes: '' }));
            }
            const result = await post('send', { ...current, message, mode });
            const turn = result.turns.find(row => row.id === result.turn_id);
            input.value = '';
            showState(result);
            setMode('chat');
            if (sidebar.classList.contains('active') && turn) {
                input.focus();
                speakAIResponse(turn.reply);
            }
        }, mode === 'chat' ? 'Thinking through your idea…' : 'Drafting a suggestion…');
    }
    submit.onclick = send;
    input.addEventListener('input', controls);
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            send();
        }
    });

    function showReview(turn) {
        reviewing = turn;
        el('revisionOriginal').textContent = turn.passage;
        el('revisionDraft').textContent = turn.reply;
        review.querySelector('[role=status]').textContent = '';
        el('revisionInfo').textContent = turn.revision !== sceneQueue?.revision || sceneQueue?.dirty
            ? 'The draft has changed. Select the current text and ask for a new revision.'
            : 'Approval replaces only the selected words with plain text. You can undo it from Version history.';
        review.showModal();
        controls();
    }
    review.oncancel = event => { if (busy) event.preventDefault(); };
    el('revisionDismiss').onclick = () => run(async () => {
        showState(await post('dismiss', { turn_id: reviewing.id }));
        review.close();
    });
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
            revision: reviewing.revision, approve: true
        });
        // The modal blocks editing through the commit. Reload the new revision,
        // Quill undo stack, planning data and counts together, reopening this chat.
        location.reload();
    });

    controls();
    if (new URL(location.href).searchParams.has('discussion')) window.toggleAIChat();
});
