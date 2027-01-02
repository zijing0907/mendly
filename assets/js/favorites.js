// The heart on a service card, and "Save" on Service Details. Clicks are caught on the whole
// page, so cards that Browse Services adds later work too. These two pages also say what
// happened, with a way back (#favoriteToast).
document.addEventListener('DOMContentLoaded', () => {
  const toast = document.getElementById('favoriteToast');
  const SHOWN = 6000; // ms, and longer while somebody points at it
  const HEARTS = '.wishlist-heart, .favorite-btn';
  const heartsOf = (id) =>
    [...document.querySelectorAll(HEARTS)].filter((h) => h.dataset.serviceId === id);
  let timer;

  document.addEventListener('click', (e) => {
    const button = e.target.closest(HEARTS);

    if (button?.dataset.serviceId) {
      toggle(button.dataset.serviceId, button);
    }
  });

  // It asks for what should be true afterwards, so another try does no harm
  async function toggle(serviceId, button, isUndo = false) {
    const hadFocus = document.activeElement === button;
    const isWanted = button?.getAttribute('aria-pressed') !== 'true';

    if (button) {
      button.disabled = true;
    }

    try {
      const response = await fetch('api/toggle-favorite.php', {
        method: 'POST',
        headers: csrfHeaders({
          'Content-Type': 'application/x-www-form-urlencoded',
        }),
        body: new URLSearchParams({
          service_id: serviceId,
          save: isWanted ? 1 : 0,
          ...(isUndo && { undo: 1 }),
        }),
      });

      if (response.status === 401) {
        window.location.href = button?.dataset.login ?? 'pages/login.php';
        return;
      }

      if (!response.ok) {
        throw new Error('Failed to update favorite.');
      }

      const isFavorited = Boolean((await response.json()).favorited);

      heartsOf(serviceId).forEach((heart) => showState(heart, isFavorited));
      say(
        isFavorited ? 'Saved' : 'Removed from Saved',
        isUndo ? null : serviceId
      );
    } catch (error) {
      console.error('Favorite error:', error);
      say('That didn’t work. Please try again.');
    } finally {
      if (button) {
        button.disabled = false;
      }

      if (hadFocus) {
        button.focus({ preventScroll: true }); // a disabled button loses it
      }
    }
  }

  // The heart fills in (service-card.css, service-details.css). Service Details has two of
  // them, and the one on the page also changes its word.
  function showState(button, isFavorited) {
    button.classList.toggle('active', isFavorited);
    button.setAttribute('aria-pressed', isFavorited ? 'true' : 'false');

    const word = button.querySelector('.favorite-text');

    if (word) {
      word.textContent = isFavorited ? 'Saved' : 'Save';
    } else {
      button.setAttribute(
        'aria-label',
        isFavorited ? 'Remove from Saved' : 'Save'
      );
    }
  }

  // What happened, with "Undo" for this service
  function say(text, serviceId = null) {
    if (!toast) {
      return;
    }

    const box = document.createElement('div');
    box.className = serviceId ? 'toast toast-done' : 'toast';
    box.append(Object.assign(document.createElement('p'), { textContent: text }));

    if (serviceId) {
      const undo = Object.assign(document.createElement('button'), {
        type: 'button',
        textContent: 'Undo',
      });
      undo.addEventListener('click', () => {
        const heart = heartsOf(serviceId)[0];
        heart?.focus({ preventScroll: true }); // the button goes
        toggle(serviceId, heart, true);
      });
      box.append(undo);
    }

    toast.replaceChildren(box);
    leave();
  }

  function leave() {
    clearTimeout(timer);
    timer = setTimeout(() => toast.replaceChildren(), SHOWN);
  }

  // It stays while it is being used
  ['pointerenter', 'focusin'].forEach((type) =>
    toast?.addEventListener(type, () => clearTimeout(timer))
  );
  ['pointerleave', 'focusout'].forEach((type) => toast?.addEventListener(type, leave));

  // A page that the browser has kept shows its hearts as they were. Somebody may have taken one
  // out on Saved meanwhile. (Browse Services looks after its own list.)
  window.addEventListener('pageshow', async ({ persisted }) => {
    if (!persisted || document.getElementById('browseFound')) return;
    try {
      const response = await fetch(window.location.href, { cache: 'no-store' });
      const now = new DOMParser().parseFromString(
        await response.text(),
        'text/html'
      );
      now.querySelectorAll(HEARTS).forEach((heart) => {
        const isFavorited = heart.getAttribute('aria-pressed') === 'true';
        heartsOf(heart.dataset.serviceId).forEach((old) =>
          showState(old, isFavorited)
        );
      });
    } catch {
      // No connection: they stay as they are
    }
  });
});
