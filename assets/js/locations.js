/**
 * VibeWriter Locations JavaScript
 * Handles location creation, viewing, and AI chat integration
 */

// Show new location modal
function showNewLocationModal() {
    document.getElementById('newLocationModal').style.display = 'flex';
    setTimeout(() => {
        document.getElementById('locationName').focus();
    }, 100);
}

// Close new location modal
function closeNewLocationModal() {
    document.getElementById('newLocationModal').style.display = 'none';
    document.getElementById('newLocationForm').reset();
}

// Create new location
async function createLocation(event) {
    event.preventDefault();

    const data = {
        book_id: bookId,
        name: document.getElementById('locationName').value,
        description: document.getElementById('locationDescription').value,
        atmosphere: document.getElementById('locationAtmosphere').value,
        significance: document.getElementById('locationSignificance').value,
        notes: document.getElementById('locationNotes').value
    };

    try {
        const response = await fetch('api/create_location.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();

        if (result.success) {
            // Reload page to show new location
            window.location.reload();
        } else {
            alert('Failed to create location: ' + result.message);
        }
    } catch (error) {
        console.error('Create location failed:', error);
        alert('Failed to create location');
    }
}

// View location details
function viewLocation(locationId) {
    window.location.href = `location_detail.php?id=${bookId}&location=${locationId}`;
}
