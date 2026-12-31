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
  // 2. A QUOTATION
  // ----------------------------------------------------------------------
  // An amount as somebody types it ("45", "RM 1,250.50"), in sen, so that no cent gets lost
  // in a sum. NaN if it can't be one. The server has the last word (includes/lifecycle.php).
  function amountInSen(typed) {
    const part = typed
      .trim()
      .replace(/^RM\s*/i, '')
      .match(/^(\d{1,3}(?:,\d{3})+|\d{1,8})(?:\.(\d{1,2}))?$/);

    return part
      ? Number(part[1].replaceAll(',', '')) * 100 +
          Number((part[2] ?? '').padEnd(2, '0'))
      : NaN;
  }

  const MOST = 9999999; // sen in one part: RM 99,999.99
  const inRinggit = (sen) =>
    'RM\u00a0' +
    (sen / 100).toLocaleString('en', {
      minimumFractionDigits: sen % 100 ? 2 : 0,
      maximumFractionDigits: 2,
    });

  function setError(field, message) {
    const box = field.closest('.form-field');

    box.querySelector('.field-error').textContent = message;
    box.classList.toggle('is-wrong', message !== '');
    if (message) field.setAttribute('aria-invalid', 'true');
    else field.removeAttribute('aria-invalid');
  }

  document.querySelectorAll('.quotation-form').forEach((form) => {
    const list = form.querySelector('.quotation-items');
    const addButton = form.querySelector('.add-item');
    const total = form.querySelector('output');
    const sendButton = form.querySelector('[type="submit"]');
    const formError = form.querySelector('.quotation-error');
    const words = () => [...form.querySelectorAll('[name="description[]"]')];
    const amounts = () => [...form.querySelectorAll('[name="amount[]"]')];
    const time = form.elements.estimated_duration;
    let count = list.children.length; // for ids that aren't used yet

    function refresh() {
      const sum = amounts().reduce(
        (sen, field) => sen + (amountInSen(field.value) || 0),
        0
      );
      total.textContent = inRinggit(sum);
      addButton.hidden = list.children.length >= Number(form.dataset.parts);
      list.querySelectorAll('.remove-item').forEach((button) => {
        button.hidden = list.children.length === 1;
      });
    }

    addButton.addEventListener('click', () => {
      const row = list.lastElementChild.cloneNode(true);

      count += 1;
      ['id', 'for', 'aria-describedby'].forEach((name) => {
        row.querySelectorAll(`[${name}]`).forEach((one) => {
          const value = one.getAttribute(name).replace(/\d+$/, count);
          one.setAttribute(name, value);
        });
      });
      row.querySelectorAll('input').forEach((field) => {
        field.value = '';
        setError(field, '');
      });
      list.append(row);
      refresh();
      row.querySelector('input').focus();
    });

    list.addEventListener('click', ({ target }) => {
      const row = target.closest('.remove-item')?.closest('li');
      if (!row) return;

      const next = row.nextElementSibling ?? row.previousElementSibling;
      row.remove();
      refresh();
      next.querySelector('input').focus();
    });

    // A message goes away as soon as its field is changed (see forms.js)
    form.addEventListener('input', ({ target }) => {
      setError(target, '');
      formError.textContent = '';
      refresh();
    });

    // What is wrong, under each field. A part that is left empty isn't sent, unless it is
    // the only one.
    function check() {
      const isEmpty = (i) =>
        !words()[i].value.trim() && !amounts()[i].value.trim();
      const isNothing = words().every((field, i) => isEmpty(i));

      words().forEach((field, i) => {
        const sen = amountInSen(amounts()[i].value);
        const isLeftOut = isEmpty(i) && !(isNothing && i === 0);

        setError(
          field,
          field.value.trim() || isLeftOut ? '' : 'Please say what you’ll do.'
        );
        setError(
          amounts()[i],
          isLeftOut || (sen > 0 && sen <= MOST)
            ? ''
            : sen > MOST
              ? `Please enter up to ${inRinggit(MOST)}.`
              : 'For example 45 or 45.50'
        );
      });
      setError(
        time,
        time.value.trim() ? '' : 'Please say how long the repair takes.'
      );
      return !form.querySelector('[aria-invalid]'); // forms.js goes to the first one
    }

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      formError.textContent = '';
      if (sendButton.disabled || !check()) return;

      const label = sendButton.textContent;
      sendButton.disabled = true;
      sendButton.textContent = 'Sending…';

      try {
        const response = await fetch(form.action, {
          method: 'POST',
          headers: csrfHeaders(),
          body: new URLSearchParams(new FormData(form)),
        });
        const data = await response.json().catch(() => ({}));

        if (response.ok && data.success) {
          window.location.reload(); // the ticket says what happened
          return;
        }

        // The server names a row by its place in the form
        Object.entries(data.errors ?? {}).forEach(([name, message]) => {
          const [kind, place] = name.split('-');
          const field = { description: words, amount: amounts }[kind]?.()[
            place
          ];
          if (field) setError(field, message);
          else if (kind === 'estimated_duration') setError(time, message);
        });
        form.querySelector('[aria-invalid]')?.focus();
        formError.textContent =
          data.error || 'Something went wrong. Please try again.';
      } catch {
        formError.textContent =
          'The quotation couldn’t be sent. Please check your connection and try again.';
      }
      sendButton.disabled = false;
      sendButton.textContent = label;
    });

    refresh();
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
