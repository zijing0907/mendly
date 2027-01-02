/* ==========================================================================
   SMALL TOOLS (tools.js)
   What Messages, the chat of a service, the dialogs of a request and the pages of an expert
   have in common:
   1. Parts of the page   2. The server   3. What has just happened   4. A photo or video that
   somebody chooses   5. Times   6. Prices   7. Asking every few seconds   8. What stays up to
   date   9. The keyboard of a phone   10. Who is logged in   11. How much room is left
   ========================================================================== */

// ----------------------------------------------------------------------
// 1. PARTS OF THE PAGE
// ----------------------------------------------------------------------
// make('p', { class: 'badge' }, icon('check'), 'Sent'). Words are always put in as words, so
// nothing that somebody writes can become a part of the page. What is empty is left out, but
// not an empty alt: it tells a screen reader to pass over a picture.
function make(tag, attributes = {}, ...content) {
  const part = document.createElement(tag);
  Object.entries(attributes).forEach(([name, value]) => {
    if (value === true) part.setAttribute(name, '');
    else if (value || value === 0 || name === 'alt')
      part.setAttribute(name, value);
  });
  part.append(...content.flat().filter((one) => one || one === 0));
  return part;
}

// A symbol. The page has those it needs (iconTemplate() in includes/icons.php).
function icon(name) {
  const found = [...document.querySelectorAll('template[data-icons]')]
    .map((box) => box.content.querySelector(`[data-icon="${name}"]`))
    .find(Boolean);
  return found?.firstElementChild.cloneNode(true);
}

// Somebody's photo, or their initials: { photo, initials } from the server
const face = ({ photo, initials }) =>
  photo
    ? make('img', { class: 'avatar', src: photo, alt: '' })
    : make('span', { class: 'avatar initials-avatar' }, initials);

// "Declined", in a small patch of cloth
const pill = (words, look = '') =>
  make('p', { class: `pill ${look}`.trim() }, words);

// What it is on the left, how much or when on the right: [['Courier', 'Pos Laju'], …]. What
// isn't known isn't there.
const facts = (rows, look = '') =>
  make(
    'dl',
    { class: `rows ${look}`.trim() },
    rows
      .filter(([, words]) => words)
      .map(([name, words]) =>
        make('div', {}, make('dt', {}, name), make('dd', {}, words))
      )
  );

// Brings a list up to date with as few changes as possible: a photo doesn't load again, the
// keyboard stays where it is, and a screen reader only hears what is new. Each item has a key,
// what it depends on (state), and how it is built.
const states = new WeakMap();

function settle(box, items) {
  const before = new Map(
    [...box.children].map((part) => [part.dataset.key, part])
  );
  const focused = document.activeElement;
  let lost = null;

  const parts = items.map(({ key, state, build }) => {
    const print = JSON.stringify(state);
    const old = before.get(key);
    if (old && states.get(old) === print) return old;

    const part = build();
    part.dataset.key = key;
    states.set(part, print);
    if (old?.contains(focused)) lost = part;
    return part;
  });

  const kept = new Set(parts);
  before.forEach((part) => kept.has(part) || part.remove());
  parts.forEach((part, i) => {
    if (box.children[i] !== part) box.insertBefore(part, box.children[i]);
  });

  // The button that had the keyboard is a new one now, or it has moved
  const next = lost?.querySelector('a, button') ?? focused;
  if (box.contains(next) && document.activeElement !== next) {
    next.focus({ preventScroll: true });
  }
}

// With Ctrl and the like a link still opens a new tab of the browser
const isPlainClick = (event) =>
  !event.button &&
  !(event.ctrlKey || event.metaKey || event.shiftKey || event.altKey);

