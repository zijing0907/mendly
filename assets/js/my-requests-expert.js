/* ==========================================================================
   REPAIR REQUESTS OF AN EXPERT (my-requests-expert.js)
   The page works without it: the tabs, the search and the order then load it anew, and all
   details are open. With it the list changes in place. What is in it, and in which order, is
   always up to the server (includes/expert-requests.php).
   1. What is chosen   2. The list afresh   3. The details and photos of a request
   4. A quote, the next step and a no   5. Where the page starts
   After tools.js, sheet.js, lightbox.js, request-dialogs.js and quote-editor.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const list = get('requestList');
  const title = get('requestsTitle');
  const isPhone = window.matchMedia('(max-width: 640px)'); // as in my-requests-expert.css

  // ----------------------------------------------------------------------
  // 1. WHAT IS CHOSEN: a tab, a search and an order
  // ----------------------------------------------------------------------
  const field = get('searchWords');
  const clear = get('clearSearch');
  const opener = get('openSearch'); // on a phone
  const order = get('requestOrder');
  const tabs = [...document.querySelectorAll('.request-tabs a')];
  const isSearching = () => opener.getAttribute('aria-expanded') === 'true';
  // From My services: the open requests of one service, instead of a tab
  const only = get('onlyService');
  const chosenTab = () =>
    tabs.find((tab) => tab.hasAttribute('aria-current'))?.dataset.tab;

  function addressOf(tab) {
    const address = new URL('pages/my-requests-expert.php', document.baseURI);
    const search = field.value.trim();
    // On a phone the search stands in the place of the tabs, so it looks for all requests
    const isForAll = tab === 'all' || (search && isPhone.matches);
    if (!tab) {
      address.searchParams.set('service', only.dataset.service);
      address.searchParams.set('status', 'open');
    } else if (!isForAll) address.searchParams.set('tab', tab);
    if (search) address.searchParams.set('search', search);
    if (order.value !== 'action') {
      address.searchParams.set('sort', order.value);
    }
    return address.href;
  }

  // The address keeps what is chosen, and this entry of the history whose details are open, so
  // a reload and "Back" show the same
  function keep() {
    const open = rows()
      .filter(isOpen)
      .map((row) => row.id);
    history.replaceState({ open }, '', addressOf(chosenTab()));
  }

  let pause;
  function showChosen() {
    clearTimeout(pause);
    showClear();
    tabs.forEach((tab) => (tab.href = addressOf(tab.dataset.tab)));
    keep();
    isToSort = true;
    refresh();
  }

  function chooseTab(name) {
    tabs.forEach((tab) => {
      if (tab.dataset.tab === name) tab.setAttribute('aria-current', 'true');
      else tab.removeAttribute('aria-current');
    });
    only?.remove();
    showChosen();
  }

  only?.querySelector('a').addEventListener('click', (event) => {
    if (!isPlainClick(event)) return;
    event.preventDefault();
    chooseTab('all');
    title.focus({ preventScroll: true }); // the link is gone
  });

  tabs.forEach((tab) =>
    tab.addEventListener('click', (event) => {
      if (!isPlainClick(event)) return;
      event.preventDefault();
      chooseTab(tab.dataset.tab);
    })
  );

  order.addEventListener('change', () => {
    order.parentElement.querySelector('span').textContent =
      order.selectedOptions[0].text;
    showChosen();
  });

  // The list follows as soon as somebody pauses
  field.addEventListener('input', () => {
    showClear();
    clearTimeout(pause);
    pause = setTimeout(showChosen, 250);
  });

  get('requestSearch').addEventListener('submit', (event) => {
    event.preventDefault();
    showChosen();
    if (matchMedia('(pointer: coarse)').matches) field.blur(); // the keyboard goes
  });

  // On a phone the X also closes the search
  const showClear = () =>
    (clear.hidden = !field.value && !(isPhone.matches && isSearching()));
  isPhone.addEventListener('change', showClear);

  function endSearch() {
    const hadWords = field.value.trim() !== '';
    field.value = '';
    opener.setAttribute('aria-expanded', 'false');
    (isPhone.matches ? opener : field).focus();
    if (hadWords) showChosen();
    else showClear();
  }
  clear.addEventListener('click', endSearch);

  opener.addEventListener('click', () => {
    opener.setAttribute('aria-expanded', 'true');
    showClear();
    field.focus();
  });
  field.addEventListener('keydown', ({ key }) => {
    if (key === 'Escape') endSearch();
  });

  // ----------------------------------------------------------------------
  // 2. THE LIST AFRESH
  // ----------------------------------------------------------------------
  // Rows that haven't changed stay as they are: with their details open, and the keyboard on
  // their button
  const rows = () => [...list.querySelectorAll('.request-row')];
  const settleRows = (box, fresh) =>
    settle(
      box,
      fresh.map((row) => ({
        key: row.id,
        state: row.outerHTML,
        build: () => row,
      }))
    );
  const firstBox = list.querySelector('.request-rows');
  if (firstBox) settleRows(firstBox, rows());

  // A step can change where a request belongs. It stays where it is all the same, in front of
  // the eyes, and a new one comes to its place. All are sorted again with the next choice above
  // the list, or the next visit.
  let isToSort = false;

  function inPlace(fresh) {
    const places = new Map(rows().map((row, i) => [row.id, i]));
    const sorted = fresh
      .filter((row) => places.has(row.id))
      .sort((a, b) => places.get(a.id) - places.get(b.id));
    for (let i = fresh.length - 1; i >= 0; i--) {
      if (places.has(fresh[i].id)) continue;
      const next = sorted.indexOf(fresh[i + 1]); // the one below it is there already
      sorted.splice(next < 0 ? sorted.length : next, 0, fresh[i]);
    }
    return sorted;
  }

  // Takes the list from the page as the server shows it now. isQuiet: nobody waits for it, so
  // nothing is said if it doesn't come. Returns whether it is there.
  const loadError = get('loadError');
  let fetches = 0;

  async function refresh(isQuiet = false) {
    const turn = ++fetches;
    if (!isQuiet) list.setAttribute('aria-busy', 'true');
    const fresh = await partAfresh('#requestList');
    if (turn !== fetches) return false; // there is a later one

    const isAwaited = list.hasAttribute('aria-busy');
    list.removeAttribute('aria-busy');
    if (!fresh) {
      if (isAwaited) list.hidden = !(loadError.hidden = false);
      return false;
    }
    loadError.hidden = true;
    list.hidden = false;

    const focused = list.contains(document.activeElement);
    if (focused) {
      used = document.activeElement.closest('.request-row')?.id ?? null;
    }
    const open = history.state?.open ?? [];
    const box = list.querySelector('.request-rows');
    const freshBox = fresh.querySelector('.request-rows');
    if (box && freshBox) {
      const all = [...freshBox.children];
      settleRows(box, isToSort ? all : inPlace(all));
    } else {
      const its = freshBox ? [...freshBox.children] : [];
      list.replaceChildren(...fresh.childNodes);
      if (freshBox) settleRows(freshBox, its);
    }
    isToSort = false;
    open.forEach((id) => get(id) && setOpen(get(id), true));
    keep();
    if (isAwaited) get('requestCount').textContent = fresh.dataset.words;
    if (focused || isAwaited) goOn();
    return true;
  }

  loadError.querySelector('.btn').addEventListener('click', (event) => {
    event.preventDefault();
    refresh().then(
      (isThere) => isThere && title.focus({ preventScroll: true })
    );
  });

  // Nothing has the keyboard, or only a button of a dialog that is closed (Firefox, Safari)
  function isFree() {
    const place = document.activeElement;
    return place === document.body || place.matches('dialog:not([open]) *');
  }

  // It goes on at the request it was at, or at the heading if that isn't shown any more
  let used; // the id of that request
  function goOn() {
    if (!used || !isFree()) return;
    const buttons = get(used)?.querySelectorAll('.row-cta, .row-toggle') ?? [];
    const next = [...buttons].find((button) => button.offsetParent);
    (next ?? title).focus({ preventScroll: true });
  }
  document.addEventListener(
    'close',
    () => document.querySelector('dialog[open]') || goOn(),
    true
  );

  // What a customer does shows here by itself, but not while a dialog is open
  const refreshQuietly = async () =>
    !document.querySelector('dialog[open]') && refresh(true);
  whenSomethingIsNew(refreshQuietly);
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) refreshQuietly();
  });

  // ----------------------------------------------------------------------
  // 3. THE DETAILS AND PHOTOS OF A REQUEST
  // ----------------------------------------------------------------------
  const toggleOf = (row) => row.querySelector('.row-toggle');
  const isOpen = (row) =>
    toggleOf(row).getAttribute('aria-expanded') === 'true';

  function setOpen(row, shallOpen) {
    const toggle = toggleOf(row);
    toggle.setAttribute('aria-expanded', String(shallOpen));
    toggle.firstElementChild.textContent = shallOpen
      ? 'Hide details'
      : 'Details';
  }

  const large = new WeakMap(); // how to open the photos of a request in full screen

  function showPhoto(row, photo) {
    if (!large.has(row)) {
      large.set(row, fullScreen(row.querySelector('.lightbox'))); // lightbox.js
    }
    large.get(row)([...row.querySelectorAll('.card-photos a')].indexOf(photo));
  }

  list.addEventListener('click', (event) => {
    const { target } = event;
    const row = target.closest('.request-row');
    const photo = target.closest('.card-photos a');
    const button = target.closest('[data-act]');

    if (target.closest('.row-toggle')) {
      setOpen(row, !isOpen(row));
      keep();
    } else if (photo && isPlainClick(event)) {
      event.preventDefault();
      showPhoto(row, photo);
    } else if (button) {
      button.focus({ preventScroll: true }); // Safari doesn't do so, and it gets it back later
      act(row, button.dataset.act);
    } else if (target.closest('[data-clear]')) {
      event.preventDefault();
      endSearch();
    } else if (target.closest('[data-go]')) {
      event.preventDefault();
      const { go } = target.closest('[data-go]').dataset;
      chooseTab(go);
      tabs.find((tab) => tab.dataset.tab === go).focus();
    }
  });

  // ----------------------------------------------------------------------
  // 4. A QUOTE, THE NEXT STEP AND A NO
  // ----------------------------------------------------------------------
  // The dialogs are the same as on Messages. Each row has what they show.
  const aboutOf = (row) => JSON.parse(row.dataset.about);

  async function fresh({ request }) {
    await refresh();
    const row = get(`request-${request.id}`);
    return row ? aboutOf(row) : null;
  }

  const dialogs = requestDialogs({ fresh });
  const editor = quoteEditor({ fresh, refuse: dialogs.refuse });

  function act(row, name) {
    const about = aboutOf(row);
    const { quotation, arrangement } = about.request;
    used = row.id;
    if (name === 'quote') editor.open(about);
    else if (name === 'step') dialogs.takeStep(about);
    else if (name === 'send') dialogs.send(about);
    else if (name === 'refuse') dialogs.refuse(about);
    else if (name === 'view') dialogs.showQuote(about, quotation);
    else if (name === 'plan') dialogs.showPlan(about, arrangement);
    else if (name === 'collect') dialogs.collect(about);
    else {
      // The button that leads to the details is gone once they are open
      setOpen(row, true);
      keep();
      toggleOf(row).focus({ preventScroll: true });
    }
  }

  // ----------------------------------------------------------------------
  // 5. WHERE THE PAGE STARTS
  // ----------------------------------------------------------------------
  // A link to one request (?request=12#request-12) leads to its details, and with quote=1 to its
  // quote. A reload or "Back" shows the page as it was.
  history.state?.open?.forEach((id) => get(id) && setOpen(get(id), true));
  const linked = new URLSearchParams(window.location.search);
  const target = get(`request-${linked.get('request')}`);
  let isInUse = false; // nobody who has begun to read is moved

  const arrive = () =>
    isInUse || target?.scrollIntoView({ behavior: 'instant' });

  ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach((type) =>
    window.addEventListener(type, () => (isInUse = true), {
      once: true,
      passive: true,
    })
  );
  document.fonts.ready.then(arrive); // the lines may have changed

  if (linked.has('quote') && target?.querySelector('[data-act="quote"]')) {
    arrive();
    act(target, 'quote');
  }

  // By now the browser has gone where it wants to. The address doesn't name the request any
  // more, because a reload would lead back to it.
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
