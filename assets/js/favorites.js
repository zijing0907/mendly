/* ==========================================================================
   THE HEART OF A SERVICE (favorites.js), on its card and on Service Details. After tools.js.
   Clicks are caught on the whole page, so cards that Browse Services adds later work too.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const HEARTS = '.wishlist-heart, .favorite-btn';
  const heartsOf = (id) =>
    [...document.querySelectorAll(HEARTS)].filter(
      (heart) => heart.dataset.serviceId === id
    );
  const isSavedNow = (heart) => heart?.getAttribute('aria-pressed') === 'true';
  const isGuest = !document.getElementById('avatarBtn');
  const busy = new Set(); // whose heart is on its way

  document.addEventListener('click', ({ target }) => {
    const heart = target.closest(HEARTS);
    if (!heart?.dataset.serviceId) return;
    save(heart.dataset.serviceId, !isSavedNow(heart), heart.dataset.login);
  });

  // The heart changes at once, and back again if that didn't work. It asks for what should be
  // true afterwards, so another try does no harm.
  async function save(id, isSaved, login, isUndo = false) {
    if (busy.has(id)) return;
    busy.add(id);
    if (!isGuest) {
      paint(id, isSaved);
      if (isSaved) heartsOf(id).forEach(beat); // tools.js
    }
    const answer = await ask(
      'api/toggle-favorite.php',
      { service_id: id, save: Number(isSaved), ...(isUndo && { undo: 1 }) },
      true
    );
    busy.delete(id);

    if (answer.status === 401) {
      paint(id, !isSaved);
      window.location.href = login ?? 'pages/login.php';
    } else if (answer.error) {
      paint(id, !isSaved);
      tellNotSaved('this service', isSaved, answer, () =>
        save(id, isSaved, login, isUndo)
      );
    } else {
      paint(id, Boolean(answer.favorited));
      const undo = () => {
        heartsOf(id)[0]?.focus({ preventScroll: true }); // the button goes
        save(id, !isSaved, login, true);
      };
      say(
        answer.favorited ? 'Saved' : 'Removed from Saved',
        true,
        isUndo ? null : { words: 'Undo', act: undo }
      );
    }
  }

  // The heart fills in (service-card.css, service-details.css). Service Details has two of
  // them, and the one on the page also changes its word.
  function paint(id, isSaved) {
    heartsOf(id).forEach((heart) => {
      heart.classList.toggle('active', isSaved);
      heart.setAttribute('aria-pressed', String(isSaved));
      const word = heart.querySelector('.favorite-text');
      if (word) word.textContent = isSaved ? 'Saved' : 'Save';
      else {
        const label = isSaved ? 'Remove from Saved' : 'Save';
        heart.setAttribute('aria-label', label);
      }
    });
  }

  // A page that the browser has kept shows its hearts as they were. Somebody may have taken one
  // out on Saved meanwhile. (Browse Services looks after its own list.)
  window.addEventListener('pageshow', async ({ persisted }) => {
    if (!persisted || document.getElementById('browseFound')) return;
    const now = await partAfresh('body', true);
    now
      ?.querySelectorAll(HEARTS)
      .forEach((heart) => paint(heart.dataset.serviceId, isSavedNow(heart)));
  });
});