// ----------------------------------------------------------------------
// 2. THE SERVER
// ----------------------------------------------------------------------
// Without fields this only reads. The answer has its status with it, and an "error" if
// something was wrong, also when there was no answer at all (status 0). JSON goes as a string.
// Without a login the page goes there, unless something would get lost with it (isWriting).
async function ask(address, fields = null, isWriting = false) {
  const isFile = fields instanceof FormData;
  const options = {
    cache: 'no-store',
    headers: { Accept: 'application/json' },
    signal: AbortSignal.timeout?.(isFile ? 300000 : 25000),
  };
  if (fields) {
    const isReady = isFile || typeof fields === 'string';
    options.method = 'POST';
    options.headers = csrfHeaders(options.headers); // header.js
    options.body = isReady ? fields : new URLSearchParams(fields);
    if (typeof fields === 'string') {
      options.headers['Content-Type'] = 'application/json';
    }
  }
  try {
    const response = await fetch(address, options);
    if (response.status === 401 && !isWriting) window.location.reload();
    return { ...(await response.json()), status: response.status };
  } catch {
    return {
      error: 'We couldn’t reach Mendly. Please try again.',
      status: 0,
    };
  }
}

// For a form with a lot in it: the login can end while somebody writes. After a new one, in
// another tab, the old token doesn't count any more. So the page gets the one that does, and
// nothing is lost. The answer can have a link with it then (way).
async function askWriting(address, fields, send = ask) {
  const answer = await send(address, fields, true);
  if (![401, 403].includes(answer.status)) return answer;

  const token = 'meta[name="csrf-token"]';
  const now = await partAfresh(token, true);
  if (!now) {
    return {
      error: 'You’ve been logged out. Nothing is lost:',
      way: make(
        'a',
        {
          href: document.body.dataset.login ?? 'pages/login.php', // or that of the admins
          target: '_blank',
        },
        'log in in a new tab, then try again here'
      ),
    };
  }
  const old = document.querySelector(token);
  if (now.content === old.content) return answer;
  old.content = now.content;
  return send(address, fields, true);
}

// Whatever is sent again with the same key is only saved once
const newSendKey = () =>
  [...crypto.getRandomValues(new Uint8Array(16))]
    .map((byte) => byte.toString(16).padStart(2, '0'))
    .join('');

// The button says what it is doing until the answer is there. Another click does nothing, and
// its dialog stays open.
async function whileBusy(button, words, task) {
  const content = [...button.childNodes];
  const dialog = button.closest('dialog');
  button.style.minWidth = `${button.offsetWidth}px`; // what is beside it stays where it is
  dialog?.classList.add('is-sending');
  button.classList.add('is-busy');
  button.setAttribute('aria-disabled', 'true');
  button.replaceChildren(words);
  try {
    return await task();
  } finally {
    dialog?.classList.remove('is-sending');
    button.classList.remove('is-busy');
    button.removeAttribute('aria-disabled');
    button.style.minWidth = '';
    button.replaceChildren(...content);
  }
}

// ----------------------------------------------------------------------
// 3. WHAT HAS JUST HAPPENED, at the bottom of the page (.toasts)
// ----------------------------------------------------------------------
let sayTimer;

// next is what somebody can do about it: { words: 'Undo', act }, or { words: 'View', href }.
// There is more time then, and it stays as long as the keyboard or the mouse is on it. Where the
// place for it has data-stays, the page takes it away by itself (workbench.js).
function say(text, isDone = true, next = null) {
  const button =
    next &&
    make(
      next.href ? 'a' : 'button',
      next.href ? { href: next.href } : { type: 'button' },
      next.words
    );
  const box = make(
    'div',
    { class: isDone ? 'toast toast-done' : 'toast' },
    make('p', {}, text),
    button
  );
  if (next?.act) {
    button.addEventListener('click', () => {
      box.remove();
      next.act();
    });
  }
  document.querySelector('.toasts [role="status"]').replaceChildren(box);

  const canPoint = matchMedia('(hover: hover)').matches; // after a tap, a phone keeps :hover
  const leave = () => {
    if (box.matches(canPoint ? ':hover, :focus-within' : ':focus-within')) {
      sayTimer = setTimeout(leave, 1000);
      return;
    }
    box.addEventListener('animationend', () => box.remove(), { once: true });
    box.classList.add('is-leaving'); // home-shared.css
  };
  clearTimeout(sayTimer);
  if (box.closest('[data-stays]')) return;
  sayTimer = setTimeout(leave, next ? 10000 : 6000);
}

