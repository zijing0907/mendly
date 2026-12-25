document.addEventListener('DOMContentLoaded', () => {
  // ----------------------------------------------------------------------
  // 1. MOVING A REQUEST ON
  // ----------------------------------------------------------------------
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

  // ----------------------------------------------------------------------
  // 2. A PHOTO, LARGE
  // ----------------------------------------------------------------------
  // One <dialog> for the whole page. The browser keeps the keyboard inside
  // it, closes it with Escape and then goes back to the photo that opened it.
  const viewer = document.querySelector('.photo-viewer');

  if (!viewer) return; // no request on this page has photos

  const frame = viewer.querySelector('.viewer-photo');
  const title = viewer.querySelector('#viewer-title');
  const count = viewer.querySelector('.viewer-count');
  const previousButton = viewer.querySelector('.viewer-previous');
  const nextButton = viewer.querySelector('.viewer-next');
  const closeButton = viewer.querySelector('.viewer-close');

  let photos = []; // the small photos of the request that is open
  let current = 0;

  function showPhoto(index) {
    current = (index + photos.length) % photos.length; // after the last, the first

    frame.replaceChildren(photos[current].cloneNode());
    count.textContent = `Photo ${current + 1} of ${photos.length}`;
  }

  document.querySelectorAll('.request-photos').forEach((list) => {
    const listPhotos = [...list.querySelectorAll('img')];

    listPhotos.forEach((photo, index) => {
      photo.closest('button').addEventListener('click', () => {
        photos = listPhotos;
        title.textContent = list
          .closest('.request-card')
          .querySelector('h2').textContent;
        previousButton.hidden = photos.length < 2;
        nextButton.hidden = photos.length < 2;

        showPhoto(index);
        viewer.showModal();
        closeButton.focus();
      });
    });
  });

  previousButton.addEventListener('click', () => showPhoto(current - 1));
  nextButton.addEventListener('click', () => showPhoto(current + 1));
  closeButton.addEventListener('click', () => viewer.close());

  viewer.addEventListener('keydown', (event) => {
    if (photos.length < 2) return;
    if (event.key === 'ArrowLeft') showPhoto(current - 1);
    if (event.key === 'ArrowRight') showPhoto(current + 1);
  });

  // The dark part beside the photo closes it too, like the one beside the menu
  frame.addEventListener('click', (event) => {
    if (event.target === frame) viewer.close();
  });
});
