// The heart on a service card, and "Save to Favorites" on Service Details. Clicks are
// caught on the whole page, so cards that Browse Services adds later work too. That page
// also says what happened, with a way back (#favoriteToast).
document.addEventListener('DOMContentLoaded', () => {
  const toast = document.getElementById('favoriteToast');
  const SHOWN = 6000; // ms, and longer while somebody points at it
  let timer;

  document.addEventListener('click', (e) => {
    const button = e.target.closest('.wishlist-heart, .favorite-btn');

    if (button?.dataset.serviceId) {
      toggle(button.dataset.serviceId, button);
    }
  });

  async function toggle(serviceId, button, isUndo = false) {
    const hadFocus = document.activeElement === button;

    if (button) {
      button.disabled = true;
    }

    try {
      const response = await fetch('api/toggle-favorite.php', {
        method: 'POST',
        headers: csrfHeaders({
          'Content-Type': 'application/x-www-form-urlencoded',
        }),
        body: 'service_id=' + encodeURIComponent(serviceId),
      });

      if (response.status === 401) {
        window.location.href = 'pages/login.php';
        return;
      }

      if (!response.ok) {
        throw new Error('Failed to update favorite.');
      }

      const isFavorited = Boolean((await response.json()).favorited);

      showState(button, isFavorited);
      say(
        isFavorited ? 'Saved to favourites' : 'Removed from favourites',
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

  // The heart fills in (service-card.css, service-details.css) and the Service Details
  // button also changes its words
  function showState(button, isFavorited) {
    if (!button) {
      return;
    }

    button.classList.toggle('active', isFavorited);
    button.setAttribute('aria-pressed', isFavorited ? 'true' : 'false');
    button.setAttribute('aria-label', isFavorited ? 'Remove from favorites' : 'Save to favorites');

    const words = button.querySelector('.favorite-text');

    if (words) {
      words.textContent = isFavorited ? 'Saved to Favorites' : 'Save to Favorites';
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
        const heart = document.querySelector(`.wishlist-heart[data-service-id="${serviceId}"]`);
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
});