// A heart that somebody has just filled beats once (home-shared.css)
function beat(heart) {
  heart.addEventListener(
    'animationend',
    () => heart.classList.remove('beats'),
    {
      once: true,
    }
  );
  heart.classList.add('beats');
}

// Saving somebody or something didn't work. Only where another try can help there is one.
function tellNotSaved(name, isSaved, { error, status }, tryAgain) {
  if (status && status < 500) {
    say(error, false);
    return;
  }
  const what = isSaved ? `save ${name}` : `remove ${name} from Saved`;
  say(`We couldn’t ${what}`, false, {
    words: 'Try again',
    act: tryAgain,
  });
}

// ----------------------------------------------------------------------
// 4. A PHOTO OR VIDEO THAT SOMEBODY CHOOSES
// ----------------------------------------------------------------------
// What is wrong with it, or ''. The field says what it takes: accept, and data-max in MB. The
// server looks at it again.
function problemOf(file, { accept, dataset }) {
  if (!accept.split(',').includes(file.type)) {
    return 'Please choose a JPG, PNG, GIF or WebP photo, or an MP4 video.';
  }
  return file.size > dataset.max * 1024 * 1024
    ? `Please choose a file of up to ${dataset.max} MB.`
    : '';
}

// How it looks before it is sent, with an X to take it out again (data-unstage). picture is
// its address in this browser.
const preview = (file, picture) => [
  file.type.startsWith('video/')
    ? make('video', { src: `${picture}#t=0.1`, playsinline: true })
    : make('img', { src: picture, alt: 'The photo you’ve chosen' }),
  make(
    'button',
    { type: 'button', 'data-unstage': true, 'aria-label': 'Remove' },
    icon('close')
  ),
];

// ----------------------------------------------------------------------
// 5. TIMES, in seconds since 1970, and always as they are in Malaysia
// ----------------------------------------------------------------------
// It is 8 hours ahead all year. Days are counted from 1970 too.
const dayOf = (time) => Math.floor((time + 8 * 3600) / 86400);
const daysAgo = (time) => dayOf(Date.now() / 1000) - dayOf(time);

const inMalaysia = (time, parts) =>
  new Date(time * 1000).toLocaleString('en-GB', {
    timeZone: 'Asia/Kuala_Lumpur',
    ...parts,
  });

// "10:16 am"
const clock = (time) =>
  inMalaysia(time, { hour: 'numeric', minute: '2-digit', hourCycle: 'h12' });

const isThisYear = (time) =>
  inMalaysia(time, { year: 'numeric' }) ===
  inMalaysia(Date.now() / 1000, { year: 'numeric' });

// "Today", "Yesterday", "Monday, 28 December"
function dayInWords(time) {
  const ago = daysAgo(time);
  if (ago === 0) return 'Today';
  if (ago === 1) return 'Yesterday';
  const day = inMalaysia(time, {
    day: 'numeric',
    month: 'long',
    ...(isThisYear(time) ? {} : { year: 'numeric' }),
  });
  return ago > 0 && ago < 7
    ? `${inMalaysia(time, { weekday: 'long' })}, ${day}`
    : day;
}

// The same for a list, with less room: "10:16 am", "Yesterday", "Mon", "12 Dec", "12 Dec 2025"
function timeInShort(time) {
  const ago = daysAgo(time);
  if (ago <= 0) return clock(time);
  if (ago === 1) return 'Yesterday';
  if (ago < 7) return inMalaysia(time, { weekday: 'short' });
  return inMalaysia(time, {
    day: 'numeric',
    month: 'short',
    ...(isThisYear(time) ? {} : { year: 'numeric' }),
  });
}

