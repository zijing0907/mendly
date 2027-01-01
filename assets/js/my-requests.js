/* ==========================================================================
   MY REQUESTS (my-requests.js)
   The page works without it: the tabs, the search, the order and "Cancel request" then load
   it anew, and all details are open. With it, everything happens in place:
   1. The list: tabs, search and order   2. The details and photos of a request
   3. The list afresh   4. A quote, a collection and a review   5. Cancel request
   6. Where the page starts
   After tools.js, sheet.js, lightbox.js, request-dialogs.js and review-dialogs.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const list = get('requestList');
  const cards = () => [...list.querySelectorAll('.request-card')];

  // After "Back" the browser may show the page as it was. The requests may have changed.
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) window.location.reload();
  });
  if (!get('requestSearch')) return; // no requests, or they couldn't be loaded

  // ----------------------------------------------------------------------
  // 1. THE LIST: TABS, SEARCH AND ORDER
  // ----------------------------------------------------------------------
  // The rules are those of pages/my-requests.php
  const field = get('searchWords');
  const clear = get('clearSearch');
  const opener = get('openSearch'); // on a phone
  const order = get('requestOrder');
  const tabs = [...document.querySelectorAll('.request-tabs a')];
  const chosenTab = () =>
    tabs.find((tab) => tab.hasAttribute('aria-current')).dataset.tab;
  const toggleOf = (card) => card.querySelector('.card-do [aria-expanded]');
  const isOpen = (card) =>
    toggleOf(card).getAttribute('aria-expanded') === 'true';

  function addressOf(tab, search = field.value.trim()) {
    const address = new URL('pages/my-requests.php', document.baseURI);
    if (tab !== 'all') address.searchParams.set('tab', tab);
    if (search) address.searchParams.set('search', search);
    if (order.value !== 'action') {
      address.searchParams.set('sort', order.value);
    }
    return address.href;
  }

  // The address keeps what was chosen, and this entry of the history what is open, so a
  // reload and "Back" show the same
  function keep() {
    const open = cards()
      .filter(isOpen)
      .map((card) => card.id);
    history.replaceState({ open }, '', addressOf(chosenTab()));
  }

  function showMatches() {
    const tab = chosenTab();
    const words = field.value.toLowerCase().split(/\s+/).filter(Boolean);
    let found = 0;
    let shown = 0;
    cards().forEach((card) => {
      const isFound = words.every((word) => card.dataset.words.includes(word));
      const isShown = isFound && ['all', card.dataset.tab].includes(tab);
      card.hidden = !isShown;
      found += isFound;
      shown += isShown;
    });

    // Why nothing is shown: the search, or else the tab
    const reason = shown ? '' : words.length ? 'search' : tab;
    list.querySelectorAll('[data-nothing]').forEach((note) => {
      note.hidden = note.dataset.nothing !== reason;
    });
    get('searchedFor').textContent = field.value.trim();
    list.querySelector('[data-everywhere]').hidden = !found;

    get('requestCount').textContent =
      shown === 1 ? '1 request' : `${shown} requests`;
    clear.hidden = !field.value;
    tabs.forEach((link) => (link.href = addressOf(link.dataset.tab)));
    keep();
  }

  // The number only decides between two of the same moment
  const newest = (a, b) => b.sent - a.sent || b.number - a.number;
  const ORDERS = {
    action: (a, b) => a.turn - b.turn || newest(a, b),
    newest,
    oldest: (a, b) => newest(b, a),
  };
  const sort = () =>
    list.prepend(
      ...cards().sort((a, b) => ORDERS[order.value](a.dataset, b.dataset))
    );

  function chooseTab(name) {
    tabs.forEach((tab) => {
      if (tab.dataset.tab === name) tab.setAttribute('aria-current', 'true');
      else tab.removeAttribute('aria-current');
    });
    showMatches();
  }

  tabs.forEach((tab) =>
    tab.addEventListener('click', (event) => {
      if (!isPlainClick(event)) return;
      event.preventDefault();
      chooseTab(tab.dataset.tab);
    })
  );

  order.addEventListener('change', () => {
    order.parentElement.querySelector('span').textContent =
      order.selectedOptions[0].dataset.short;
    sort();
    showMatches();
  });

  // The list follows as soon as somebody pauses
  let pause;
  field.addEventListener('input', () => {
    clear.hidden = !field.value;
    clearTimeout(pause);
    pause = setTimeout(showMatches, 200);
  });

  function search(words) {
    clearTimeout(pause);
    field.value = words;
    showMatches();
  }

  get('requestSearch').addEventListener('submit', (event) => {
    event.preventDefault();
    search(field.value);
    if (matchMedia('(pointer: coarse)').matches) field.blur(); // the keyboard goes
  });

  clear.addEventListener('click', () => {
    search('');
    field.focus();
  });

  // Closing the field ends the search, so that no request stays hidden unseen
  opener.addEventListener('click', () => {
    const isOpen = opener.getAttribute('aria-expanded') === 'false';
    opener.setAttribute('aria-expanded', String(isOpen));
    if (isOpen) field.focus();
    else if (field.value) search('');
  });

  // ----------------------------------------------------------------------
  // 2. THE DETAILS AND PHOTOS OF A REQUEST
  // ----------------------------------------------------------------------
  function setOpen(card, shallOpen) {
    const toggle = toggleOf(card);
    toggle.setAttribute('aria-expanded', String(shallOpen));
    toggle.firstElementChild.textContent = shallOpen
      ? 'Hide details'
      : toggle.dataset.closed;
  }

  // What was open before the page or the list was loaded again
  const openAgain = () =>
    history.state?.open?.forEach((id) => get(id) && setOpen(get(id), true));

  const large = new WeakMap(); // how to open the photos of a card in full screen

  list.addEventListener('click', (event) => {
    const { target } = event;
    const card = target.closest('.request-card');
    const photo = target.closest('.card-photos a');

    if (target.closest('.card-do [aria-expanded]')) {
      setOpen(card, !isOpen(card));
      keep();
    } else if (photo && isPlainClick(event)) {
      event.preventDefault();
      if (!large.has(card)) {
        large.set(card, fullScreen(card.querySelector('.lightbox')));
      }
      large.get(card)(
        [...card.querySelectorAll('.card-photos a')].indexOf(photo)
      );
    } else if (target.closest('[data-act]')) {
      act(card, target.closest('[data-act]').dataset.act);
    } else if (target.closest('[data-clear]')) {
      event.preventDefault();
      search('');
      field.focus();
    } else if (target.closest('[data-everywhere]')) {
      event.preventDefault();
      chooseTab('all');
      tabs[0].focus();
    }
  });

  // ----------------------------------------------------------------------
  // 3. THE LIST AFRESH
  // ----------------------------------------------------------------------
  // Fetches the page again and takes the requests from it. What is open stays open. isQuiet:
  // nobody waits for it, so nothing is said about it either. Returns whether it is there.
  const refreshError = get('refreshError');
  let fetches = 0;

  async function refresh(isQuiet = false) {
    const turn = ++fetches;
    if (!isQuiet) {
      list.setAttribute('aria-busy', 'true');
      refreshError.hidden = true;
    }
    const fresh = await partAfresh('#requestList');
    if (turn !== fetches) return false; // there is a later one

    list.removeAttribute('aria-busy');
    if (!fresh) {
      refreshError.hidden = isQuiet;
      return false;
    }
    refreshError.hidden = true;
    keep();
    const place = placeOf(document.activeElement);
    list.replaceChildren(...fresh.childNodes);
    openAgain();
    sort();
    showMatches();
    goOn(place);
    return true;
  }
  refreshError.querySelector('button').addEventListener('click', () => {
    refresh();
  });

  // The buttons are new ones then. The keyboard goes on at the same request, or at the top if
  // that isn't shown any more.
  const buttonsOf = (card) => [...card.querySelectorAll('a, button')];

  function placeOf(button) {
    const card = button.closest('.request-card');
    return card && [card.id, buttonsOf(card).indexOf(button)];
  }

  // Nothing has the keyboard, or only a button of a dialog that is closed (Firefox, Safari)
  function isFree() {
    const place = document.activeElement;
    return place === document.body || place.matches('dialog:not([open]) *');
  }

  function goOn(place) {
    if (!place || !isFree()) return;
    const [id, number] = place;
    const card = get(id);
    if (card && !card.hidden) {
      buttonsOf(card)[number]?.focus({ preventScroll: true });
      if (!isFree()) return;
      card.querySelector('.card-cta').focus({ preventScroll: true });
    } else {
      get('requestsTitle').focus({ preventScroll: true });
    }
  }

  // What the expert does shows here by itself, but not while a dialog is open
  whenSomethingIsNew(
    async () => !document.querySelector('dialog[open]') && refresh(true)
  );

  // ----------------------------------------------------------------------
  // 4. A QUOTE, A COLLECTION AND A REVIEW
  // ----------------------------------------------------------------------
  // The first two have the same dialogs as on Messages (request-dialogs.js). The card has what
  // they show.
  let used; // the button that opened one

  async function fresh({ request }) {
    await refresh();
    const card = get(`request-${request.id}`);
    return card && JSON.parse(card.dataset.about);
  }

  const dialogs = requestDialogs({ fresh });
  const reviews = reviewDialogs({
    fresh,
    show: ({ request }) => act(get(`request-${request.id}`), 'review'),
  });

  function act(card, name) {
    const about = JSON.parse(card.dataset.about);
    used =
      placeOf(document.activeElement) ??
      placeOf(card.querySelector('.card-cta'));
    if (name === 'quote') dialogs.showQuote(about, about.request.quotation);
    else if (name === 'collect') dialogs.collect(about);
    else if (name === 'review') reviews.open(about);
    else if (name === 'edit') reviews.write(about);
    else dialogs.showPlan(about, about.request.arrangement);
  }

  // The list may have changed behind a dialog
  document.addEventListener(
    'close',
    () => document.querySelector('dialog[open]') || goOn(used),
    true
  );

  // ----------------------------------------------------------------------
  // 5. CANCEL REQUEST
  // ----------------------------------------------------------------------
  const cancelDialog = get('cancelDialog');
  const cancelForm = get('cancelForm');
  let cancelled; // the form in the card

  list.addEventListener('submit', (event) => {
    event.preventDefault();
    cancelled = event.target;
    used = [cancelled.closest('.request-card').id, 0];
    const { item, firstName } = cancelled.dataset;
    get('cancelText').textContent =
      `We’ll tell ${firstName} that you no longer need help with “${item}”. You can’t undo this.`;
    openDialog(cancelDialog); // sheet.js
  });

  cancelForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (cancelDialog.classList.contains('is-sending')) return;
    failIn(cancelDialog, '');
    const button = cancelForm.querySelector('[type="submit"]');
    const { success, error, status } = await whileBusy(
      button,
      'Cancelling…',
      () => ask(cancelled.action, new URLSearchParams(new FormData(cancelled)))
    );
    if (!success && status !== 409) {
      failIn(cancelDialog, error);
      return;
    }
    cancelDialog.close();
    say(success ? 'Your request has been cancelled.' : error, success);
    refresh();
  });

  // ----------------------------------------------------------------------
  // 6. WHERE THE PAGE STARTS
  // ----------------------------------------------------------------------
  // A link to one request (?request=12#request-12, in the chat) leads to its card, and a reload
  // or "Back" to where the page was. The header could then lie on half of the heading: that is
  // there as a whole, or not at all. Nobody who has begun to read is moved.
  openAgain();
  const linked = new URLSearchParams(window.location.search);
  // ?review=12 opens its review as well, and with edit=1 to change it. Older links say which
  // one after the # instead (pages/review.php).
  const toReview = linked.get('review') || window.location.hash.split('-')[1];
  const target = get(
    `request-${linked.has('review') ? toReview : linked.get('request')}`
  );
  const head = document.querySelector('.requests-head');
  const header = document.querySelector('.main-header');
  let isInUse = false;

  function arrive() {
    if (isInUse) return;
    target?.scrollIntoView({ behavior: 'instant' });
    const edge = header.getBoundingClientRect().bottom;
    const { top, bottom } = head.getBoundingClientRect();
    if (top < edge && bottom > edge) {
      window.scrollTo({ top: 0, behavior: 'instant' });
    }
  }

  ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach((type) =>
    window.addEventListener(type, () => (isInUse = true), {
      once: true,
      passive: true,
    })
  );
  document.fonts.ready.then(arrive); // the lines may have changed

  if (linked.has('review') && target?.querySelector('[data-act="review"]')) {
    arrive();
    act(target, linked.has('edit') ? 'edit' : 'review');
  }

  // By now the browser has gone where it wants to. What was said once isn't said again after
  // a reload.
  window.addEventListener(
    'pageshow',
    () =>
      requestAnimationFrame(() => {
        arrive();
        keep();
      }),
    { once: true }
  );
});
