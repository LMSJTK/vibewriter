/**
 * VibeWriter Plot Threads JavaScript
 * Handles plot thread creation, viewing, and AI chat integration
 */

// Show new thread modal
function showNewThreadModal() {
    document.getElementById('newThreadModal').style.display = 'flex';
    setTimeout(() => {
        document.getElementById('threadTitle').focus();
    }, 100);
}

// Close new thread modal
function closeNewThreadModal() {
    document.getElementById('newThreadModal').style.display = 'none';
    document.getElementById('newThreadForm').reset();
}

// Create new thread
async function createThread(event) {
    event.preventDefault();

    const data = {
        book_id: bookId,
        title: document.getElementById('threadTitle').value,
        description: document.getElementById('threadDescription').value,
        thread_type: document.getElementById('threadType').value,
        status: document.getElementById('threadStatus').value,
        color: document.getElementById('threadColor').value
    };

    try {
        const response = await fetch('api/create_plot_thread.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();

        if (result.success) {
            // Reload page to show new thread
            window.location.reload();
        } else {
            alert('Failed to create plot thread: ' + result.message);
        }
    } catch (error) {
        console.error('Create plot thread failed:', error);
        alert('Failed to create plot thread');
    }
}

// View thread details
function viewThread(threadId) {
    window.location.href = `plot_thread_detail.php?id=${bookId}&thread=${threadId}`;
}

// Mark thread as resolved
async function markThreadResolved(threadId) {
    try {
        const response = await fetch('api/update_plot_thread.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                book_id: bookId,
                thread_id: threadId,
                status: 'resolved'
            })
        });

        const result = await response.json();

        if (result.success) {
            // Reload page to show updated status
            window.location.reload();
        } else {
            alert('Failed to mark thread as resolved: ' + result.message);
        }
    } catch (error) {
        console.error('Update thread failed:', error);
        alert('Failed to update thread status');
    }
}

// Mark thread as open
async function markThreadOpen(threadId) {
    try {
        const response = await fetch('api/update_plot_thread.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                book_id: bookId,
                thread_id: threadId,
                status: 'open'
            })
        });

        const result = await response.json();

        if (result.success) {
            // Reload page to show updated status
            window.location.reload();
        } else {
            alert('Failed to mark thread as open: ' + result.message);
        }
    } catch (error) {
        console.error('Update thread failed:', error);
        alert('Failed to update thread status');
    }
}