// ----------------------------------------------------------------------
// 6. PRICES
// ----------------------------------------------------------------------
// An amount as somebody types it ("45", "RM 1,250.50"), in sen, so that no cent gets lost in a
// sum. NaN if it can't be one. The server has the last word (includes/lifecycle.php).
function amountInSen(typed) {
  const part = typed
    .trim()
    .replace(/^RM\s*/i, '')
    .match(/^(\d{1,3}(?:,\d{3})+|\d{1,8})(?:\.(\d{1,2}))?$/);
  if (!part) return NaN;
  const [, ringgit, sen = ''] = part;
  return Number(ringgit.replaceAll(',', '')) * 100 + Number(sen.padEnd(2, '0'));
}

const MOST_SEN = 9999999; // for one price: RM 99,999.99

const inRinggit = (sen) =>
  'RM\u00a0' +
  (sen / 100).toLocaleString('en', {
    minimumFractionDigits: sen % 100 ? 2 : 0,
    maximumFractionDigits: 2,
  });

// ----------------------------------------------------------------------
// 7. ASKING EVERY FEW SECONDS
// ----------------------------------------------------------------------
// Runs a task again and again: only while somebody sees the page, one after the other, and at
// once when they come back to it. The task says whether it got an answer. Without one the
// next try takes longer and longer, and after null there is none until it is run by hand.
// Returns how to run it now, and waits until that is done.
function keepAsking(task, seconds = 4) {
  let timer;
  let failures = 0;
  let running = null;
  let next = null; // the one after it, if somebody wants to know what is new by then

  async function run() {
    let isDone = false;
    try {
      isDone = await task();
    } finally {
      failures = isDone === false ? failures + 1 : 0;
      running = null;
      const wait = Math.min(seconds * 2 ** failures, 60) * 1000;
      if (isDone !== null && !next) timer = setTimeout(now, wait);
    }
  }

  async function now() {
    clearTimeout(timer);
    if (document.hidden) return;
    if (running) {
      next ??= running.then(() => {
        next = null;
        return now();
      });
      await next;
    } else {
      running = run();
      await running;
    }
  }

  document.addEventListener('visibilitychange', now);
  window.addEventListener('online', now);
  window.addEventListener('pageshow', ({ persisted }) => persisted && now());
  return now;
}

// Where a page has a place for it (data-connection), it says so when the server can't be
// reached. One question without an answer can happen to anybody.
let unanswered = 0;

function tellConnection({ error, status }) {
  unanswered = error && (!status || status >= 500) ? unanswered + 1 : 0;
  const isAway = unanswered > 1 || (unanswered && !navigator.onLine);
  document.querySelectorAll('[data-connection]').forEach((place) => {
    place.textContent = isAway
      ? 'No connection. We’ll keep trying, and nothing you write gets lost.'
      : '';
  });
}

// ----------------------------------------------------------------------
// 8. WHAT STAYS UP TO DATE
// ----------------------------------------------------------------------
// This page as the server shows it now, or at another address of it: a part of it, or null if
// it didn't come. Without a login the page goes there, unless something would get lost with it
// (isWriting).
async function partAfresh(
  selector,
  isWriting = false,
  address = window.location.href
) {
  try {
    const response = await fetch(address, { cache: 'no-store' });
    if (response.redirected && isWriting) return null;
    if (response.redirected) window.location.reload();
    const text = response.ok ? await response.text() : '';
    return new DOMParser()
      .parseFromString(text, 'text/html')
      .querySelector(selector);
  } catch {
    return null; // no connection
  }
}

// A part of the page (box, with an id) that is always as the server shows it now: after what a
// customer does, and after what has changed on another page or in another tab. But nothing moves
// behind a question that is open. The keyboard stays in the same row, on the button that
// buttons (a selector) finds there. If the row is gone, it goes to the heading. Returns how to
// bring it up to date by hand, which says whether it could.
function keepFresh(box, row, buttons) {
  async function refresh() {
    const fresh = await partAfresh(`#${box.id}`);
    if (!fresh) return false;
    if (fresh.isEqualNode(box)) return true;

    const focused = document.activeElement;
    const isHere = box.contains(focused);
    const its = isHere && focused.closest(row);
    const place = [...(its || box).querySelectorAll(buttons)].indexOf(focused);
    box.replaceChildren(...fresh.childNodes);
    if (isHere) {
      const now = its ? document.getElementById(its.id) : box;
      const next = now?.querySelectorAll(buttons)[Math.max(0, place)];
      (next ?? box.querySelector('h1')).focus({ preventScroll: true });
    }
    return true;
  }

  const refreshQuietly = async () =>
    !document.querySelector('dialog[open]') && refresh();
  whenSomethingIsNew(refreshQuietly);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) refreshQuietly();
  });
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) refreshQuietly();
  });
  return refresh;
}

