const byId = id => document.getElementById(id);

function manuscriptPlainText(value) {
    const template = document.createElement('template');
    template.innerHTML = (value || '').replace(/<br\s*\/?>|<\/(?:p|li|div|h[1-6]|blockquote)>/gi, '\n');
    return template.content.textContent.trim();
}

function offerDraftCopy(draft, name) {
    const text = [draft.synopsis, draft.content ?? draft.outline].filter(Boolean).join('\n\n');
    const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'unsaved-' + name + '.txt';
    link.textContent = 'Download your unsaved ' + name + ' from this tab';
    link.className = 'draft-copy';
    document.querySelector('.content-area').prepend(link);
    link.addEventListener('click', () => link.remove());
}

async function savedForAction() {
    if (await flushWriting()) return true;
    alert('Fix the save error before continuing. Your edits are still in the editor.');
    return false;
}

let historyContext;
let previewSequence = 0;
const historyDialog = byId('historyDialog');
const versions = byId('versions');
const restoreButton = byId('restoreVersion');
const historyStatus = byId('historyStatus');
const snapshotForm = byId('snapshotForm');
const snapshotButton = snapshotForm.querySelector('button');

function previewText(record) {
    const synopsis = manuscriptPlainText(record.synopsis);
    const body = manuscriptPlainText(record.content ?? record.outline);
    return (synopsis ? 'Synopsis\n' + synopsis + '\n\n' : '') + (body || '(Empty)');
}

async function previewVersion() {
    const sequence = ++previewSequence;
    const id = versions.value;
    const preview = byId('versionPreview');
    restoreButton.disabled = true;
    preview.textContent = '';
    if (!id) return;
    historyStatus.textContent = 'Loading preview…';
    try {
        const row = await writingPost('recovery', {
            ...historyContext, action: 'preview', snapshot_id: id
        });
        if (sequence !== previewSequence) return;
        preview.textContent = previewText(row);
        const legacy = historyContext.target === 'item' && row.synopsis === null;
        byId('restoreNote').textContent = legacy
            ? 'This older snapshot restores only the text. Your current synopsis will be kept and the current draft backed up.'
            : 'Restoring also saves your current draft as a snapshot.';
        historyStatus.textContent = '';
        restoreButton.disabled = false;
    } catch (error) {
        if (sequence === previewSequence) historyStatus.textContent = error.message;
    }
}

async function loadVersions() {
    const context = historyContext;
    ++previewSequence;
    versions.replaceChildren();
    versions.disabled = true;
    restoreButton.disabled = true;
    byId('versionPreview').textContent = '';
    historyStatus.textContent = 'Loading versions…';
    const result = await writingPost('recovery', { ...context, action: 'history' });
    if (historyContext !== context) return;
    if (!result.items.length) {
        historyStatus.textContent = 'Create a snapshot to keep this draft.';
        versions.add(new Option('No earlier versions', ''));
        return;
    }
    for (const row of result.items) {
        versions.add(new Option(row.title + ' · ' + row.snapshot_date, row.id));
    }
    versions.disabled = false;
    await previewVersion();
}

async function openHistory(target) {
    if (!(await savedForAction())) return;
    const queue = target === 'item' ? sceneQueue : outlineQueue;
    historyContext = {
        book_id: bookId, item_id: target === 'item' ? itemId : null, target, revision: queue.revision
    };
    byId('historyTitle').textContent = target === 'item' ? 'Version history' : 'Outline history';
    byId('currentPreview').textContent = previewText(queue.read());
    snapshotForm.reset();
    historyDialog.showModal();
    try {
        await loadVersions();
    } catch (error) {
        historyStatus.textContent = error.message;
    }
}

versions.addEventListener('change', previewVersion);
snapshotForm.addEventListener('submit', async event => {
    event.preventDefault();
    snapshotButton.disabled = true;
    try {
        await writingPost('create_snapshot', { ...historyContext, title: snapshotForm.elements.title.value });
        snapshotForm.reset();
        await loadVersions();
    } catch (error) {
        historyStatus.textContent = error.message;
    } finally {
        snapshotButton.disabled = false;
    }
});

restoreButton.addEventListener('click', async () => {
    if (!versions.value || !confirm('Restore this version? Your current draft will be saved first.')) return;
    if (!(await savedForAction())) return;
    restoreButton.disabled = true;
    try {
        await writingPost('recovery', {
            ...historyContext, action: 'restore', snapshot_id: versions.value
        });
        window.location.reload();
    } catch (error) {
        historyStatus.textContent = error.message;
        restoreButton.disabled = false;
    }
});

async function openTrash() {
    const container = byId('trashItems');
    container.textContent = 'Loading…';
    byId('trashDialog').showModal();
    try {
        const result = await writingPost('recovery', { book_id: bookId, action: 'trash' });
        container.textContent = result.items.length ? '' : 'Trash is empty.';
        for (const item of result.items) {
            const row = document.createElement('div');
            row.className = 'dialog-row';
            const label = document.createElement('span');
            label.textContent = item.title + ' · ' + item.item_type + ' · ' + item.trashed_at;
            const restore = document.createElement('button');
            restore.className = 'btn btn-primary btn-sm';
            restore.textContent = 'Restore';
            restore.onclick = async () => {
                if (!(await savedForAction())) return;
                restore.disabled = true;
                try {
                    await writingPost('recovery', { book_id: bookId, action: 'recover', trash_id: item.id });
                    window.location.assign('book.php?id=' + bookId + '&item=' + item.id);
                } catch (error) {
                    alert(error.message);
                    restore.disabled = false;
                }
            };
            row.append(label, restore);
            container.append(row);
        }
    } catch (error) {
        container.textContent = error.message;
    }
}

function showExportModal() {
    byId('exportStatus').textContent = '';
    byId('exportDialog').showModal();
}

document.querySelectorAll('[data-download]').forEach(button => {
    button.onclick = async () => {
        if (!(await savedForAction())) return;
        const format = button.dataset.download;
        const status = byId('exportStatus');
        button.disabled = true;
        status.textContent = 'Preparing download…';
        try {
            const response = await fetch('api/export.php?' + new URLSearchParams({ book_id: bookId, format }));
            if (!response.ok || !response.headers.has('Content-Disposition')) {
                throw new Error('Download failed. Check that you are signed in and retry.');
            }
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = 'vibewriter-' + bookId + '-' + new Date().toISOString().slice(0, 10)
                + (format === 'backup' ? '.json' : '.' + format);
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 60000);
            status.textContent = 'Download started.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    };
});

const metadataForm = byId('metadataForm');
function showItemMetadata() {
    const metadata = planningState.itemsById[itemId]?.metadata ?? window.itemMetadata;
    for (const field of metadataForm.querySelectorAll('input')) field.value = metadata[field.name] || '';
    byId('metadataDialog').showModal();
}

metadataForm.addEventListener('submit', async event => {
    event.preventDefault();
    const metadata = Object.fromEntries(new FormData(metadataForm));
    if (!(await updateItemFields(itemId, { metadata }))) {
        alert('Could not save the details. Please retry.');
        return;
    }
    window.itemMetadata = metadata;
    if (planningState.itemsById[itemId]) {
        Object.assign(planningState.itemsById[itemId].metadata, metadata);
        renderCorkboard();
        renderOutliner();
    }
    byId('metadataDialog').close();
});
