/* ==========================================================================
   MY REQUESTS (my-requests.js)
   The page works without it: the tabs, the search, the order and "Cancel request" then load
   it anew, and all details are open. With it, everything happens in place:
   1. The list: tabs, search and order   2. The details and photos of a request
   3. Sending something, and the list afresh   4. Dialogs   5. Review quote
   6. Cancel request   7. Arrange collection   8. Where the page starts
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const page = document.documentElement;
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

  // With Ctrl and the like a link still opens a new tab of the browser
  const isPlain = (event) =>
    !(event.ctrlKey || event.metaKey || event.shiftKey || event.altKey);

  tabs.forEach((tab) =>
    tab.addEventListener('click', (event) => {
      if (!isPlain(event)) return;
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
    } else if (photo && isPlain(event)) {
      event.preventDefault();
      if (!large.has(card)) {
        large.set(card, fullScreen(card.querySelector('.lightbox')));
      }
      large.get(card)(
        [...card.querySelectorAll('.card-photos a')].indexOf(photo)
      );
    } else if (target.closest('[data-review]')) {
      reviewQuote(card);
    } else if (target.closest('[data-collect]')) {
      arrangeCollection(card);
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
  // 3. SENDING SOMETHING, AND THE LIST AFRESH
  // ----------------------------------------------------------------------
  // Returns what the server says: { success }, or { error } and the status with it
  async function post(address, fields) {
    try {
      const response = await fetch(address, {
        method: 'POST',
        headers: csrfHeaders({ Accept: 'application/json' }),
        body: new URLSearchParams(fields),
      });
      if (response.status === 401) window.location.reload(); // to the login
      const answer = await response.json();
      return { ...answer, status: response.status };
    } catch {
      return { error: 'We couldn’t reach Mendly. Please try again.' };
    }
  }

  // The button says what it is doing until the answer is there. Another click does nothing.
  async function whileBusy(button, words, task) {
    const content = [...button.childNodes];
    const dialog = button.closest('dialog');
    dialog.classList.add('is-sending');
    button.classList.add('is-busy');
    button.setAttribute('aria-disabled', 'true');
    button.replaceChildren(words);
    try {
      return await task();
    } finally {
      dialog.classList.remove('is-sending');
      button.classList.remove('is-busy');
      button.removeAttribute('aria-disabled');
      button.replaceChildren(...content);
    }
  }

  // Fetches the page again and takes the requests from it. What is open stays open.
  const refreshError = get('refreshError');
  let fetches = 0;

  async function refresh() {
    const turn = ++fetches;
    list.setAttribute('aria-busy', 'true');
    refreshError.hidden = true;
    let fresh;
    try {
      const response = await fetch(window.location.href, { cache: 'no-store' });
      if (response.redirected) window.location.reload(); // to the login
      const text = response.ok ? await response.text() : '';
      fresh = new DOMParser()
        .parseFromString(text, 'text/html')
        .getElementById('requestList');
    } catch {
      // No connection: the same as no list
    }
    if (turn !== fetches) return; // there is a later one

    list.removeAttribute('aria-busy');
    refreshError.hidden = Boolean(fresh);
    if (!fresh) return;
    keep();
    list.replaceChildren(...fresh.childNodes);
    // When the chat closes, the keyboard goes back to the button that opened it (chat.js). Its
    // card is a new one now.
    const its =
      chatOpener?.isConnected === false && chatOpener.closest('.request-card');
    if (its) chatOpener = get(its.id)?.querySelector('.card-cta');
    openAgain();
    sort();
    showMatches();
  }
  refreshError.querySelector('button').addEventListener('click', refresh);

  // After an answer the button that had the keyboard is gone. It goes on at the same request,
  // or at the top if that isn't shown any more.
  async function refreshAt(number) {
    refreshChat(); // chat.js: the expert has got a message about it
    await refresh();
    if (document.activeElement !== document.body) return;
    const card = get(`request-${number}`);
    const next = card && !card.hidden && card.querySelector('.card-cta');
    (next || get('requestsTitle')).focus({ preventScroll: true });
  }

  // What has just happened, at the bottom of the page
  let timer;
  function say(text, isDone = true) {
    const box = document.createElement('div');
    box.className = isDone ? 'toast toast-done' : 'toast';
    box.append(
      Object.assign(document.createElement('p'), { textContent: text })
    );
    get('requestToast').replaceChildren(box);
    clearTimeout(timer);
    timer = setTimeout(() => box.remove(), 6000);
  }

  // ----------------------------------------------------------------------
  // 4. DIALOGS
  // ----------------------------------------------------------------------
  // The page behind stays put. While something is on its way, none of them closes.
  function open(dialog) {
    fail(dialog, '');
    dialog.showModal();
    page.classList.add('drawer-open');
  }

  document.querySelectorAll('.sheet, .ask-dialog').forEach((dialog) => {
    const isSending = () => dialog.classList.contains('is-sending');
    const leave = () => isSending() || dialog.close();
    dialog
      .querySelectorAll('[data-close]')
      .forEach((button) => button.addEventListener('click', leave));
    closeByHand(dialog, dialog.querySelector('.sheet-head, h2'), leave); // sheet.js
    dialog.addEventListener('cancel', (event) => {
      if (isSending()) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
      const isLast = !document.querySelector('dialog[open]');
      if (isLast) page.classList.remove('drawer-open');
    });
  });

  // What went wrong, above the buttons. If the dialog has been closed: at the bottom.
  function fail(dialog, text) {
    const message = dialog.querySelector('.message-error');
    if (message) {
      message.textContent = text;
      message.hidden = !text;
    }
    if (!text) return;
    if (dialog.open && message) message.scrollIntoView({ block: 'nearest' });
    else say(text, false);
  }

  const setNames = (dialog, name) =>
    dialog
      .querySelectorAll('[data-first-name]')
      .forEach((place) => (place.textContent = name));

  // The keyboard of a phone lies over the page. The dialogs end above it, so that their
  // buttons can still be reached, and the field that is being filled in stays in view.
  const view = window.visualViewport;
  let keyboard = 0;
  const measure = () => {
    const below = window.innerHeight - view.height - view.offsetTop;
    const height = view.scale > 1.01 ? 0 : Math.max(0, Math.round(below));
    if (height === keyboard) return;

    keyboard = height;
    page.style.setProperty('--keyboard', `${keyboard}px`);
    const field = document.activeElement;
    if (keyboard && field.closest('.sheet, .ask-dialog'))
      field.scrollIntoView({ block: 'nearest' });
  };
  ['resize', 'scroll'].forEach((type) => view?.addEventListener(type, measure));

  // ----------------------------------------------------------------------
  // 5. REVIEW QUOTE
  // ----------------------------------------------------------------------
  const quoteDialog = get('quoteDialog');
  const declineDialog = get('declineDialog');
  const declineForm = get('declineForm');
  let quote; // { request, accept, firstName }, from the button "Accept quote"

  // The card has what comes into the dialog
  const fill = (dialog, card) =>
    dialog
      .querySelector('.sheet-item')
      .replaceChildren(
        card.querySelector('.card-item').content.cloneNode(true)
      );

  function reviewQuote(card) {
    fill(quoteDialog, card);
    get('quoteParts').replaceChildren(
      card.querySelector('.card-quote').content.cloneNode(true)
    );
    quote = { ...quoteDialog.querySelector('[data-accept]').dataset };
    if (!quoteDialog.open) open(quoteDialog);
  }

  async function answer(button, words, fields) {
    const { request, accept, firstName } = quote;
    const dialog = button.closest('dialog');
    const { success, error, status } = await whileBusy(button, words, () =>
      post('api/answer-quotation.php', {
        request_id: request,
        quotation_id: accept,
        ...fields,
      })
    );
    if (success) {
      const isYes = fields.answer === 'accept';
      declineDialog.close();
      quoteDialog.close();
      say(
        isYes
          ? `Quote accepted. ${firstName} can start your repair now.`
          : `Quote declined. ${firstName} can send you a new one.`
      );
      document.activeElement.blur();
      refreshAt(request);
    } else if (status === 409) {
      // The quote isn't the latest any more, or the request has moved on
      declineDialog.close();
      await refresh();
      const card = get(`request-${request}`);
      if (quoteDialog.open && card?.querySelector('.card-quote')) {
        reviewQuote(card);
        fail(quoteDialog, error);
      } else {
        quoteDialog.close();
        say(error, false);
      }
    } else {
      fail(dialog, error);
    }
  }

  quoteDialog.addEventListener('click', ({ target }) => {
    const accept = target.closest('[data-accept]');
    if (quoteDialog.classList.contains('is-sending')) return;
    if (accept) {
      fail(quoteDialog, '');
      answer(accept, 'Accepting…', { answer: 'accept' });
    } else if (target.closest('[data-decline]')) {
      declineForm.reset();
      setNames(declineDialog, quote.firstName);
      open(declineDialog);
    } else if (target.closest('[data-expert-id]')) {
      quoteDialog.close(); // the chat opens beside it (chat.js)
    }
  });

  declineForm.addEventListener('submit', (event) => {
    event.preventDefault();
    if (declineDialog.classList.contains('is-sending')) return;
    fail(declineDialog, '');
    answer(
      event.submitter ?? declineForm.querySelector('.btn-main'),
      'Declining…',
      {
        answer: 'decline',
        reason: declineForm.elements.reason.value,
      }
    );
  });

  // ----------------------------------------------------------------------
  // 6. CANCEL REQUEST
  // ----------------------------------------------------------------------
  const cancelDialog = get('cancelDialog');
  const cancelForm = get('cancelForm');
  let cancelled; // the form in the card

  list.addEventListener('submit', (event) => {
    event.preventDefault();
    cancelled = event.target;
    const { item, firstName } = cancelled.dataset;
    get('cancelText').textContent =
      `We’ll tell ${firstName} that you no longer need help with “${item}”. You can’t undo this.`;
    open(cancelDialog);
  });

  cancelForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (cancelDialog.classList.contains('is-sending')) return;
    fail(cancelDialog, '');
    const button = cancelForm.querySelector('[type="submit"]');
    const { success, error, status } = await whileBusy(
      button,
      'Cancelling…',
      () => post(cancelled.action, new FormData(cancelled))
    );
    if (!success && status !== 409) {
      fail(cancelDialog, error);
      return;
    }
    cancelDialog.close();
    say(success ? 'Your request has been cancelled.' : error, success);
    document.activeElement.blur();
    refreshAt(cancelled.elements.request_id.value);
  });

  // ----------------------------------------------------------------------
  // 7. ARRANGE COLLECTION
  // ----------------------------------------------------------------------
  const collectionDialog = get('collectionDialog');
  const collectionForm = get('collectionForm');
  const { method, preferred_date: date, message } = collectionForm.elements;
  let about; // { collect, item, firstName, expert, expertNumber }, from the button
  let written = ''; // the message as this script wrote it
  let sent = {}; // what was sent last, and its key

  const METHODS = {
    pick_up: {
      date: 'Preferred pickup date',
      chat: (name) => `${name} will confirm the time and place in chat.`,
      payment: (name) => `Arrange payment directly with ${name}.`,
      message: (name, item, day) =>
        day
          ? `Hi ${name}, I’d like to collect my ${item} on ${day}. What time and location would work for you?`
          : `Hi ${name}, I’d like to collect my ${item}. What date, time and location would work for you?`,
    },
    courier: {
      date: 'Preferred delivery date',
      chat: (name) => `${name} will confirm the delivery arrangements in chat.`,
      payment: (name) =>
        `Agree on payment and any courier fee directly with ${name}.`,
      message: (name, item, day) =>
        `Hi ${name}, I’d like to arrange courier delivery for my ${item}${day ? ` on ${day}` : ''}. ` +
        'Could you confirm the delivery fee and estimated arrival date?',
    },
  };

  // The words that belong to the method and the date. A message that somebody has changed
  // stays as it is.
  function describe() {
    const words = METHODS[method.value];
    const { firstName, item } = about;
    const day =
      date.value &&
      new Date(date.value).toLocaleDateString('en-GB', {
        timeZone: 'UTC',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
      });
    get('dateWords').textContent = words.date;
    get('chatNote').textContent = words.chat(firstName);
    get('paymentNote').textContent = words.payment(firstName);
    if (['', written].includes(message.value)) {
      written = words.message(firstName, item, day);
      message.value = written;
    }
  }
  method.forEach((choice) => choice.addEventListener('change', describe));
  date.addEventListener('input', describe);

  // Closed and opened again for the same request, everything is still there
  function arrangeCollection(card) {
    const { dataset } = card.querySelector('[data-collect]');
    if (dataset.collect !== about?.collect) {
      collectionForm.reset(); // date-picker.js shows the empty date
      written = '';
      message.value = '';
      showMistakes({});
    }
    about = { ...dataset };
    fill(collectionDialog, card);
    setNames(collectionDialog, about.firstName);
    describe();
    open(collectionDialog);
  }

  function showMistakes({ preferred_date: day = '', message: text = '' }) {
    get('preferred_date_error').textContent = day;
    get('message_error').textContent = text;
    if (text) message.focus();
    else if (day) date.focus();
  }

  collectionForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (collectionDialog.classList.contains('is-sending')) return;
    fail(collectionDialog, '');
    if (!message.value.trim()) {
      showMistakes({ message: 'Please write a short message.' });
      return;
    }

    // Another try of the same has the same key, so it can't arrive twice (chat.js)
    const fields = {
      request_id: about.collect,
      method: method.value,
      preferred_date: date.value,
      message: message.value,
    };
    const content = JSON.stringify(fields);
    if (content !== sent.content) sent = { content, key: newSendKey() };

    const button = collectionForm.querySelector('[type="submit"]');
    const { success, error, errors, status } = await whileBusy(
      button,
      'Sending…',
      () =>
        post('api/arrange-collection.php', { ...fields, send_key: sent.key })
    );
    if (success) {
      const { collect, expert, expertNumber, firstName } = about;
      about = null; // the next time it starts anew
      sent = {};
      collectionDialog.close();
      say(`Your message was sent to ${firstName}.`);
      refresh();
      openChat({ id: expertNumber, name: expert, requestId: collect });
    } else if (errors) {
      showMistakes(errors);
    } else {
      fail(collectionDialog, error);
      if (status === 409) refresh(); // it isn't ready for collection any more
    }
  });

  // ----------------------------------------------------------------------
  // 8. WHERE THE PAGE STARTS
  // ----------------------------------------------------------------------
  // A link to one request (?request=12#request-12, in the chat) leads to its card, and a reload
  // or "Back" to where the page was. The header could then lie on half of the heading: that is
  // there as a whole, or not at all. Nobody who has begun to read is moved.
  openAgain();
  const linked = new URLSearchParams(window.location.search).get('request');
  const target = get(`request-${linked}`);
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
