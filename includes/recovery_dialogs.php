<dialog class="writing-dialog" id="historyDialog" aria-labelledby="historyTitle">
    <div class="dialog-head">
        <h2 id="historyTitle">Version history</h2>
        <form method="dialog"><button class="btn btn-sm">Close</button></form>
    </div>
    <form id="snapshotForm" class="dialog-row">
        <input type="text" name="title" aria-label="Snapshot name" maxlength="100" placeholder="Name this version (optional)">
        <button class="btn btn-primary" type="submit">Save snapshot</button>
    </form>
    <label for="versions">Earlier versions</label>
    <select id="versions"></select>
    <div class="version-pair">
        <section><h3>Current draft</h3><pre id="currentPreview"></pre></section>
        <section><h3>Selected version</h3><pre id="versionPreview"></pre></section>
    </div>
    <p id="restoreNote">Restoring also saves your current draft as a snapshot.</p>
    <div class="dialog-row">
        <span id="historyStatus" role="status"></span>
        <button type="button" class="btn btn-primary" id="restoreVersion" disabled>Restore selected version</button>
    </div>
</dialog>

<dialog class="writing-dialog compact" id="trashDialog" aria-labelledby="trashTitle">
    <div class="dialog-head">
        <h2 id="trashTitle">Trash</h2>
        <form method="dialog"><button class="btn btn-sm">Close</button></form>
    </div>
    <p>Restore a section with its nested items and snapshots. If its parent is still in Trash, the section returns to the top of the binder.</p>
    <div id="trashItems" role="status"></div>
</dialog>

<dialog class="writing-dialog compact" id="exportDialog" aria-labelledby="exportTitle">
    <div class="dialog-head">
        <h2 id="exportTitle">Export book</h2>
        <form method="dialog"><button class="btn btn-sm">Close</button></form>
    </div>
    <h3>Manuscript</h3>
    <p>Download the chapters and scenes in binder order, without notes, synopses or deleted sections.</p>
    <div class="dialog-row">
        <button class="btn btn-primary" data-download="txt">Plain text (.txt)</button>
        <button class="btn btn-primary" data-download="md">Markdown (.md)</button>
    </div>
    <h3>Book backup</h3>
    <p>Keep a restorable copy of the binder, notes, versions, Trash, outline and story records. Media files and AI chats are excluded. Restore as a separate book from My Books.</p>
    <button class="btn" data-download="backup">Download backup (.json)</button>
    <p role="status" id="exportStatus"></p>
</dialog>

<dialog class="writing-dialog compact" id="metadataDialog" aria-labelledby="metadataTitle">
    <form id="metadataForm">
        <h2 id="metadataTitle">Section details</h2>
        <label>Point of view<input name="pov"></label>
        <label>Setting<input name="setting"></label>
        <label>Subplot<input name="subplot"></label>
        <label>Tone<input name="tone"></label>
        <div class="dialog-row">
            <button type="button" class="btn" onclick="this.closest('dialog').close()">Cancel</button>
            <button class="btn btn-primary" type="submit">Save details</button>
        </div>
    </form>
</dialog>
