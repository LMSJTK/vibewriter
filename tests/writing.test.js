const assert = require('node:assert/strict');
const test = require('node:test');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const vm = require('node:vm');
const { WritingQueue } = require('../assets/js/writing');

test('one in-flight save, including changes typed during a slow request', async () => {
    const sent = [];
    let document = 'first';
    let release;
    const blocked = new Promise(resolve => { release = resolve; });
    const queue = new WritingQueue({
        revision: 7, read: () => ({ document }), status() {},
        async send(payload) {
            sent.push(payload);
            await blocked;
            return { revision: payload.revision + 1 };
        }
    });
    queue.change();
    const first = queue.flush();
    document = 'last';
    queue.change();
    const last = queue.flush();
    assert.equal(sent.length, 1);
    assert.equal(queue.dirty, true);
    release();
    assert.equal(await first, true);
    assert.equal(await last, true);
    assert.deepEqual(sent, [{ document: 'first', revision: 7 }, { document: 'last', revision: 8 }]);
    assert.equal(queue.dirty, false);
    assert.equal(queue.revision, 9);
});

test('failed requests stay dirty and retry the same revision', async () => {
    const states = [];
    let offline = true;
    const queue = new WritingQueue({
        revision: 1, read: () => ({ outline: 'Still here' }),
        status: state => states.push(state),
        async send({ revision }) {
            assert.equal(revision, 1);
            if (offline) throw new Error('offline');
            return { revision: 2 };
        }
    });
    queue.change();
    assert.equal(await queue.flush(), false);
    assert.equal(states.at(-1), 'error');
    assert.equal(queue.dirty, true);
    offline = false;
    assert.equal(await queue.flush(), true);
    assert.equal(queue.dirty, false);
    assert.equal(states.at(-1), 'saved');
});

function mockWorkspace() {
    const elements = {};
    const document = {
        addEventListener() {},
        body: { classList: { add() {} } },
        getElementById(id) {
            return elements[id] ??= { value: '', addEventListener() {} };
        }
    };
    class Quill {
        constructor() {
            this.root = {};
            this.clipboard = { dangerouslyPasteHTML: html => { this.root.innerHTML = html; } };
        }
        on(name, handler) { if (name === 'text-change') this.change = handler; }
    }
    const context = vm.createContext({
        document, URLSearchParams, Quill, console, addEventListener() {}, location: { search: '?id=7&item=9' }
    });
    context.window = context;
    context.load = file => vm.runInContext(readFileSync(join(__dirname, '..', 'assets/js', file), 'utf8'), context);
    context.load('writing.js');
    context.load('book.js');
    return context;
}

test('Quill user edits replace the hidden source in all three editors', () => {
    const page = mockWorkspace();
    for (const key of ['content', 'synopsis', 'outlineNotes']) {
        const sourceId = key + 'Source';
        page.document.getElementById(sourceId).value = '<p>Old</p>';
        const quill = page.setupQuillEditor({ key, containerId: key, sourceId });
        quill.root.innerHTML = '<p>New <em>scene</em></p>';
        quill.change({}, {}, 'user');
        assert.equal(page.getRichTextValue(key, sourceId), quill.root.innerHTML);
        quill.root.innerHTML = '<p><br></p>';
        quill.change({}, {}, 'user');
        assert.equal(page.getRichTextValue(key, sourceId), '');
    }
});

test('the character page can load both classic scripts in the same window', () => {
    const page = mockWorkspace();
    page.load('character_detail.js');
    assert.equal(typeof page.sendCharacterMessage, 'function');
    assert.equal(typeof page.saveDialogueToScene, 'function');
});

test('chat uses Unicode offsets and leaves surrounding whitespace in the scene', () => {
    const page = mockWorkspace();
    page.load('discussions.js');
    const scene = '🌊 Wait. Wait.\n';
    const editor = { getText: (start, length) => scene.slice(start, start + length) };
    const range = { index: scene.lastIndexOf(' Wait.'), length: 7 };
    const selection = page.selectedPassage(editor, range);
    assert.equal(selection.passage_start, [...'🌊 Wait. '].length);
    assert.equal(selection.passage, 'Wait.');
    assert.equal(page.selectedPassage(editor, { index: 2, length: 1 }), null);
    assert.equal(page.selectedPassage(editor, { index: 3, length: 0 }), null);
});

test('book chat loads alongside each story reference page', () => {
    for (const name of ['characters', 'locations', 'plot_threads']) {
        const page = mockWorkspace();
        page.load('discussions.js');
        page.load(name + '.js');
        assert.equal(typeof page.selectedPassage, 'function');
    }
});
