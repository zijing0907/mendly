/* ==========================================================================
   REPAIR REQUESTS OF AN EXPERT (my-requests-expert.js)
   1. The list afresh   2. Moving a request on   3. A photo, large
   Quotes are written beside the conversation with the customer (quote-editor.js).
   After tools.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const requests = document.querySelector('.requests');

  // ----------------------------------------------------------------------
  // 1. THE LIST AFRESH
  // ----------------------------------------------------------------------
  // Takes the requests from the page as the server shows it now. The keyboard stays at the
  // same request.
  async function refresh() {
    const fresh = await partAfresh('.requests');
    if (!fresh) return false;
    const { id } = document.activeElement.closest('.request-card') ?? {};
    requests.replaceChildren(...fresh.childNodes);
    if (id) {
      const card = document.getElementById(id);
      card?.querySelector('select, a').focus({ preventScroll: true });
    }
    return true;
  }

  // What a customer does shows here by itself, but not while somebody chooses a status or
  // looks at a photo
  whenSomethingIsNew(async () => {
    const isInUse =
      document.querySelector('dialog[open]') ||
      [...requests.querySelectorAll('select')].some(({ value }) => value);
    return !isInUse && refresh();
  });

  // ----------------------------------------------------------------------
  // 2. MOVING A REQUEST ON
  // ----------------------------------------------------------------------
  const errorOf = (card) => card.querySelector('.request-update .field-error');

  requests.addEventListener('change', ({ target }) => {
    if (!target.matches('.status-select')) return;
    const card = target.closest('.request-card');
    card.querySelector('.confirm-status-btn').disabled = target.value === '';
    errorOf(card).textContent = '';
  });

  requests.addEventListener('click', async ({ target }) => {
    const button = target.closest('.confirm-status-btn');
    if (!button) return;
    const card = button.closest('.request-card');
    const status = card.querySelector('.status-select').value;

    // A cancelled request can't be opened again, and the customer gets a
    // message about it, so ask first (the same words as on My requests)
    if (status === 'Cancelled' && !confirm('Cancel this repair request?')) {
      return;
    }

    const words = button.textContent;
    button.disabled = true;
    button.textContent = 'Updating…';
    errorOf(card).textContent = '';
    const { success, error } = await ask('api/update-request-status.php', {
      request_id: card.dataset.requestId,
      status,
    });
    // The ticket then says what happened, and what can come next
    if (success && (await refresh())) return;
    if (success) window.location.reload();
    errorOf(card).textContent = error ?? '';
    button.disabled = false;
    button.textContent = words;
  });

  // ----------------------------------------------------------------------
  // 3. A PHOTO, LARGE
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

  requests.addEventListener('click', ({ target }) => {
    const button = target.closest('.photo-button');
    if (!button) return;
    const card = button.closest('.request-card');
    photos = [...card.querySelectorAll('.request-photos img')];
    title.textContent = card.querySelector('h2').textContent;
    previousButton.hidden = photos.length < 2;
    nextButton.hidden = photos.length < 2;

    showPhoto(photos.indexOf(button.querySelector('img')));
    viewer.showModal();
    closeButton.focus();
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
