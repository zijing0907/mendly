/* ==========================================================================
   A CONVERSATION (conversation.js)
   Who it is with, what it is about, its messages and the field to write in
   (includes/conversation.php). Messages (messages.js) and the chat of a service
   (service-chat.js) both have one. They ask the server every few seconds what is new: with
   question(), and what it says goes to take().
   1. What is kept of each conversation   2. Its head   3. Its messages   4. The end of the list
   5. Older messages, and what has been seen   6. The field and a photo   7. Sending
   8. Photos in full screen   9. For the page
   ========================================================================== */
// The page says who is logged in (owner), how a message about a repair looks (card), what an
// expert can do next (step), and what follows when something was sent or seen (onNews).
function conversationIn(
  panel,
  { owner, card = () => null, step = () => null, onNews = () => {} }
) {
  const part = (name) => panel.querySelector(`[data-${name}]`);
  const log = part('log');
  const latest = part('latest');
  const composer = part('composer');
  const field = composer.querySelector('textarea');
  const send = composer.querySelector('[type="submit"]');
  const picker = part('file');
  const staged = part('staged');
  const problem = part('problem');
  const name = panel.querySelector('h2');

  // "request-5" asks for { request: 5 }
  const asked = (key) => Object.fromEntries([key.split('-')]);

  // ----------------------------------------------------------------------
  // 1. WHAT IS KEPT OF EACH CONVERSATION
  // ----------------------------------------------------------------------
  // Everything stays while the page is open, so another look at a conversation is at once
  // there. What somebody has begun to write outlives the page, until the browser tab is closed.
  const talks = new Map();
  let talk = null; // the one that is shown

  const placeOf = (key) => `mendlyDraft ${owner} ${key}`;

  function talkAbout(key) {
    if (!talks.has(key)) {
      let kept = null;
      try {
        kept = JSON.parse(sessionStorage.getItem(placeOf(key)));
      } catch {
        // Nothing that could be read
      }
      talks.set(key, {
        key,
        about: null, // the other person, the request or service
        stamp: '', // of what it is about, for the next question
        messages: [],
        last: 0, // everything up to this one has come from the server
        read: 0, // the other one has seen mine up to this one
        seen: 0, // I have seen theirs up to this one
        hasOlder: false,
        older: '', // "loading" or "failed"
        problem: null, // why it can't be shown: { error, status }
        isLoaded: false,
        text: kept?.text ?? '',
        file: null,
        picture: '', // the address of that file in this browser
        edited: null, // the message that is in the field again
        unsent: (kept?.unsent ?? []).map((one) => ({
          ...one,
          state: 'failed',
        })),
        pictures: new Map(), // of what was sent from here, so it isn't loaded again
        line: Promise.resolve(), // one message goes after the other
      });
    }
    return talks.get(key);
  }

  // A photo can't be kept there, so a message with one isn't
  function keepDraft({ key, text, unsent }) {
    const words = unsent
      .filter((one) => !one.file)
      .map(({ sent, text, time }) => ({ sent, text, time }));
    try {
      if (text || words.length) {
        const kept = JSON.stringify({ text, unsent: words });
        sessionStorage.setItem(placeOf(key), kept);
      } else {
        sessionStorage.removeItem(placeOf(key));
      }
    } catch {
      // No room, or not allowed: then it is only here
    }
  }

  window.addEventListener('beforeunload', (event) => {
    const isAtRisk = ({ file, unsent }) =>
      file || unsent.some((one) => one.file);
    if ([...talks.values()].some(isAtRisk)) event.preventDefault();
  });

  function add(its, message) {
    const mine = its.unsent.find((one) => one.sent === message.sent);
    if (mine) {
      its.unsent.splice(its.unsent.indexOf(mine), 1);
      if (mine.picture) its.pictures.set(mine.sent, mine.picture);
    }
    const { messages } = its;
    const isOlder = its.hasOlder && message.id < messages[0]?.id;
    if (isOlder || messages.some(({ id }) => id === message.id)) return;
    const next = messages.findIndex(({ id }) => id > message.id);
    messages.splice(next < 0 ? messages.length : next, 0, message);
  }

  // ----------------------------------------------------------------------
  // 2. ITS HEAD
  // ----------------------------------------------------------------------
  function drawHead() {
    const { about } = talk;
    panel.classList.toggle('is-blank', !about);
    if (!about) {
      name.textContent = '';
      ['face', 'about', 'next'].forEach((box) => part(box).replaceChildren());
      return;
    }

    const { person, title, photo, price, href } = about;
    name.textContent = person.name;
    part('verified').hidden = !person.verified;
    field.setAttribute('aria-label', `Message to ${person.name}`);
    settle(part('face'), [
      { key: 'face', state: person, build: () => face(person) },
    ]);

    const request = about.request && {
      state: about.request.state,
      badge: about.request.badge,
      icon:
        about.request.state === 'accepted'
          ? 'check-circle'
          : about.request.icon,
    };
    settle(part('about'), [
      {
        key: 'about',
        state: [title, photo, price, href, request],
        build: () => aboutCard({ title, photo, price, href, request }),
      },
    ]);
    settle(part('next'), [step(about)].filter(Boolean));
  }

  // All of the card leads to where its link does (conversation.css)
  function aboutCard({ title, photo, price, href, request }) {
    const words = request
      ? make(
          'p',
          { class: `badge badge-${request.state}` },
          icon(request.icon),
          request.badge
        )
      : make('p', {}, price ?? 'From before each repair had its own messages');
    return make(
      'div',
      { class: request ? 'about-card' : 'about-card is-service' },
      photo
        ? make('img', { src: photo, alt: '', width: 78, height: 68 })
        : make('span', { class: 'about-blank' }, icon('message')),
      make('div', { class: 'about-words' }, make('h3', {}, title), words),
      href &&
        make(
          'a',
          { class: 'about-link', href },
          make('span', {}, request ? 'View request' : 'View service'),
          icon('chevron-right')
        )
    );
  }

  // ----------------------------------------------------------------------
  // 3. ITS MESSAGES
  // ----------------------------------------------------------------------
  // What stands in the list, from top to bottom
  function itemsOf(its) {
    const { about, messages, unsent, problem: why } = its;
    if (why) return [{ key: 'problem', state: why, build: () => trouble(why) }];
    if (!its.isLoaded) return [{ key: 'loading', state: 0, build: loading }];

    const all = [
      ...messages.map((message) => inWords(message, its)),
      ...unsent.map((one) => ({
        key: one.sent,
        time: one.time,
        side: 'mine',
        text: one.text,
        pictures: one.file ? [one.picture] : [],
        isVideo: one.file?.type.startsWith('video/'),
        state: one.state,
        problem: one.problem,
      })),
    ];
    if (!all.length) {
      return [{ key: 'empty', state: about, build: () => nothingYet(about) }];
    }

    const items = [];
    if (its.hasOlder) {
      const { older } = its;
      items.push({ key: 'older', state: older, build: () => earlier(older) });
    }
    all.forEach((one, i) => {
      const day = dayOf(one.time);
      if (!all[i - 1] || dayOf(all[i - 1].time) !== day) {
        const words = dayInWords(one.time);
        items.push({
          key: `day-${day}`,
          state: words,
          build: () => make('p', { class: 'day' }, words),
        });
      }
      const isFirst = !areTogether(all[i - 1], one);
      const isLast = !areTogether(one, all[i + 1]);
      const { build, ...state } = one;
      items.push({
        key: one.key,
        state: [state, isFirst, isLast],
        build: () => row(one, isFirst, isLast),
      });
    });

    const { request } = about;
    const quotation = request?.quotations[request.quotation];
    if (request?.state === 'awaiting' && quotation?.state === 'declined') {
      const words = 'Waiting for a new quote';
      items.push({
        key: 'waiting',
        state: 0,
        build: () => make('p', { class: 'day' }, words),
      });
    }
    return items;
  }

  // Bubbles of the same person, within two minutes
  const areTogether = (one, next) =>
    Boolean(one && next) &&
    one.side === next.side &&
    [one, next].every(({ build, state }) => !build && state !== 'failed') &&
    one.side !== 'middle' &&
    dayOf(one.time) === dayOf(next.time) &&
    next.time - one.time < 120;

  // A message as it is shown: a bubble, the card of a quotation or a collection, or, in the
  // middle, a line that says what somebody has done
  function inWords(message, { about, read, pictures }) {
    const { id, type, mine, time, sent, text, line, file, video } = message;
    const shown = {
      key: sent ?? `message-${id}`,
      time,
      side: mine ? 'mine' : 'theirs',
      state: !mine ? '' : id > read ? 'sent' : 'read',
    };
    const mineHere = pictures.get(sent);
    const words = {
      text,
      pictures: file ? [mineHere ?? file] : [],
      isVideo: video,
    };
    if (type === 'text') return { ...shown, ...words };
    return {
      ...shown,
      ...(card(message, about) ?? { side: 'middle', line }),
    };
  }

  function row(one, isFirst, isLast) {
    const { side, line, time, state, build } = one;
    if (side === 'middle') {
      const words = `${line}, ${clock(time)}`;
      return make('p', { class: 'day' }, words);
    }
    const isFailed = state === 'failed';
    return make(
      'div',
      { class: `row ${side}${isFirst ? '' : ' follows'}` },
      build ? build() : bubble(one),
      isFailed ? notSent(one) : isLast && footOf(one)
    );
  }

  const spokenName = (side) =>
    make(
      'span',
      { class: 'visually-hidden' },
      `${side === 'mine' ? 'You' : talk.about.person.first}: `
    );

  function bubble({ side, text, pictures = [], isVideo }) {
    const count = pictures.length;
    const views = pictures.map((address, i) =>
      isVideo
        ? make('video', {
            src: `${address}#t=0.1`, // Safari shows nothing at 0
            controls: true,
            playsinline: true,
            preload: 'metadata',
            'aria-label': 'Video',
          })
        : make(
            'button',
            {
              type: 'button',
              'data-enlarge': i,
              'aria-label':
                count > 1 ? `Open photo ${i + 1} of ${count}` : 'Open photo',
            },
            make('img', { src: address, alt: '' })
          )
    );
    return make(
      'div',
      { class: count ? 'bubble has-photo' : 'bubble' },
      spokenName(side),
      count > 0 &&
        make('div', { class: 'bubble-photos', 'data-count': count }, views),
      text && make('p', {}, text)
    );
  }

  const STATES = {
    sending: ['Sending…'],
    sent: ['Sent', 'check'],
    read: ['Read', 'check-check'],
  };

  function footOf({ time, state }) {
    const [words, symbol] = STATES[state] ?? [];
    return make(
      'p',
      { class: 'row-foot' },
      state !== 'sending' && clock(time),
      symbol && icon(symbol),
      words
    );
  }

  function notSent({ key, problem: why }) {
    const act = (what, symbol, words) =>
      make(
        'button',
        { type: 'button', [`data-${what}`]: key },
        icon(symbol),
        words
      );
    return make(
      'div',
      { class: 'not-sent' },
      make(
        'p',
        {},
        icon('alert-circle'),
        why ? `Not sent. ${why}` : 'Not sent'
      ),
      act('retry', 'refresh-cw', 'Retry'),
      act('edit', 'pencil', 'Edit')
    );
  }

  // --- When there is nothing to show, or not yet ---
  const loading = () =>
    make('p', { class: 'log-note is-loading', role: 'status' }, 'Loading…');

  // Another try only helps where something went wrong on the way
  const trouble = ({ error, status }) =>
    make(
      'div',
      { class: 'log-note' },
      make('h2', {}, 'We couldn’t open this conversation'),
      make('p', {}, error),
      status !== 403 &&
        make(
          'button',
          { type: 'button', class: 'btn btn-quiet', 'data-again': true },
          'Try again'
        )
    );

  const earlier = (state) =>
    make(
      'div',
      { class: 'earlier' },
      state === 'failed'
        ? make(
            'button',
            { type: 'button', class: 'text-button', 'data-older': true },
            'Load earlier messages'
          )
        : make('p', {}, 'Loading earlier messages…')
    );

  // Two questions to start with. They come into the field, and nothing is sent yet.
  function nothingYet({ person, request, questions = [] }) {
    const [title, words] = request
      ? [
          `Message ${person.first}`,
          'Questions, photos and quotes about this repair go here.',
        ]
      : [
          `Ask ${person.first} a question`,
          'Share a photo or start with a question.',
        ];
    return make(
      'div',
      { class: 'nothing-yet' },
      make('img', {
        src: 'assets/images/messages/teddy-envelope.webp',
        alt: '',
        width: 608,
        height: 448,
      }),
      make('h3', {}, title),
      make('p', {}, words),
      questions.map((question) =>
        make(
          'button',
          { type: 'button', class: 'question', 'data-question': true },
          make('span', {}, question),
          icon('arrow-right')
        )
      ),
      questions.length > 0 &&
        make('p', { class: 'question-note' }, 'You can edit before sending.')
    );
  }

  // ----------------------------------------------------------------------
  // 4. THE END OF THE LIST
  // ----------------------------------------------------------------------
  // Whoever is there stays there when something new comes. Whoever reads further up isn't
  // moved, and a button says that there is something new below.
  const NEAR = 120;
  let isAtEnd = true;

  const isEmpty = () => Boolean(log.querySelector('.nothing-yet'));
  const goToEnd = (behavior = 'instant') =>
    log.scrollTo({ top: log.scrollHeight, behavior });

  function draw(toEnd = false) {
    if (!talk) return;
    drawHead();
    // A screen reader hears what is new, not everything that was there when it opened
    if (log.querySelector('.row')) log.setAttribute('aria-live', 'polite');

    const stays = isAtEnd || toEnd;
    const edge = log.getBoundingClientRect().top;
    // The first message in view. The line of a day is no help: it goes up when older messages
    // of the same day come.
    const anchor = [...log.children].find(
      (one) =>
        !/^(older|day-)/.test(one.dataset.key) &&
        one.getBoundingClientRect().bottom > edge
    );
    const place = anchor?.getBoundingClientRect().top;
    settle(log, itemsOf(talk));

    if (isEmpty()) {
      if (toEnd) log.scrollTop = 0; // there is no end yet, only a heading to begin with
    } else if (stays) {
      goToEnd();
    } else if (anchor) {
      const again = [...log.children].find(
        (one) => one.dataset.key === anchor.dataset.key
      );
      const now = again?.getBoundingClientRect().top ?? place;
      log.scrollTop += now - place;
    }
    look();
  }

  // After every step: is the end in view, and what follows from it?
  function look() {
    if (!talk || panel.hidden) return;
    isAtEnd =
      isEmpty() || log.scrollHeight - log.scrollTop - log.clientHeight < NEAR;
    const fresh = isAtEnd
      ? 0
      : talk.messages.filter(({ mine, id }) => !mine && id > talk.seen).length;
    latest.hidden = isAtEnd;
    latest.classList.toggle('is-new', fresh > 0);
    const words = `${fresh} new message${fresh === 1 ? '' : 's'}`;
    latest.firstElementChild.textContent = fresh ? words : 'Latest message';
    if (isAtEnd) markSeen();
    if (log.scrollTop < 240 && talk.older !== 'failed') loadOlder();
  }

  log.addEventListener('scroll', look, { passive: true });
  latest.addEventListener('click', () => {
    const isCalm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    goToEnd(isCalm ? 'instant' : 'smooth');
    log.focus({ preventScroll: true });
  });

  // The keyboard of a phone, a photo in the field or another width change the room there is.
  // (A container query for the height would do for is-low, but with one Safari can keep the
  // styles of the old width when the window gets wider.)
  new ResizeObserver(() => {
    log.classList.toggle('is-low', log.clientHeight < 370);
    if (isAtEnd && !isEmpty()) goToEnd();
    else look();
  }).observe(log);

  // ----------------------------------------------------------------------
  // 5. OLDER MESSAGES, AND WHAT HAS BEEN SEEN
  // ----------------------------------------------------------------------
  async function loadOlder() {
    const its = talk;
    if (!its.hasOlder || its.older === 'loading') return;
    const again = its.older === 'failed';
    its.older = 'loading';
    if (again) draw();
    const query = new URLSearchParams({
      action: 'messages',
      ...asked(its.key),
      before: its.messages[0].id,
    });
    const { messages, more } = await ask(`api/chat-fetch.php?${query}`);
    its.older = messages ? '' : 'failed';
    if (messages) {
      its.messages.unshift(...messages);
      its.hasOlder = more;
    }
    if (its === talk) draw();
  }

  async function markSeen() {
    const its = talk;
    const newest = its.messages.filter(({ mine }) => !mine).pop();
    if (document.hidden || !newest || newest.id <= its.seen) return;
    const before = its.seen;
    its.seen = newest.id;
    const answer = await ask('api/chat-read.php', {
      ...asked(its.key),
      up_to: newest.id,
    });
    if (answer.error)
      its.seen = before; // the next look tries again
    else onNews(answer);
  }

  // Whatever came while nobody looked
  document.addEventListener('visibilitychange', look);

  // ----------------------------------------------------------------------
  // 6. THE FIELD AND A PHOTO
  // ----------------------------------------------------------------------
  // The field grows with what is in it. An empty one is one line high.
  function fit() {
    field.style.height = '';
    const edges = field.offsetHeight - field.clientHeight;
    if (field.value && field.scrollHeight) {
      field.style.height = `${field.scrollHeight + edges}px`;
    }
    const canSend = talk?.isLoaded && (field.value.trim() || talk.file);
    send.setAttribute('aria-disabled', String(!canSend));
  }

  function showDraft() {
    const { text, file, picture, about } = talk;
    field.value = text;
    field.placeholder = file
      ? 'Add a caption…'
      : about
        ? `Message ${about.person.first}…`
        : 'Message…';
    problem.textContent = '';
    composer.classList.toggle('has-photo', Boolean(file));
    staged.hidden = !file;
    staged.replaceChildren(...(file ? preview(file, picture) : []));
    fit();
  }

  field.addEventListener('input', () => {
    if (!talk) return;
    talk.text = field.value;
    keepDraft(talk);
    fit();
  });

  // While somebody writes Chinese or Japanese, Enter chooses a word (229 is Safari's way to
  // say so)
  field.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.shiftKey) return;
    if (event.isComposing || event.keyCode === 229) return;
    event.preventDefault();
    sendIt();
  });

  part('attach').addEventListener('click', () => picker.click());

  picker.addEventListener('change', () => {
    const [file] = picker.files;
    picker.value = ''; // the same file can be chosen again
    if (!file || !talk) return;
    problem.textContent = problemOf(file, picker);
    if (problem.textContent) return;
    stage(file, URL.createObjectURL(file));
    field.focus();
  });

  function stage(file, picture) {
    talk.file = file;
    talk.picture = picture;
    showDraft();
  }

  staged.addEventListener('click', ({ target }) => {
    if (!target.closest('[data-unstage]')) return;
    URL.revokeObjectURL(talk.picture);
    stage(null, '');
    field.focus();
  });

  // ----------------------------------------------------------------------
  // 7. SENDING
  // ----------------------------------------------------------------------
  // A message is in the list at once, and says how far it is. Another try has the same key as
  // the first, so the server saves it only once, whatever became of the first answer.
  function sendIt() {
    const text = field.value.trim();
    if (!talk?.isLoaded || (!text && !talk.file)) return;
    const { file, picture, edited } = talk;
    const isSame = edited?.text === text && edited.file === file;
    const one = {
      sent: isSame ? edited.sent : newSendKey(),
      time: Date.now() / 1000,
      text,
      file,
      picture,
    };
    talk.unsent.push(one);
    Object.assign(talk, { text: '', file: null, picture: '', edited: null });
    showDraft();
    deliver(talk, one);
    draw(true);
  }

  function deliver(its, one) {
    one.state = 'sending';
    one.problem = '';
    keepDraft(its);
    its.line = its.line.then(async () => {
      if (!its.unsent.includes(one)) return; // it has arrived after all
      const { sent, text, file } = one;
      const fields = { ...asked(its.key), text, send_key: sent };
      const form = new FormData();
      if (file) {
        Object.entries(fields).forEach((pair) => form.append(...pair));
        form.append('attachment', file);
      }
      const answer = await (file
        ? ask('api/chat-upload.php', form)
        : ask('api/chat-send.php', JSON.stringify(fields)));
      if (answer.message) {
        add(its, answer.message);
      } else {
        one.state = 'failed';
        // What the server has against it. Anything else is only a matter of another try.
        const isRefused = answer.status >= 400 && answer.status < 500;
        one.problem = isRefused ? answer.error : '';
      }
      keepDraft(its);
      if (its === talk) draw();
      if (answer.message) onNews();
    });
  }

  composer.addEventListener('submit', (event) => {
    event.preventDefault();
    if (send.getAttribute('aria-disabled') === 'true') field.focus();
    else sendIt();
  });
  // The field keeps the cursor, and a phone its keyboard
  send.addEventListener('pointerdown', (event) => event.preventDefault());
  send.addEventListener('mousedown', (event) => event.preventDefault());

  // Back into the field. What stands there already isn't lost.
  function edit(one) {
    if (one.file && talk.file) {
      problem.textContent = 'Please send or remove the other photo first.';
      return;
    }
    talk.unsent.splice(talk.unsent.indexOf(one), 1);
    talk.edited = one;
    talk.text = [one.text, talk.text].filter(Boolean).join('\n');
    if (one.file) {
      talk.file = one.file;
      talk.picture = one.picture;
    }
    keepDraft(talk);
    showDraft();
    draw();
    field.focus();
  }

  // ----------------------------------------------------------------------
  // 8. PHOTOS IN FULL SCREEN (lightbox.js)
  // ----------------------------------------------------------------------
  function enlarge(pictures, at) {
    document.getElementById('chatPhotos')?.remove();
    const count = pictures.length;
    const stepTo = (way, words, symbol) =>
      make(
        'button',
        {
          type: 'button',
          class: `lightbox-step ${way < 0 ? 'previous' : 'next'}`,
          'data-step': way,
          'aria-label': words,
        },
        icon(symbol)
      );
    const large = make(
      'dialog',
      { class: 'lightbox', id: 'chatPhotos', 'aria-label': 'Photo' },
      make(
        'div',
        { class: 'lightbox-top' },
        make(
          'button',
          { type: 'button', 'data-close': true, 'aria-label': 'Close' },
          icon('close')
        ),
        count > 1 &&
          make(
            'p',
            { role: 'status' },
            make('span', { class: 'visually-hidden' }, 'Photo '),
            make('span', { 'data-number': true }, '1'),
            ` / ${count}`
          )
      ),
      make(
        'div',
        { class: 'lightbox-track', 'data-track': true },
        pictures.map((address, i) =>
          make(
            'figure',
            {},
            make('img', {
              src: address,
              alt: count > 1 ? `Photo ${i + 1} of ${count}` : 'Photo',
            })
          )
        )
      ),
      count > 1 && [
        stepTo(-1, 'Previous photo', 'chevron-left'),
        stepTo(1, 'Next photo', 'chevron-right'),
        make(
          'ul',
          { class: 'photo-strip', role: 'list' },
          pictures.map((address, i) =>
            make(
              'li',
              {},
              make(
                'button',
                {
                  type: 'button',
                  'data-photo': true,
                  'aria-label': `Photo ${i + 1}`,
                  'aria-current': String(i === 0),
                },
                make('img', { src: address, alt: '' })
              )
            )
          )
        ),
      ]
    );
    document.body.append(large);
    fullScreen(large)(at);
  }

  // A photo that has been deleted, or can't be loaded
  log.addEventListener(
    'error',
    ({ target }) => {
      const picture = target.closest('.bubble-photos > *');
      const words = 'This file can’t be shown.';
      picture?.replaceWith(make('p', { class: 'photo-gone' }, words));
    },
    true
  );

  log.addEventListener('click', ({ target }) => {
    const button = target.closest('button');
    if (!button) return;
    const { enlarge: number, retry, edit: other } = button.dataset;
    const unsent = talk.unsent.find(({ sent }) => sent === (retry ?? other));
    if (number !== undefined) {
      const box = button.parentElement;
      const pictures = [...box.querySelectorAll('img')].map(({ src }) => src);
      enlarge(pictures, Number(number));
    } else if (unsent && retry) {
      deliver(talk, unsent);
      draw();
    } else if (unsent) {
      edit(unsent);
    } else if ('older' in button.dataset) {
      loadOlder();
    } else if ('again' in button.dataset) {
      load(talk);
    } else if ('question' in button.dataset) {
      const words = button.textContent;
      const own = field.value.trim();
      const isOwn = !talk.about.questions.includes(own) && own;
      field.value = isOwn ? `${own}\n${words}` : words;
      field.dispatchEvent(new Event('input'));
      field.focus();
    }
  });

  // ----------------------------------------------------------------------
  // 9. FOR THE PAGE
  // ----------------------------------------------------------------------
  async function load(its) {
    its.problem = null;
    if (its === talk) draw(true);
    const query = new URLSearchParams({
      action: 'messages',
      ...asked(its.key),
    });
    const answer = await ask(`api/chat-fetch.php?${query}`);
    if (answer.error) {
      its.problem = answer;
    } else {
      its.messages = [];
      its.hasOlder = answer.more;
      takeInto(its, answer);
      its.isLoaded = true;
    }
    if (its !== talk) return;
    showDraft();
    draw(true);
  }

  function takeInto(its, { messages, read, about, stamp }) {
    messages.forEach((message) => add(its, message));
    its.last = Math.max(its.last, ...messages.map(({ id }) => id));
    its.read = read;
    if (about) Object.assign(its, { about, stamp });
  }

  return {
    // Shows a conversation. about is what the page knows of it already. Waits until it is there.
    async open(key, about = null) {
      talk = talkAbout(key);
      talk.about ??= about;
      panel.hidden = false;
      isAtEnd = true;
      log.setAttribute('aria-live', 'off');
      log.replaceChildren();
      showDraft();
      if (talk.isLoaded) draw(true);
      else await load(talk);
    },
    close() {
      talk = null;
      panel.hidden = true;
    },
    // On a small screen it lies over the page (conversation.css). Nothing else can be reached
    // then, not with the keyboard either.
    cover(isOver, others) {
      document.documentElement.classList.toggle('talk-open', isOver);
      others.forEach((part) => (part.inert = isOver));
    },
    get key() {
      return talk?.key ?? null;
    },
    get about() {
      return talk?.about ?? null;
    },
    // What the next question to the server says about it, as soon as it is loaded
    question() {
      if (!talk?.isLoaded) return {};
      return { ...asked(talk.key), after: talk.last, about: talk.stamp };
    },
    // The answer. It belongs to the conversation that was open then.
    take(key, answer) {
      const its = talks.get(key);
      if (!answer.messages || !its) return;
      takeInto(its, answer);
      if (its === talk) draw();
    },
    // Into the field, or on a phone, where the keyboard would cover half of it all, to the
    // name of the other person
    focus() {
      const isTouch = matchMedia('(pointer: coarse)').matches;
      (isTouch ? name : field).focus({ preventScroll: true });
    },
    write: () => field.focus(),
  };
}
