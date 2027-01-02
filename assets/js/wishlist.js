/* ==========================================================================
   SAVED (wishlist.js), after tools.js
   1. Taking one out, and putting it back   2. What has changed elsewhere
   3. The place on the page
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const page = document.getElementById('saved');
  if (!page) return; // the list didn't load
  const list = page.querySelector('.saved-list');
  const none = page.querySelector('.work-note');
  const { what } = page.dataset; // 'service' or 'expert'

  // ----------------------------------------------------------------------
  // 1. TAKING ONE OUT, AND PUTTING IT BACK
  // ----------------------------------------------------------------------
  const busy = new Set(); // what is on its way to the server
  let steps = 0;

  // The numbers in the tab, and the note as soon as there is nothing
  function count() {
    const number = list.children.length;
    page.querySelector(`[data-count="${what}s"]`).textContent = number;
    list.hidden = !number;
    none.hidden = Boolean(number);
    page.querySelector('.saved-more').hidden = !number;
  }

  // The keyboard goes on to the next heart
  function takeOut(row) {
    const next = row.nextElementSibling ?? row.previousElementSibling;
    const isHere = row.contains(document.activeElement);
    row.remove();
    count();
    if (isHere) {
      const place = next?.querySelector('.saved-heart');
      (place ?? none.querySelector('h2')).focus({ preventScroll: true });
    }
  }

  // The latest saved comes first, and of two at the same time the one with the higher number: the
  // order of the server (includes/saved.php). So a row finds its old place also when others have
  // gone or come meanwhile.
  function putBack(row) {
    const comparedTo = ({ dataset }) =>
      dataset.saved - row.dataset.saved || dataset.id - row.dataset.id;
    const old = list.querySelector(`[data-id="${row.dataset.id}"]`);
    old?.remove();
    list.insertBefore(
      row,
      [...list.children].find((other) => comparedTo(other) < 0) ?? null
    );
    count();
  }

  const send = ({ dataset: { id } }, isSaved) => {
    const undo = isSaved ? { undo: 1 } : {};
    return what === 'service'
      ? askWriting('api/toggle-favorite.php', {
          service_id: id,
          save: Number(isSaved),
          ...undo,
        })
      : askWriting('actions/favorite-expert.php', {
          [isSaved ? 'save' : 'unsave']: id,
          ...undo,
        });
  };

  // The list changes at once, and back again if that didn't work. Both say what should be true in
  // the end, so another try does no harm if only the answer was lost.
  async function change(row, isSaved) {
    const { id, name } = row.dataset;
    if (busy.has(id)) return;
    busy.add(id);
    steps++;
    const heart = row.querySelector('.saved-heart');
    const hadFocus = isSaved || document.activeElement === heart;
    if (isSaved) putBack(row);
    else takeOut(row);
    if (isSaved) {
      heart.focus({ preventScroll: true });
      beat(heart); // tools.js
    }

    const answer = await send(row, isSaved);
    busy.delete(id);
    if (!answer.error) {
      if (isSaved) say(`${name} saved`);
      else
        say(`${name} removed`, true, {
          words: 'Undo',
          act: () => change(row, true),
        });
      return;
    }

    if (isSaved) takeOut(row);
    else putBack(row);
    if (!isSaved && hadFocus) heart.focus({ preventScroll: true });
    const words = isSaved
      ? 'We couldn’t put that back'
      : 'We couldn’t remove that';
    if (answer.way) {
      say('You’ve been logged out', false, {
        words: 'Log in',
        href: 'pages/login.php',
      });
    } else if (answer.status === 404)
      say(answer.error, false); // it is gone for good
    else
      say(words, false, {
        words: 'Try again',
        act: () => change(row, isSaved),
      });
  }

  list.addEventListener('click', ({ target }) => {
    const heart = target.closest('.saved-heart');
    if (heart) change(heart.closest('.saved-item'), false);
  });

  // ----------------------------------------------------------------------
  // 2. WHAT HAS CHANGED ELSEWHERE
  // ----------------------------------------------------------------------
  // Somebody comes back to this page, or to this tab of the browser, and may have saved or removed
  // something there. If the list doesn't come, the one that is here stays.
  async function refresh() {
    const before = steps;
    const fresh = await partAfresh('#saved');
    if (!fresh || busy.size || before !== steps) return;

    const rows = [...fresh.querySelectorAll('.saved-item')];
    const print = (items) => items.map((row) => row.outerHTML).join('');
    if (print(rows) !== print([...list.children]))
      list.replaceChildren(...rows);
    page.querySelectorAll('[data-count]').forEach((number) => {
      const { count: tab } = number.dataset;
      number.textContent = fresh.querySelector(
        `[data-count="${tab}"]`
      ).textContent;
    });
    count();
  }

  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) refresh();
  });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) refresh();
  });

  // ----------------------------------------------------------------------
  // 3. THE PLACE ON THE PAGE
  // ----------------------------------------------------------------------
  // The browser's own Back finds it. This is for the link "Back to saved" on a service or a profile.
  const LAST = 'mendly-saved';
  window.addEventListener('pagehide', () => {
    try {
      const place = JSON.stringify([what, Math.round(window.scrollY)]);
      window.sessionStorage.setItem(LAST, place);
    } catch {
      // Without storage the page begins at the top
    }
  });

  const [{ type } = {}] = performance.getEntriesByType('navigation');
  const isFromThere = /\/(service-details|expert-profile)\.php/;
  if (type === 'navigate' && isFromThere.test(document.referrer)) {
    try {
      const [tab, top] = JSON.parse(window.sessionStorage.getItem(LAST));
      if (tab === what) window.scrollTo(0, top);
    } catch {
      // Nothing noted
    }
  }
});
