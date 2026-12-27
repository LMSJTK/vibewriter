// Only one save per document can be in flight. A response acknowledges
// the exact generation sent, never later keystrokes.
class WritingQueue {
    constructor({ revision, read, send, status, delay = 1200, draftKey = null }) {
        Object.assign(this, { revision, read, send, status, delay, draftKey });
        this.generation = 0;
        this.saved = 0;
        this.pending = null;
    }

    get dirty() {
        return this.saved !== this.generation;
    }

    cache() {
        if (!this.draftKey) return;
        try {
            if (this.dirty) {
                sessionStorage.setItem(this.draftKey, JSON.stringify({ revision: this.revision, ...this.read() }));
            } else {
                sessionStorage.removeItem(this.draftKey);
            }
        } catch (_) {
            // Private browsing and full storage must not prevent server saves.
        }
    }

    change() {
        this.generation++;
        this.status('saving', 'Saving…');
        this.cache();
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.flush(), this.delay);
    }

    flush() {
        clearTimeout(this.timer);
        if (!this.pending) {
            this.pending = this.drain().finally(() => { this.pending = null; });
        }
        return this.pending;
    }

    async drain() {
        while (this.dirty) {
            const sent = this.generation;
            try {
                const result = await this.send({ ...this.read(), revision: this.revision });
                this.revision = result.revision ?? this.revision;
                this.saved = sent;
                this.cache();
            } catch (error) {
                this.status('error', error.message || 'Save failed.');
                return false;
            }
        }
        this.status('saved', 'Saved');
        return true;
    }
}

async function writingPost(endpoint, payload, timeout = 30000) {
    let result;
    try {
        const response = await fetch('api/' + endpoint + '.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify(payload),
            signal: typeof globalThis.AbortSignal?.timeout === 'function' ? AbortSignal.timeout(timeout) : undefined
        });
        result = await response.json();
    } catch (_) {
        throw new Error('Could not reach VibeWriter. Check your connection and retry.');
    }
    if (!result.success) throw new Error(result.message || 'The request failed.');
    return result;
}

if (typeof module !== 'undefined') module.exports = { WritingQueue };
