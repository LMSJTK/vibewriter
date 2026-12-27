# VibeWriter

**AI-Powered Book Writing & Organization Tool**

VibeWriter is a comprehensive web-based application designed for authors who want to write, organize, and develop their books with the assistance of AI. Inspired by professional writing tools like Scrivener, Atticus, and Plottr, VibeWriter combines powerful organizational features with generative AI to help you bring your stories to life.

## Current features

- Organize multiple books with folders, chapters, scenes, notes and research in a hierarchical binder.
- Draft with rich text, scene synopses, word counts, status, dictation and autosave.
- Plan with a drag-and-drop corkboard, a sortable outliner, section details and independent outline notes.
- Track characters, locations and open or resolved plot threads. Preview saved dialogue before appending it to a scene.
- Compare and restore text versions, recover deleted sections, download a book backup and export a plain text or Markdown manuscript.
- Brainstorm in named book and scene discussions, keep decisions in notes and review passage revisions side by side.

[Set up OpenAI for the writing assistant](#ai-configuration). Drafting, planning, recovery and export work without a provider. Character roleplay, voice, portraits and playlists have separate settings.

## Technology Stack

- **Backend**: PHP 8.1+ with PDO (no frameworks - pure vanilla PHP)
- **Database**: MySQL/MariaDB
- **Frontend**: HTML5, CSS3, Vanilla JavaScript
- **AI Integration**: Anthropic Claude or OpenAI GPT chat models
- **Architecture**: RESTful API design with JSON responses

## Installation

### Requirements

- PHP 8.1 or higher with PDO MySQL. Use a maintained release. Enable cURL for model requests and DOM and mbstring for passage revisions.
- MySQL 5.7+ or MariaDB 10.2+
- Web server (Apache, Nginx, or PHP built-in server)
- Composer (optional, not currently required)

### Upgrade an existing installation

Run this upgrade even if you installed manuscript recovery earlier. It adds `writing_threads` and `writing_turns` and keeps existing book chats in their original table.

1. Back up the database and uploads. Pause writes, deploy the updated files together and keep your local database and provider settings.
2. From the application root run `php database/upgrade.php` against your configured database **before opening the new editor**. The CLI script fills in missing tables, columns and indexes and can be rerun. Test it on a copy first. It works whether or not you previously applied the character migration. Do not reapply the old SQL migration.
3. Reload open tabs. Check a disposable scene, restore a snapshot and restore a downloaded book backup on the dashboard. Older snapshots contain only the section text, so restoring one keeps today's synopsis.

The CLI and website both use `config/database.php`. For an isolated environment you can override its connection with `VIBEWRITER_DB_HOST`, `VIBEWRITER_DB_NAME`, `VIBEWRITER_DB_USER` and `VIBEWRITER_DB_PASS`. Both processes must use the same settings. To roll back, restore the previous application and the matching pre-upgrade database together. The older code cannot distinguish trashed sections.

### Quick start for a new installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/LMSJTK/vibewriter.git
   cd vibewriter
   ```

2. **Set up your web server**
   - Point your document root to the `vibewriter` directory
   - Ensure `.htaccess` files are enabled (for Apache)

3. **Run the installation**
   - Navigate to `http://your-domain/install.php`
   - Enter your database credentials
   - The installer will create the database and tables automatically

4. **Register your account**
   - Navigate to `http://your-domain/register.php`
   - Create your user account
   - Start writing!

### Manual Database Setup

If you prefer to set up the database manually:

```bash
mysql -u root -p
CREATE DATABASE vibewriter CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vibewriter;
SOURCE database/schema.sql;
```

Then update `config/database.php` with your credentials. Both the installer and the full schema include the character tables and version history.

## Usage Guide

### Creating Your First Book

1. Log in to your account
2. Click "New Book" on the dashboard
3. Enter your book title, genre, and description
4. Click "Create Book"

### Writing Your Book

1. Open your book from the dashboard
2. Use the **Binder** (left sidebar) to create chapters and scenes
3. Click on any item to start writing
4. Autosave runs after a short pause. Press Ctrl+S or Cmd+S to save immediately. Wait for **Saved** before closing the browser. If a request fails, use **Retry**. If another tab already changed the text, copy your draft before reloading. When browser storage is available, the current tab also keeps a temporary copy of unsaved scene and outline text for reload recovery.

### Using the AI Assistant

1. Open a scene and choose **AI Assistant**. Start with **Brainstorm** and ask “Give me two ways to end this scene.” The first message names the discussion. Use **+ New** for a different direction.
2. Reopen the scene, choose the discussion and ask “What would the second ending cost her?” VibeWriter saves complete exchanges under your account. **Older chats** opens the separate archive from earlier versions.
3. Use **Keep in notes** to review and save a decision. Use **Notes & name** to edit the discussion name, style reminders and story facts. **What’s shared** previews the reference text and exchanges sent with the next message.
4. Highlight a passage in a scene or chapter, choose **Suggest a revision** and describe the change. **Review revision** shows both versions. Close it to decide later, **Dismiss** it or **Ask for another pass** on that particular wording.
5. Compare versions of the same passage in the review window. When the alternatives have matching sentence boundaries, uncheck any edits you want to leave out. **After approval** previews exactly which words will change. **Dismiss all versions** sets aside the pending alternatives for that passage in this discussion.
6. Only the **Approve** button updates the manuscript. Changed words use plain text. Unchecked sentences keep their formatting. **Version history → Before approved revision** restores the original in one step. If the scene changed, reselect the current text and ask again.

Try the [five-sentence writing trial](examples/README.md). **My Books → Restore a backup** opens the [practice book](examples/ferry-ticket.json) as an independent copy. It includes a scene and a note with the prompts.

The assistant cannot directly edit your draft, binder, characters, locations or plot threads. Asking it to apply a change in a message has no effect on the manuscript. Your own typing still autosaves. Unsent questions can survive a refresh in the same tab when session storage is available. [Read how context and approvals work](PERSISTENT_CONVERSATIONS.md).

### Organizing Your Work

- **Folders**: Group related chapters or sections
- **Chapters**: Main divisions of your book
- **Scenes**: Individual writing segments within chapters
- **Notes**: Ideas, reminders, and planning documents
- **Research**: Reference materials and background information

### Planning Workspace (Corkboard, Outliner & Notes)

1. Open a book and use the tabs above the editor to switch between **Editor**, **Corkboard**, and **Outliner** views.
2. On the **Corkboard**, drag cards or use the keyboard handle (focus the ⋮⋮ button and press arrow keys) to reorder scenes. Drops are saved instantly and reflected in the binder.
3. The **Outliner** lists the same items in a table. Click column headers to sort, edit titles or POV inline, and update status with the dropdown — changes auto-save via existing endpoints.
4. Selecting a card or row updates the binder/editor selection so your writing, planning, and metadata always stay in sync.
5. Use **Outline Notes** for a traditional nested outline. Press Tab/Shift+Tab (or the toolbar buttons) to indent/outdent bullets, and jot down freeform beats or questions that auto-save as you type.

### Recover drafts and export a book

- Open **Version history** on a section or **Outline history** in Outline Notes. Name a snapshot before a major revision. Automatic versions save the previous nonempty text at most once every five minutes per section or outline during edits. There is no background timer when idle.
- Choose a version to compare its text with the current draft. **Restore selected version** restores the stored formatting and creates a **Before restore** snapshot. Section versions cover content and synopsis, leaving the title and planning details alone.
- **Move to Trash** keeps nested items and their snapshots. Use **Trash** in the binder to bring a section back. Separately removed children stay in Trash. If the original parent is in Trash the restored section returns to the top level. Trash is retained until the project is deleted.
- Choose **Export** for UTF-8 text or Markdown with headings in binder order. Both contain active chapters and scenes. These are reading copies without rich-text styling, notes, or synopses.
- Choose **Export → Download backup** for a restorable JSON file. **My Books → Restore a backup** creates an independent book with the original title, binder, notes, metadata, versions, Trash, outline, characters, locations and plot threads. It excludes chats, dialogue logs, playlists and media. Keep database and upload backups for full site recovery. The server's PHP upload, POST and memory limits must accommodate your file.

### Test the writing workflow

Run `node --test tests/*.test.js` with Node 20+ for planning utilities, script compatibility, editor event handling, slow saves and retries. For database checks, configure a **disposable** database whose name ends in `_test` via the environment variables above, then run the commands below.

```sh
php database/upgrade.php
php tests/manuscript.php
php tests/discussions.php
```

Both tests create and remove disposable users. The manuscript checks exercise recovery and export. The discussion checks use simulated replies to test context, scope, provider failures, stale tabs, explicit approval and the recovery snapshot. They make no provider requests.

## Project Structure

```
vibewriter/
├── api/                    # API endpoints for AJAX requests
│   ├── ai_chat.php        # AI chat integration
│   ├── create_item.php    # Create chapters/scenes
│   ├── delete_item.php    # Delete items
│   ├── save_item.php      # Auto-save content
│   └── update_item.php    # Update item properties
├── assets/
│   ├── css/               # Stylesheets
│   │   ├── auth.css       # Authentication pages
│   │   ├── book.css       # Book view styles
│   │   └── main.css       # Main application styles
│   └── js/                # JavaScript files
│       └── book.js        # Book view interactivity
├── config/                # Configuration files
│   ├── config.php         # Main configuration
│   └── database.php       # Database connection
├── database/              # Database schemas
│   └── schema.sql         # Complete database structure
├── includes/              # PHP includes and functions
│   ├── auth.php           # Authentication functions
│   ├── book_items.php     # Book item management
│   └── books.php          # Book management functions
├── uploads/               # User uploaded files (created on install)
│   ├── characters/
│   ├── covers/
│   ├── locations/
│   └── research/
├── book.php               # Main book editing interface
├── dashboard.php          # User dashboard
├── index.php              # Landing page
├── install.php            # Installation wizard
├── login.php              # Login page
├── logout.php             # Logout handler
├── register.php           # Registration page
└── README.md              # This file
```

## Database Schema

The application uses a comprehensive relational database structure:

- **users** - User accounts
- **books** - Book/project metadata
- **book_items** - Hierarchical structure (chapters, scenes, notes)
- **characters** - Character profiles
- **locations** - Settings and places
- **plot_threads** - Story arcs and subplots
- **research_items** - Reference materials
- **ai_conversations** - Read-only archive of earlier book chats
- **writing_threads** and **writing_turns** - Named discussions, notes, exchanges, suggestions and review state
- **snapshots** - Version control
- **writing_sessions** - Productivity tracking
- **generated_media** - AI-generated images
- **item_metadata** - Custom fields
- **tags** - Flexible categorization

## Security Features

- **Password Hashing**: bcrypt via PHP's `password_hash()`
- **CSRF Protection**: Token-based CSRF prevention
- **SQL Injection Protection**: PDO prepared statements
- **XSS Prevention**: HTML escaping on output
- **Session Management**: Secure session handling
- **Authentication**: Login required for all operations
- **Authorization**: Users can only access their own books

## API Endpoints

The editor posts JSON with its session's `X-CSRF-Token` header for saves and recovery. Text writes include a numeric `revision` from the editor. A stale write returns HTTP 409 and keeps the stored version. Snapshots require a book and the section ID or an explicit outline target.

- `POST /api/save_item.php` - Auto-save content
- `POST /api/create_item.php` - Create new item
- `POST /api/update_item.php` - Update item properties
- `POST /api/delete_item.php` - Delete item
- `POST /api/create_snapshot.php` - Create version snapshot
- `POST /api/recovery.php` - List, preview and restore versions or recover trash
- `GET /api/export.php` - Download a manuscript or book backup
- `POST /api/ai_chat.php` - Discussion management, context preview, text requests and dismissal
- `POST /api/approve_revision.php` - Apply selected changes from one pending suggestion to its original scene revision

## Configuration

### Database Configuration
Edit `config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'vibewriter');
define('DB_USER', 'your_username');
define('DB_PASS', 'your_password');
```

### AI configuration

Set these environment variables for the **PHP web process**. Restart that process after changing its environment. VibeWriter reads the process environment directly and does not automatically load a `.env` file.

| Variable | Use |
| --- | --- |
| `OPENAI_API_KEY` | A server-side [OpenAI project key](https://platform.openai.com/api-keys). Keep it out of browser code, prompts and the repository. |
| `VIBEWRITER_OPENAI_MODEL` | Optional [Responses API](https://developers.openai.com/api/docs/guides/text) text model available to the project. New installations default to [gpt-5.4-mini](https://developers.openai.com/api/docs/models/gpt-5.4-mini). |

[API billing is separate from ChatGPT](https://help.openai.com/en/articles/9039756-managing-billing-for-chatgpt-and-the-api-platform). All writers with access to this instance use its server project. Limit access to intended writers and check project usage. The sidebar starts its own history and does not import ChatGPT chats or memory.

An explicit `OPENAI_API_KEY` takes priority for the writing assistant only. Existing installations with `AI_PROVIDER` and `AI_API_KEY` configured in PHP can continue using their OpenAI or Anthropic provider for text-only scene chat. Set a supported model if the historical one is unavailable. Without a configured key, saved discussions and review remain available.

For a first live check, use a disposable scene. Confirm the provider and model at the bottom of the sidebar, preview **What’s shared**, and try the two-ending example above.

## Development Roadmap

### Phase 1: Core Writing Features ✅
- [x] User authentication
- [x] Book project management
- [x] Hierarchical Binder structure
- [x] Text editor with auto-save
- [x] AI chat integration
- [x] Snapshots/version control

### Phase 2: Character & World Building (In Progress)
- [ ] Character sheet templates
- [ ] AI character generation
- [x] Location/setting manager
- [ ] World-building tools
- [ ] Character relationship mapping

### Phase 3: Visual Planning
- [x] Corkboard view with index cards
- [x] Outliner view with metadata columns
- [x] Drag-and-drop reorganization
- [ ] Timeline view
- [ ] Story structure templates

### Phase 4: Media & Assets
- [ ] AI image generation for characters
- [ ] AI scene visualization
- [ ] Research file management
- [ ] Image galleries
- [ ] Mood boards

### Phase 5: Export & Publishing
- [x] Plain text and Markdown manuscript export
- [x] Restorable book backup
- [ ] Export to PDF
- [ ] Export to EPUB
- [ ] Export to DOCX
- [ ] Manuscript formatting
- [ ] Publishing templates

### Phase 6: Collaboration
- [ ] Multi-user editing
- [ ] Comments and feedback
- [ ] Share projects
- [ ] Editor workflow

## Contributing

This project is in active development. Contributions are welcome!

## License

[Add your license here]

## Credits

Inspired by:
- **Scrivener** - For the Binder concept and hierarchical organization
- **Atticus** - For user-friendly design principles
- **Plottr** - For visual planning approaches
- **Reedsy Studio** - For collaboration features
- **Campfire** - For world-building organization

Built with passion for writers, by writers.

## Support

For issues and questions, please create an issue in the repository.

---

**Happy Writing! 📚✨**
