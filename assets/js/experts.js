/* ==========================================================================
   FIND EXPERTS (experts.js)
   The search, the categories, the order, the experts and the address always say the same. A
   change asks api/experts.php for the experts and doesn't load the page again.
   1. Showing the experts   2. Search and categories   3. Order and location   4. Saving
   somebody   5. Back, forward, and the place on the page
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const search = get('expertSearch');
  const words = get('expertWords');
  const clear = get('clearWords');
  const chips = get('expertChips');
  const opener = get('openOrder');
  const found = get('expertsFound');
  const problem = get('expertsProblem');
  const status = get('expertsStatus');

  const PAUSE = 300; // ms without a new letter before somebody is looked for
  const SLOW = 250; // ms before empty cards show that they are on their way
  const inWords = (count) => `${count} ${count === 1 ? 'expert' : 'experts'}`;
  const address = () => new URLSearchParams(window.location.search);

  let state = JSON.parse(found.dataset.state); // see expertsState() in includes/experts.php
  let wanted; // what the experts on the page are for, or those on their way

  // ----------------------------------------------------------------------
  // 1. SHOWING THE EXPERTS
  // ----------------------------------------------------------------------
  let latest = 0; // the number of the last question. Earlier answers come too late.
  let slow;
  let again; // what "Try again" does

  // The present experts stay until the new ones are there. Options:
  //   push:   a new step for the Back button
  //   scroll: where the page goes, in pixels. Otherwise it stays where it is.
  async function show(query, { push = false, scroll } = {}) {
    const mine = (latest += 1);
    wanted = query;
    const loses = [found, problem].some((part) =>
      part.contains(document.activeElement)
    );
    clearTimeout(pause);
    clearTimeout(slow);
    slow = setTimeout(wait, SLOW);
    markCategory(query);

    const answer = await ask(`api/experts.php?${query}`); // tools.js
    if (mine !== latest) return;
    clearTimeout(slow);
    if (answer.error) {
      again = () => show(query, { push, scroll });
      found.hidden = true;
      problem.hidden = false;
      opener.hidden = true;
      if (loses) get('tryAgain').focus();
      return;
    }

    if (push && answer.url !== state.url) {
      keepScroll(); // of the step that is left
      window.history.pushState(null, '', answer.url);
    } else {
      window.history.replaceState(window.history.state, '', answer.url);
    }
    wanted = address();
    state = answer;
    found.innerHTML = answer.html;
    found.hidden = false;
    problem.hidden = true;
    setControls();

    const title = found.querySelector('.experts-note h2');
    status.textContent = title?.textContent ?? inWords(answer.count);
    if (loses) {
      (title ?? chips.querySelector('[aria-current]')).focus({
        preventScroll: true,
      });
    }
    if (scroll !== undefined) window.scrollTo(0, scroll);
    keepScroll();
  }

  // As many empty cards as there were experts, so that the page doesn't jump
  function wait() {
    const part = (name) => make('p', { class: name });
    const card = () =>
      make(
        'li',
        { class: 'expert' },
        make('i', { class: 'expert-photo' }),
        make('h2'),
        ['expert-who', 'expert-years', 'expert-rating'].map(part)
      );
    const count = Math.min(state.count || state.all || 3, 9);
    found.replaceChildren(
      make(
        'ul',
        { class: 'experts is-waiting', 'aria-hidden': 'true' },
        Array.from({ length: count }, card)
      )
    );
    found.hidden = false;
    problem.hidden = true;
  }

  function setControls() {
    get('everybody').textContent = state.all;
    chips.hidden = !state.all;
    opener.hidden = !state.count;
    opener.firstElementChild.textContent = state.order;
    clear.hidden = !words.value;
    document
      .querySelectorAll('[name="list"]')
      .forEach((field) => (field.value = state.back));
    markCategory(wanted, true);
  }

  // The chosen one is always in view. Its link is for a new tab of the browser.
  function markCategory(query, isThere = false) {
    const chosen = query.get('category') ?? '';
    chips.querySelectorAll('a').forEach((chip) => {
      const { category } = chip.dataset;
      if (isThere) {
        const link = new URLSearchParams(query);
        if (category) link.set('category', category);
        else link.delete('category');
        chip.href = `pages/experts.php?${link}`;
      }
      if (category !== chosen) {
        chip.removeAttribute('aria-current');
      } else if (!chip.hasAttribute('aria-current')) {
        chip.setAttribute('aria-current', 'true');
        reveal(chip, 'smooth');
      }
    });
  }

  function reveal(chip, behavior) {
    const isCalm = window.matchMedia('(prefers-reduced-motion: reduce)');
    chips.scrollTo({
      left: chip.offsetLeft - (chips.clientWidth - chip.offsetWidth) / 2,
      behavior: isCalm.matches ? 'instant' : behavior,
    });
  }

  get('tryAgain').addEventListener('click', (event) => {
    if (!again || !isPlainClick(event)) return;
    event.preventDefault();
    again();
  });

  // ----------------------------------------------------------------------
  // 2. SEARCH AND CATEGORIES
  // ----------------------------------------------------------------------
  let pause; // while somebody is typing

  // What is chosen, with the words as they are in the field now
  function chosen() {
    const query = new URLSearchParams(wanted);
    const text = words.value.trim();
    if (text) query.set('search', text);
    else query.delete('search');
    return query;
  }

  function searchNow() {
    clearTimeout(pause);
    const isNew = (wanted.get('search') ?? '') !== words.value.trim();
    if (isNew || !problem.hidden) show(chosen());
  }

  words.addEventListener('input', () => {
    clear.hidden = !words.value;
    clearTimeout(pause);
    pause = setTimeout(searchNow, PAUSE);
  });
  search.addEventListener('submit', (event) => {
    event.preventDefault();
    if (window.matchMedia('(pointer: coarse)').matches) words.blur(); // the phone's keyboard goes
    searchNow();
  });
  clear.addEventListener('click', () => {
    words.value = '';
    clear.hidden = true;
    words.focus();
    searchNow();
  });

  chips.addEventListener('click', (event) => {
    const chip = event.target.closest('a');
    if (!chip || !isPlainClick(event)) return;
    event.preventDefault();
    const query = chosen();
    if (chip.dataset.category) query.set('category', chip.dataset.category);
    else query.delete('category');
    show(query, { push: true });
  });

  // "See all experts"
  found.addEventListener('click', (event) => {
    const link = event.target.closest('a[href^="pages/experts.php"]');
    if (!link || !isPlainClick(event)) return;
    event.preventDefault();
    words.value = '';
    show(new URL(link.href).searchParams, { push: true, scroll: 0 });
  });

  // ----------------------------------------------------------------------
  // 3. ORDER AND LOCATION
  // ----------------------------------------------------------------------
  const sheet = get('orderSheet');
  const form = get('orderForm');
  const place = get('place');
  const list = get('placeList');
  const hint = get('placeHint');
  const locate = get('usePosition');
  const GAP = 6; // between the button and the sheet
  const EDGE = 8; // between the sheet and the edge of the window
  const FAR = 100; // km: whoever is that far from all our places isn't in Malaysia

  // [["Kuala Lumpur", 3.14, 101.69], …], what most people look for first. They load when the
  // sheet opens for the first time.
  let places = [];
  let loading;

  const loadPlaces = () =>
    (loading ??= fetch('api/places.php')
      .then((response) => response.json())
      .then((all) => (places = all))
      .catch(() => (loading = null))); // it is tried again

  // Below its button on a wide screen, where the page can still be scrolled. On a phone it is
  // a sheet, and its place comes from the stylesheet.
  function putSheet() {
    const isSheet = getComputedStyle(sheet).position === 'fixed';
    holdPage(isSheet); // header.js
    sheet.style.inset = '';
    if (isSheet) return;
    const { left, right, bottom } = opener.getBoundingClientRect();
    const fits = right - sheet.offsetWidth >= EDGE;
    const top = bottom + GAP + window.scrollY;
    sheet.style.inset = fits
      ? `${top}px ${page.clientWidth - right}px auto auto`
      : `${top}px auto auto ${left}px`;
  }

  opener.addEventListener('click', () => {
    loadPlaces();
    form.elements.sort.value =
      wanted.get('sort') === 'rating' ? 'rating' : 'nearest';
    place.value = state.place;
    get('showExperts').textContent = `Show ${inWords(state.count)}`;
    tell('');
    closeList();
    putSheet(); // or the browser scrolls to where it would be otherwise
    openDialog(sheet); // sheet.js
    putSheet();
    opener.setAttribute('aria-expanded', 'true');
    form.querySelector(':checked').focus({ preventScroll: true });
  });
  sheet.addEventListener('close', () => {
    opener.setAttribute('aria-expanded', 'false');
    opener.focus({ preventScroll: true });
  });
  window.addEventListener('resize', () => sheet.open && putSheet());

  // Nothing changes until this. Without a place nobody can be the nearest.
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const isNearest = form.elements.sort.value === 'nearest';
    const typed = place.value.trim();
    if (typed && typed !== state.place) await loadPlaces();
    const name = typed === state.place ? typed : placeNamed(typed);
    if (isNearest && !name) {
      const mistake = places.length
        ? 'Please choose a place from the list.'
        : 'We couldn’t load the places. Please try again.';
      tell(typed ? mistake : 'Enter your city or area to see who is nearest.');
      place.focus();
      return;
    }

    const query = chosen();
    if (name) query.set('near', name);
    else if (!typed) query.delete('near');
    if (isNearest) query.delete('sort');
    else query.set('sort', 'rating');
    sheet.close();
    show(query, { push: true });
  });

  // What is wrong with the place, or only for a screen reader: which one was found
  function tell(text, isMistake = true) {
    hint.textContent = text;
    hint.classList.toggle('visually-hidden', !isMistake);
    place.setAttribute('aria-invalid', String(Boolean(text) && isMistake));
  }

  // --- The places while somebody types ---
  const plain = (text) => text.trim().toLowerCase().replace(/\s+/g, ' ');
  let marked = -1; // the one chosen with the arrow keys

  // The names that begin like that come first, then those with a word that does
  function placesLike(text) {
    const typed = plain(text);
    const names = places.map(([name]) => name);
    const begins = (name) => plain(name).startsWith(typed);
    const has = (name) => !begins(name) && plain(name).includes(` ${typed}`);
    return [...names.filter(begins), ...names.filter(has)];
  }

  // "bangsar" is enough, unless there are two places with that name
  function placeNamed(text) {
    const like = text ? placesLike(text) : [];
    const towns = like.filter(
      (name) => plain(name.split(',')[0]) === plain(text)
    );
    return (
      like.find((name) => plain(name) === plain(text)) ??
      [towns, like].find((names) => names.length === 1)?.[0]
    );
  }

  function openList() {
    const names = placesLike(place.value).slice(0, 30);
    const options = names.map((name, i) => {
      const [town, region] = name.split(', ');
      return make(
        'li',
        { id: `place${i}`, role: 'option', 'data-name': name },
        make('span', {}, town),
        region && make('small', {}, region)
      );
    });
    list.replaceChildren(...options);
    list.hidden = !options.length;
    list.scrollTop = 0;
    place.setAttribute('aria-expanded', String(!list.hidden));
    mark(-1);
    if (!list.hidden) list.scrollIntoView({ block: 'nearest' });
  }

  function closeList() {
    list.hidden = true;
    place.setAttribute('aria-expanded', 'false');
    mark(-1);
  }

  function mark(number) {
    marked = number;
    [...list.children].forEach((option, i) =>
      option.setAttribute('aria-selected', String(i === marked))
    );
    const option = list.children[marked];
    option?.scrollIntoView({ block: 'nearest' });
    if (option) place.setAttribute('aria-activedescendant', option.id);
    else place.removeAttribute('aria-activedescendant');
  }

  function take(option) {
    place.value = option.dataset.name;
    tell('');
    closeList();
  }

  // With a place in the field already, the list waits until somebody changes it
  place.addEventListener('focus', async () => {
    setTimeout(() => place.select()); // after the click has put the cursor somewhere
    await loadPlaces();
    if (!place.value && document.activeElement === place) openList();
  });
  place.addEventListener('input', () => {
    tell('');
    openList();
  });
  place.addEventListener('blur', closeList);
  place.addEventListener('keydown', (event) => {
    const count = list.children.length;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      if (list.hidden) openList();
      else if (event.key === 'ArrowDown') mark((marked + 1) % count);
      else mark((Math.max(marked, 0) - 1 + count) % count);
    } else if (event.key === 'Enter' && !list.hidden && marked >= 0) {
      event.preventDefault();
      take(list.children[marked]);
    } else if (event.key === 'Escape' && !list.hidden) {
      event.preventDefault(); // only the list goes
      closeList();
    }
  });
  // The field keeps the keyboard, so the list can't be reached with Tab either (tabindex)
  list.addEventListener('mousedown', (event) => event.preventDefault());
  list.addEventListener('click', ({ target }) => {
    const option = target.closest('li');
    if (option) take(option);
  });

  // --- Where this browser is ---
  // It asks for permission, and only after a click. The place next to it is looked for here,
  // so the position itself never leaves the browser.
  locate.addEventListener('click', async () => {
    if (locate.getAttribute('aria-disabled') === 'true') return;
    const label = locate.textContent;
    locate.setAttribute('aria-disabled', 'true');
    locate.textContent = 'Looking for you…';
    tell('');

    let mistake = 'We couldn’t find you. Please enter your city or area.';
    const [position] = await Promise.all([
      new Promise((done) => {
        if (!navigator.geolocation) done(null);
        navigator.geolocation?.getCurrentPosition(
          ({ coords }) => done(coords),
          ({ code }) => {
            if (code === 1) {
              mistake =
                'Mendly can’t see your location. Please enter your city or area.';
            }
            done(null);
          },
          { maximumAge: 600000, timeout: 15000 }
        );
      }),
      loadPlaces(),
    ]);
    locate.removeAttribute('aria-disabled');
    locate.textContent = label;
    if (!sheet.open) return;

    const nearest = position && nearestPlace(position);
    if (!nearest) return tell(mistake);
    if (nearest.away > FAR) {
      return tell('You seem to be outside Malaysia. Please enter a place.');
    }
    place.value = nearest.name;
    tell(`You’re near ${nearest.name}`, false);
    form.elements.sort.value = 'nearest';
    get('showExperts').focus({ preventScroll: true });
  });

  function nearestPlace({ latitude, longitude }) {
    const narrower = Math.cos((latitude * Math.PI) / 180); // the degrees from west to east
    return places
      .map(([name, north, east]) => ({
        name,
        away: 111 * Math.hypot(north - latitude, (east - longitude) * narrower),
      }))
      .reduce((a, b) => (a && a.away <= b.away ? a : b), null);
  }

  // ----------------------------------------------------------------------
  // 4. SAVING SOMEBODY
  // ----------------------------------------------------------------------
  const login = get('loginSheet'); // not for experts
  const busy = new Set(); // whose heart is on its way
  const cardOf = (id) => found.querySelector(`[data-expert="${id}"]`);

  function paint(id, isSaved) {
    const heart = cardOf(id)?.querySelector('.expert-heart');
    heart?.setAttribute('aria-pressed', String(isSaved));
    if (heart) heart.name = isSaved ? 'unsave' : 'save';
  }

  // The heart changes at once, and back again if that didn't work
  async function save(card, isSaved, isUndo = false) {
    const { expert: id, name } = card.dataset;
    if (busy.has(id)) return;
    busy.add(id);
    paint(id, isSaved);
    const heart = cardOf(id)?.querySelector('.expert-heart');
    if (isSaved && heart) beat(heart); // tools.js
    const answer = await ask(
      'actions/favorite-expert.php',
      { [isSaved ? 'save' : 'unsave']: id },
      true
    );
    busy.delete(id);
    paint(id, answer.error ? !isSaved : isSaved);
    if (answer.status === 401) askForLogin(card);
    else if (answer.error) {
      tellNotSaved(name, isSaved, answer, () => save(card, isSaved, isUndo));
    } else tellSaved(card, isSaved, isUndo);
  }

  function tellSaved(card, isSaved, isUndo = false) {
    const { expert: id, name } = card.dataset;
    const undo = () => {
      cardOf(id)?.querySelector('.expert-heart').focus({ preventScroll: true });
      save(card, !isSaved, true);
    };
    say(
      `${name} ${isSaved ? 'saved' : 'removed'}`,
      true,
      isUndo ? null : { words: 'Undo', act: undo }
    );
  }

  // The same form goes on to the login or to a new account. The server keeps in mind who is to
  // be saved and where to come back to.
  function askForLogin(card) {
    const { expert: id, name } = card.dataset;
    const photo = card.querySelector('.expert-photo').getAttribute('src');
    get('loginForm').elements.save.value = id;
    login.querySelector('[data-first]').textContent = name.trim().split(' ')[0];
    login.querySelector('[data-name]').textContent = name;
    login
      .querySelector('[data-photo]')
      .replaceChildren(make('img', { src: photo, alt: '' }));
    openDialog(login);
    login.querySelector('.btn-main').focus({ preventScroll: true });
  }

  found.addEventListener('click', (event) => {
    const heart = event.target.closest('.expert-heart');
    if (!heart) return;
    event.preventDefault(); // without this script it sends a form
    const card = heart.closest('.expert');
    if ('guest' in login.dataset) askForLogin(card);
    else save(card, heart.getAttribute('aria-pressed') !== 'true');
  });

  // ----------------------------------------------------------------------
  // 5. BACK, FORWARD, AND THE PLACE ON THE PAGE
  // ----------------------------------------------------------------------
  // The browser would scroll before the experts are there, so this page does it itself. Every
  // step in the history keeps its place. For the way back from the login, a profile and the
  // reviews, which is a link, the last list is kept too.
  const LAST = 'mendly-experts';
  let scrolling;
  window.history.scrollRestoration = 'manual';

  function keepScroll() {
    clearTimeout(scrolling);
    const scroll = Math.round(window.scrollY);
    window.history.replaceState({ scroll }, '');
    try {
      window.sessionStorage.setItem(LAST, JSON.stringify([state.back, scroll]));
    } catch {
      // Without storage only the browser's own Back finds the place again
    }
  }

  function keptScroll() {
    if (window.history.state) return window.history.state.scroll;
    if (!/\/(login|expert-(profile|review))\.php/.test(document.referrer)) {
      return 0;
    }
    try {
      const [last, scroll] = JSON.parse(window.sessionStorage.getItem(LAST));
      return last === state.back ? scroll : 0;
    } catch {
      return 0;
    }
  }

  // The address as this page writes it: without what is empty or can't be
  const { hash } = window.location;
  window.history.replaceState(window.history.state, '', state.url + hash);
  wanted = address();
  words.value = wanted.get('search') ?? ''; // the browser may have kept another one
  clear.hidden = !words.value;
  const current = chips.querySelector('[aria-current]');
  if (current.offsetLeft + current.offsetWidth > chips.clientWidth) {
    reveal(current, 'instant');
  }
  if (keptScroll()) window.scrollTo(0, keptScroll());

  // Somebody has pressed a heart, logged in, and is back again
  if (found.dataset.saved) {
    const { id, mistake } = JSON.parse(found.dataset.saved);
    const card = cardOf(id);
    card?.scrollIntoView({ block: 'nearest' });
    if (mistake) say(mistake, false);
    else if (card) tellSaved(card, true);
  }

  window.addEventListener(
    'scroll',
    () => {
      clearTimeout(scrolling);
      scrolling = setTimeout(keepScroll, 150);
    },
    { passive: true }
  );
  document.addEventListener('click', keepScroll, true); // before a link leads away

  window.addEventListener('popstate', ({ state: step }) => {
    clearTimeout(scrolling);
    document.querySelectorAll('dialog[open]').forEach((one) => one.close());
    if (String(address()) === String(wanted) && problem.hidden) return; // only "#main-content" came or went
    words.value = address().get('search') ?? '';
    show(address(), { scroll: step?.scroll ?? 0 });
  });

  // A page that the browser has kept shows the hearts as they were then
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) show(wanted, { scroll: window.scrollY });
  });
});
