# Saved discussions and scene revisions

## How to return to a conversation

Open **AI Assistant** in the scene you were working on. The picker opens the most recently updated discussion for that section. Selecting another scene’s discussion opens that scene with the chosen chat. Bookmark the page with the sidebar open to keep a direct link. You still need to sign in as the book’s owner.

The Characters, Locations and Plot Threads pages share the book-level chat. The **Chat** button on a character’s card opens that character’s separate roleplay page. It uses its own provider settings.

## What the model receives

**What’s shared** previews the current reference text and previous messages. The application adds the writer’s next message and the instructions for the selected mode. Sending or previewing waits for the writer’s own pending saves. The preview itself makes no model request.

| Material | How it is used |
| --- | --- |
| Book | The title. Opening book chat does not send the manuscript. |
| Open section | Title, up to 8,000 UTF-8 bytes of synopsis and 64,000 bytes of draft text. The preview marks excerpts. |
| Selection | The highlighted words, up to 16,000 bytes. A second pass also includes the exact alternative selected for refinement. |
| Discussion notes | Up to 12,000 bytes of decisions, facts or style guidance the writer explicitly saves in this thread. **Keep in notes** opens an editable draft for confirmation. |
| Previous turns | The latest 16 question and answer pairs in this discussion, capped at 96,000 bytes. Older messages remain browsable. Suggestions are labeled as pending, dismissed or applied. |

For a long conversation, keep a short summary of choices in the notes. Update it when a decision changes. Abandoned suggestions do not become story records. Other threads, the former book chat archive and the writer’s ChatGPT account history stay outside the prompt.

The server uses the [OpenAI Responses API](https://developers.openai.com/api/docs/guides/text) with `store: false` and [supplies the relevant exchanges on each turn](https://developers.openai.com/api/docs/guides/conversation-state). The provider still processes the text. See [OpenAI’s API data controls](https://developers.openai.com/api/docs/guides/your-data). Optional network voice playback has separate settings and may send spoken replies to a voice service.

## What changes the manuscript

- **Brainstorm** saves completed exchanges. A natural-language request such as “Apply that now” cannot authorize a write. The assistant receives no tools.
- **Suggest a revision** works on a selection in a scene or chapter using the rich-text editor. Select across ordinary paragraphs or work within one heading, list item or quotation. Start with a shorter selection if complex formatting prevents a safe match.
- **Review revision** compares the selected passage with the proposed wording. Dismissal and asking for another pass leave the scene intact. An older pending alternative remains available until the draft changes.
- **Approve & replace** submits the suggestion ID to a separate endpoint. The server checks the writer, book, section, thread version, pending status, scene revision, exact position and original text. Only the saved suggestion can be applied. Replacement text is plain prose. Formatting outside the selected words is retained.
- The replacement, word count, snapshot and approval status commit together. To undo, restore **Before approved revision** in **Version history**. The current version is saved before restoration.

## Storage and rollout

Run the [database upgrade and provider setup](README.md#upgrade-an-existing-installation) before using the new sidebar. The PHP web process needs access to the configured environment variables. Drafting and reading existing discussions still work without a model key.

The database holds names and notes in `writing_threads` and messages, passage references and review state in `writing_turns`. Moving a scene to Trash hides its threads. Restoring the scene brings them back, with a new scene revision. The earlier `ai_conversations` table is a read-only archive because those messages cannot reliably be assigned to individual scenes. The downloadable JSON book backup excludes conversations. Keep database backups to preserve them.

If a request fails, the composer keeps the question. Use the refresh control to check the latest saved exchange before resending after a timeout. Concurrent replies cannot both advance the same thread version.

## Verification

The [test commands](README.md#test-the-writing-workflow) use a disposable database and simulated provider replies. To check a configured model, start a sample scene, ask for two endings, reload and ask what changes in the second ending. Check that the answer refers to the right option. Request two versions of one sentence, approve one and restore the snapshot. Verify the original wording and the surrounding paragraphs.
