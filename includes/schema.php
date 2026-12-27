<?php
/** Shared by the installer and the CLI upgrade. DDL can commit implicitly,
 * so check each column independently to support partially upgraded books. */
function installWritingSchema(PDO $pdo): void {
    $pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    $columns = [
        'characters' => [
            'speech_patterns' => 'TEXT',
            'voice_description' => 'TEXT',
            'dialogue_examples' => 'LONGTEXT',
            'ai_generated' => 'BOOLEAN DEFAULT FALSE',
            'ai_metadata' => 'JSON',
        ],
        'books' => ['last_vibe_milestone' => 'INT DEFAULT 0'],
        'book_items' => [
            'revision' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'trash_root_id' => 'INT DEFAULT NULL',
            'trashed_at' => 'DATETIME DEFAULT NULL',
        ],
        'book_outline_notes' => ['revision' => 'INT UNSIGNED NOT NULL DEFAULT 0'],
        'writing_turns' => ['applied_text' => 'MEDIUMTEXT DEFAULT NULL'],
        'snapshots' => [
            'synopsis' => 'TEXT DEFAULT NULL',
            'automatic' => 'BOOLEAN NOT NULL DEFAULT FALSE',
        ],
    ];
    foreach ($columns as $table => $definitions) {
        $existing = $pdo->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($definitions as $column => $type) {
            if (!in_array($column, $existing, true)) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $column $type");
            }
        }
    }
    foreach (['characters' => ['idx_name', 'name'], 'book_items' => ['idx_trash', 'book_id, trash_root_id']] as $table => [$index, $cols]) {
        if (!$pdo->query("SHOW INDEX FROM $table WHERE Key_name = '$index'")->fetch()) {
            $pdo->exec("CREATE INDEX $index ON $table ($cols)");
        }
    }
}
