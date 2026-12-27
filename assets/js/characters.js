/**
 * VibeWriter Characters JavaScript
 * Handles character creation, viewing, and AI chat integration
 */

// Show new character modal
function showNewCharacterModal() {
    document.getElementById('newCharacterModal').style.display = 'flex';
    setTimeout(() => {
        document.getElementById('characterName').focus();
    }, 100);
}

// Close new character modal
function closeNewCharacterModal() {
    document.getElementById('newCharacterModal').style.display = 'none';
    document.getElementById('newCharacterForm').reset();
}

// Create new character
async function createCharacter(event) {
    event.preventDefault();

    const data = {
        book_id: bookId,
        name: document.getElementById('characterName').value,
        role: document.getElementById('characterRole').value,
        age: document.getElementById('characterAge').value || null,
        gender: document.getElementById('characterGender').value,
        physical_description: document.getElementById('characterPhysical').value,
        personality: document.getElementById('characterPersonality').value,
        background: document.getElementById('characterBackground').value
    };

    try {
        const response = await fetch('api/create_character.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();

        if (result.success) {
            // Reload page to show new character
            window.location.reload();
        } else {
            alert('Failed to create character: ' + result.message);
        }
    } catch (error) {
        console.error('Create character failed:', error);
        alert('Failed to create character');
    }
}

// View character details
function viewCharacter(characterId) {
    window.location.href = `character_detail.php?id=${bookId}&character=${characterId}`;
}

// Roleplay uses the character’s dedicated conversation and voice settings.
function chatWithCharacter(characterId) {
    window.location.href = `character_detail.php?id=${bookId}&character=${characterId}&chat=1`;
}
