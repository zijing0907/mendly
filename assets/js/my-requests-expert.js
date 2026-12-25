document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.request-card').forEach((card) => {
    const select = card.querySelector('.status-select');
    const button = card.querySelector('.confirm-status-btn');
    const badge = card.querySelector('.status-badge');
    const error = card.querySelector('.field-error');

    if (!select || !button) return; // already Completed/Cancelled, nothing left to choose

    select.addEventListener('change', () => {
      button.disabled = select.value === '';
      error.textContent = '';
    });

    button.addEventListener('click', async () => {
      const newStatus = select.value;
      if (!newStatus) return;

      // A cancelled request can't be opened again, and the customer gets a
      // message about it, so ask first (the same words as on My Requests)
      if (
        newStatus === 'Cancelled' &&
        !confirm('Cancel this repair request?')
      ) {
        return;
      }

      const originalLabel = button.textContent;
      button.disabled = true;
      button.textContent = 'Updating…';
      error.textContent = '';

      try {
        const res = await fetch('api/update-request-status.php', {
          method: 'POST',
          headers: csrfHeaders({
            'Content-Type': 'application/x-www-form-urlencoded',
          }),
          body: new URLSearchParams({
            request_id: card.dataset.requestId,
            status: newStatus,
          }),
        });
        const data = await res.json().catch(() => ({}));

        if (!res.ok || !data.success) {
          throw new Error(data.error || 'Failed to update status.');
        }

        // Reflect the new status on the card immediately, and reload so
        // the available next steps regenerate server-side.
        badge.textContent = data.status;
        badge.className =
          'status-badge status-' +
          data.status.toLowerCase().replace(/\s+/g, '-');

        window.location.reload();
      } catch (err) {
        error.textContent =
          err.message || 'Something went wrong updating the status.';
        button.disabled = false;
        button.textContent = originalLabel;
      }
    });
  });
});
