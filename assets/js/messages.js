/* ==========================================================================
   MESSAGES (messages.js)
   The page of customers and experts: all their conversations, and the one that is open
   (conversation.js). In a wide window they stand beside each other. On a phone an open one
   lies over the list, so the search, the tab and the place in the list are as they were when
   it is closed again.
   1. The list   2. Search and tabs   3. The open conversation   4. What is new
   5. Quotations, collections and the other steps of a repair   6. Where the page starts
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const page = document.querySelector('.messages');
  const inbox = get('inbox');
  const listBox = get('inboxList');
  const form = get('inboxSearch');
  const field = form.elements.search;
  const clear = get('clearSearch');
  const tabs = [...inbox.querySelectorAll('[data-tab]')];
  const isNarrow = window.matchMedia('(max-width: 860px)');

  const talk = conversationIn(get('conversation'), {
    owner: page.dataset.owner,
    card: requestCard, // request-cards.js
    step: expertStep,
    onNews(answer) {
      if (answer) showUnread(answer.unread); // unread.js
      now();
    },
  });

  // ----------------------------------------------------------------------
  // 1. THE LIST
  // ----------------------------------------------------------------------
  // The page comes with it. rows is null as long as it couldn't be loaded.
  let list = JSON.parse(page.dataset.start) ?? { rows: null, stamp: '' };

  const addressOf = (key, tab = chosenTab(), search = field.value.trim()) => {
    const address = new URL('pages/messages.php', document.baseURI);
    if (key) address.searchParams.set(...key.split('-'));
    if (tab === 'unread') address.searchParams.set('tab', tab);
    if (search) address.searchParams.set('search', search);
    return address.href;
  };

  function drawList() {
    const rows = list.rows ?? [];
    settle(
      listBox,
      rows.map((one) => {
        const time = timeInShort(one.time);
        const isOpen = one.key === talk.key;
        return {
          key: one.key,
          state: [one, time, isOpen],
          build: () => row(one, time, isOpen),
        };
      })
    );
    const nothing = rows.length ? null : whyNothing();
    settle(get('inboxNote'), nothing ? [nothing] : []);
    // Without any conversation there is nothing to search or to open
    page.classList.toggle('has-none', nothing?.key === 'none');
  }

  function row({ key, title, photo, person, preview, unread }, time, isOpen) {
    return make(
      'li',
      {},
      make(
        'a',
        {
          class: unread ? 'inbox-row is-unread' : 'inbox-row',
          href: addressOf(key),
          'aria-current': isOpen && 'true',
        },
        photo
          ? make('img', { src: photo, alt: '', width: 80, height: 78 })
          : make('span', { class: 'row-blank' }, icon('message')),
        make(
          'span',
          { class: 'row-words' },
          make('strong', {}, title),
          make('span', {}, person),
          make('span', { class: 'row-preview' }, preview)
        ),
        make(
          'span',
          { class: 'row-side' },
          make('span', {}, time),
          unread > 0 &&
            make('span', { class: 'visually-hidden' }, `, ${unread} unread`)
        )
      )
    );
  }

  // Why the list is empty: { key, state, build } for settle()
  function whyNothing() {
    const words = field.value.trim();
    const note = (title, text, button) =>
      make(
        'div',
        { class: 'empty-note' },
        make('h2', {}, title),
        make('p', {}, text),
        button
      );
    const act = (name, label) =>
      make(
        'button',
        { type: 'button', class: 'btn btn-quiet', [`data-${name}`]: true },
        label
      );
    if (!list.rows) {
      return {
        key: 'failed',
        build: () =>
          note(
            'We couldn’t load your messages',
            'Nothing is lost. Please try again in a moment.',
            act('again', 'Try again')
          ),
      };
    }
    if (words) {
      return {
        key: 'search',
        state: words,
        build: () =>
          note(
            `No messages match “${words}”`,
            'Try a name, an item, a service or a word from a message.',
            act('clear', 'Clear search')
          ),
      };
    }
    if (chosenTab() === 'unread') {
      return {
        key: 'unread',
        build: () =>
          note(
            'You’ve read everything',
            'New messages will be here.',
            act('all', 'Show all messages')
          ),
      };
    }
    return { key: 'none', build: noMessagesYet };
  }

  function noMessagesYet() {
    const isCustomer = page.dataset.owner.startsWith('customer');
    const [text, href, label] = isCustomer
      ? [
          'Find a repair service and ask an expert a question.',
          'pages/browse-services.php',
          'Browse services',
        ]
      : [
          'Questions and requests from customers will be here.',
          'pages/my-services.php',
          'My services',
        ];
    return make(
      'div',
      { class: 'no-messages' },
      make('img', {
        src: 'assets/images/messages/teddy-envelope.webp',
        alt: '',
        width: 608,
        height: 448,
      }),
      make('h2', {}, 'No messages yet'),
      make('p', {}, text),
      make('a', { class: 'btn btn-main', href }, label, icon('arrow-right'))
    );
  }

  // ----------------------------------------------------------------------
  // 2. SEARCH AND TABS
  // ----------------------------------------------------------------------
  const chosenTab = () =>
    tabs.find((tab) => tab.hasAttribute('aria-current')).dataset.tab;

  // The address keeps what was chosen, and the server says what belongs to it
  function refreshList() {
    history.replaceState(history.state, '', addressOf(talk.key));
    clear.hidden = !field.value;
    listBox.setAttribute('aria-busy', 'true');
    now();
  }

  function chooseTab(name) {
    tabs.forEach((tab) => {
      if (tab.dataset.tab === name) tab.setAttribute('aria-current', 'true');
      else tab.removeAttribute('aria-current');
    });
    refreshList();
  }

  tabs.forEach((tab) =>
    tab.addEventListener('click', (event) => {
      if (!isPlainClick(event)) return;
      event.preventDefault();
      chooseTab(tab.dataset.tab);
    })
  );

  // The list follows as soon as somebody pauses
  let pause;
  field.addEventListener('input', () => {
    clear.hidden = !field.value;
    clearTimeout(pause);
    pause = setTimeout(refreshList, 250);
  });

  function search(words) {
    clearTimeout(pause);
    field.value = words;
    refreshList();
  }

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    search(field.value);
    if (matchMedia('(pointer: coarse)').matches) field.blur(); // the keyboard goes
  });

  clear.addEventListener('click', () => {
    search('');
    field.focus();
  });

  get('inboxNote').addEventListener('click', ({ target }) => {
    const { dataset } = target.closest('button') ?? {};
    if (!dataset) return;
    if ('again' in dataset) now();
    if ('clear' in dataset) search('');
    if ('all' in dataset) chooseTab('all');
    if ('clear' in dataset || 'all' in dataset) {
      get('inboxTitle').focus({ preventScroll: true });
    }
  });

  // ----------------------------------------------------------------------
  // 3. THE OPEN CONVERSATION
  // ----------------------------------------------------------------------
  const cover = () =>
    talk.cover(Boolean(talk.key) && isNarrow.matches, [
      document.querySelector('.main-header'),
      inbox,
    ]);

  async function show(key) {
    if (key === talk.key) return;
    editor?.close();
    const isThere = talk.open(key);
    page.classList.add('has-open');
    cover();
    drawList();
    await isThere;
    now();
  }

  // Back to the list, at the conversation that was open
  function hide() {
    const { key } = talk;
    if (!key) return;
    editor?.close();
    talk.close();
    page.classList.remove('has-open');
    cover();
    drawList();
    const its = [...listBox.children].find((one) => one.dataset.key === key);
    (its?.firstElementChild ?? get('inboxTitle')).focus({
      preventScroll: true,
    });
  }

  const askedFor = () => {
    const address = new URLSearchParams(window.location.search);
    const kind = ['request', 'service', 'conversation'].find((name) =>
      /^\d+$/.test(address.get(name))
    );
    return kind ? `${kind}-${address.get(kind)}` : null;
  };

  // The page shows what the address says, also after "Back" of the browser
  function follow() {
    document.querySelectorAll('dialog:modal').forEach((one) => one.close());
    const key = askedFor();
    if (key) return show(key);
    if (isNarrow.matches) hide();
    else openLatest();
  }
  window.addEventListener('popstate', follow);

  // In a wide window there is always one open
  function openLatest() {
    const [first] = list.rows ?? [];
    if (!first || isNarrow.matches || talk.key) return;
    history.replaceState(history.state, '', addressOf(first.key));
    show(first.key);
  }
  isNarrow.addEventListener('change', () => {
    cover();
    openLatest();
  });

  listBox.addEventListener('click', (event) => {
    const link = event.target.closest('a');
    if (!link || !isPlainClick(event)) return;
    event.preventDefault();
    const { key } = link.closest('li').dataset;
    // On a phone "Back" leads to the list again
    if (isNarrow.matches) {
      history.pushState({ fromList: true }, '', addressOf(key));
    } else {
      history.replaceState(history.state, '', addressOf(key));
    }
    show(key);
    talk.focus();
  });

  get('conversation')
    .querySelector('[data-leave]')
    .addEventListener('click', () => {
      if (!isNarrow.matches) {
        editor.leave(); // beside it is the quote, and the list is in its place again
        return;
      }
      hide();
      if (history.state?.fromList) history.back();
      else history.replaceState(null, '', addressOf(null));
    });

  // ----------------------------------------------------------------------
  // 4. WHAT IS NEW
  // ----------------------------------------------------------------------
  // The answer may come when somebody has already gone on: then the list or the conversation
  // it is about isn't the one that is shown.
  const now = keepAsking(async () => {
    const { key } = talk;
    const wish = { tab: chosenTab(), search: field.value.trim() };
    const query = new URLSearchParams({
      action: 'poll',
      ...wish,
      open: key ?? '',
      list: list.stamp,
      ...talk.question(),
    });
    const answer = await ask(`api/chat-fetch.php?${query}`);
    tellConnection(answer);

    if (answer.status === 403 && key === talk.key) {
      // The conversation isn't there any more
      history.replaceState(null, '', addressOf(null));
      hide();
      say(answer.error, false);
      return false;
    }
    if (answer.error) {
      listBox.removeAttribute('aria-busy');
      return false;
    }

    showUnread(answer.unread);
    talk.take(key, answer);
    const isStill =
      wish.tab === chosenTab() && wish.search === field.value.trim();
    if (isStill) {
      listBox.removeAttribute('aria-busy');
      if (answer.list) list = answer.list;
      drawList();
      openLatest();
    }
    return true;
  });

  // ----------------------------------------------------------------------
  // 5. QUOTES, COLLECTIONS AND THE OTHER STEPS OF A REPAIR
  // ----------------------------------------------------------------------
  // After a step the conversation has a new message, and its cards say something else
  async function fresh({ request }) {
    await now();
    return talk.about?.request?.id === request.id ? talk.about : null;
  }

  const dialogs = requestDialogs({ fresh, write: () => talk.write() });

  // Only experts have it. In a wide window it stands beside the conversation.
  const editor =
    get('quoteEditor') &&
    quoteEditor({
      fresh,
      refuse: dialogs.refuse,
      isPanel: window.matchMedia('(min-width: 861px)'), // as in quote-editor.css
      onToggle(isOpen) {
        page.classList.toggle('is-quoting', isOpen);
        const isLost = document.activeElement === document.body;
        if (!isOpen && isLost && talk.key) talk.focus();
      },
    });

  // The buttons on the cards, and the one above the field
  get('conversation').addEventListener('click', ({ target }) => {
    const { act, number } = target.closest('[data-act]')?.dataset ?? {};
    const { about } = talk;
    if (!act) return;
    if (act === 'quote') dialogs.showQuote(about, number);
    else if (act === 'plan') dialogs.showPlan(about, number);
    else if (act === 'collect') dialogs.collect(about);
    else if (act === 'write') editor.open(about);
    else if (act === 'send') dialogs.send(about);
    else dialogs.takeStep(about);
  });

  // ----------------------------------------------------------------------
  // 6. WHERE THE PAGE STARTS
  // ----------------------------------------------------------------------
  // A link can lead to one conversation (?request=5), and for an expert straight to its quote
  // (&quote=1). Whoever comes to write to somebody can start at once.
  async function start() {
    const isForQuote =
      editor && new URLSearchParams(window.location.search).has('quote');
    const [visit] = performance.getEntriesByType('navigation');
    const isNew = askedFor() && visit?.type === 'navigate';
    drawList();
    const isThere = follow();
    if (isNew) talk.focus();
    await isThere;
    now();

    if (!isForQuote) return;
    history.replaceState(history.state, '', addressOf(talk.key));
    const state = talk.about?.request?.state;
    if (['awaiting', 'quoted'].includes(state)) editor.open(talk.about);
  }
  start();
});