// Every step of a repair is in its conversation too, so the list of those (Messages) says when
// something is new. Its first answer is what the page has just shown. The task brings the page
// up to date and says whether it could. If not, it is asked again a little later.
function whenSomethingIsNew(task) {
  let stamp = '';
  const now = keepAsking(async () => {
    const query = new URLSearchParams({ action: 'poll', list: stamp });
    const answer = await ask(`api/chat-fetch.php?${query}`);
    if (answer.error) return false;
    showUnread(answer.unread); // unread.js
    if (!answer.list) return true;
    if (!stamp || (await task())) stamp = answer.list.stamp;
    return true;
  }, 10);
  now();
}

// ----------------------------------------------------------------------
// 9. THE KEYBOARD OF A PHONE
// ----------------------------------------------------------------------
// It can lie over the page. What is fixed to the window ends above it (--keyboard), and begins
// where the browser has moved the page to (--view-top). The field of a dialog stays in view.
if (window.visualViewport) {
  const view = window.visualViewport;
  const page = document.documentElement;
  let keyboard = 0;
  let top = 0;

  const measure = () => {
    const isZoomed = view.scale > 1.01;
    const below = window.innerHeight - view.height - view.offsetTop;
    const height = isZoomed ? 0 : Math.max(0, Math.round(below));
    const offset = isZoomed ? 0 : Math.max(0, Math.round(view.offsetTop));
    if (height === keyboard && offset === top) return;

    keyboard = height;
    top = offset;
    page.style.setProperty('--keyboard', `${keyboard}px`);
    page.style.setProperty('--view-top', `${top}px`);
    const field = document.activeElement;
    if (keyboard && field.closest('dialog')) {
      field.scrollIntoView({ block: 'nearest' });
    }
  };
  view.addEventListener('resize', measure);
  view.addEventListener('scroll', measure);
}

// ----------------------------------------------------------------------
// 10. WHO IS LOGGED IN
// ----------------------------------------------------------------------
// The name and the small photo in the header (account-menu.php), after somebody has changed them in
// My account. photo is the address of a new one.
function showInHeader(name, hasPhoto, photo) {
  document.querySelector('.dropdown-header strong').textContent = name;
  const before = document.querySelector('.user-avatar');
  if (!hasPhoto) {
    const letter = [...name][0].toUpperCase();
    before.replaceWith(
      make('span', { class: 'user-avatar user-avatar-initial' }, letter)
    );
  } else if (photo) {
    before.replaceWith(
      make('img', { class: 'user-avatar', src: photo, alt: 'User Avatar' })
    );
  }
}

// ----------------------------------------------------------------------
// 11. HOW MUCH ROOM IS LEFT
// ----------------------------------------------------------------------
// A field for words that ends somewhere (maxlength) would just stop taking letters. Close to the
// end, a line below it says how many are left. Fields with a line of their own have data-counted.
document.addEventListener('input', ({ target: field }) => {
  if (!field.matches('textarea.field[maxlength]:not([data-counted])')) return;
  const letters = field.maxLength - field.textLength;
  let note = field.parentElement.querySelector('.letters-left');
  if (letters > 50) {
    note?.remove();
    return;
  }
  if (!note) {
    note = make('p', { class: 'letters-left', role: 'status' });
    field.after(note);
  }
  note.textContent = `${letters} ${letters === 1 ? 'character' : 'characters'} left`;
});
