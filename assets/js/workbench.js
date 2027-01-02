/* ==========================================================================
   THE ADMIN WORKBENCH (workbench.js): a queue, and the one of it that is open. For Inquiries
   (inquiries.js) and Applications (applications.js), and for whatever else has a queue
   (includes/workbench-queue.php).
   1. What stays in this tab   2. Questions   3. Another address   4. Links and the Back button
   5. Searching and choosing   6. Decisions   7. Leaving   8. Once the page is there
   After header.js, tools.js and sheet.js. Without scripts every link and form loads the page.
   ========================================================================== */
const workbench = document.querySelector('.workbench');
const queue = workbench.querySelector('.queue');
const queueList = workbench.querySelector('.queue-list');
const searchField = workbench.querySelector('#queueSearch [type="search"]');
const caseNow = () => workbench.querySelector('#case');

// There is room for both sides (workbench.css). Otherwise one of them is shown.
const isWide = window.matchMedia('(min-width: 801px) and (min-height: 521px)');

// ----------------------------------------------------------------------
// 1. WHAT STAYS IN THIS TAB
// ----------------------------------------------------------------------
// Until it is closed, also when the page loads again. Not every browser allows it.
function keepHere(name, value) {
  try {
    if (value === null) sessionStorage.removeItem(name);
    else sessionStorage.setItem(name, JSON.stringify(value));
  } catch {
    // It is gone with the page, then
  }
}

function keptHere(name) {
  try {
    return JSON.parse(sessionStorage.getItem(name));
  } catch {
    return null;
  }
}

// What an admin has written and not sent, for each one of the queue. Its field has data-draft.
const pagePath = workbench.dataset.address.split('?')[0];
const DRAFTS = `mendly-drafts-${workbench.dataset.admin}-${pagePath}`;
const drafts = keptHere(DRAFTS) ?? {};

function keepDraft(id, text) {
  if (text.trim()) drafts[id] = text;
  else delete drafts[id];
  keepHere(DRAFTS, drafts);
}

function showDraft() {
  const field = workbench.querySelector('#case [data-draft]');
  const draft = drafts[caseNow().dataset.id];
  if (field && draft) field.value = draft;
}

workbench.addEventListener('input', ({ target }) => {
  if (target.matches('[data-draft]')) {
    keepDraft(caseNow().dataset.id, target.value);
  }
});

// ----------------------------------------------------------------------
// 2. QUESTIONS (includes/ask-sheet.php)
// ----------------------------------------------------------------------
const askSheet = document.getElementById('askSheet');
const [yesButton, noButton] = askSheet.querySelectorAll('.btn');

// Waits for the answer: 'yes', 'no', or '' if somebody only closes it. text can have parts.
function choose({ title, text, yes, no }) {
  askSheet.querySelector('h2').textContent = title;
  askSheet.querySelector('#askText').replaceChildren(...[text].flat());
  yesButton.textContent = yes;
  noButton.textContent = no;
  askSheet.returnValue = '';
  openDialog(askSheet); // sheet.js
  return new Promise((answer) => {
    const give = () => answer(askSheet.returnValue);
    askSheet.addEventListener('close', give, { once: true });
  });
}

[yesButton, noButton].forEach((button) => {
  button.addEventListener('click', () => askSheet.close(button.value));
});

// ----------------------------------------------------------------------
// 3. ANOTHER ADDRESS of this page, without loading everything again
// ----------------------------------------------------------------------
let latest = 0; // the last one that was asked for. An answer to an earlier one is too late.
let isLeaving = false; // and nothing gets lost with it (section 7)

// The address of now with some changes. What is empty isn't part of it.
function addressWith(changes) {
  const address = new URL(workbench.dataset.address, document.baseURI);
  Object.entries(changes).forEach(([name, value]) => {
    if (value) address.searchParams.set(name, value);
    else address.searchParams.delete(name);
  });
  return address.href;
}

const wordsOf = (address) =>
  new URL(address, document.baseURI).searchParams.get('search') ?? '';

// The same for everything in the same queue, whichever one is open
function queueOf(address) {
  const { searchParams } = new URL(address, document.baseURI);
  ['id', 'page'].forEach((name) => searchParams.delete(name));
  return searchParams.toString();
}

// The page as the server shows it there, or null if it didn't come
async function pageAt(address) {
  try {
    const response = await fetch(address, {
      cache: 'no-store',
      signal: AbortSignal.timeout?.(25000),
    });
    if (response.redirected) {
      // Nobody is logged in any more, so the page goes to the login
      isLeaving = true;
      window.location.reload();
      await new Promise(() => {});
    }
    const text = response.ok ? await response.text() : '';
    const page = new DOMParser().parseFromString(text, 'text/html');
    return page.querySelector('#queueRows') && page;
  } catch {
    return null;
  }
}

// Shows another address. For the Back button (step) it is one more ('push'), or it takes the
// place of this one ('replace'), or the button has led to it ('back'). The keyboard goes to the
// first part in focus that can be seen. With stay, nothing scrolls.
async function show(address, options = {}) {
  const { step = 'push', focus = [], stay = false } = options;
  const mine = ++latest;
  workbench.setAttribute('aria-busy', 'true');
  const page = await pageAt(address);
  if (mine !== latest) return;
  workbench.removeAttribute('aria-busy');

  const before = workbench.dataset.address;
  if (!page) {
    const answer = await choose({
      title: 'That didn’t load',
      text: 'Check your connection, then try again.',
      yes: 'Try again',
      no: 'Go back',
    });
    if (answer === 'yes') {
      await show(address, options);
      return;
    }
    // What can be seen is still from before
    window.history.replaceState(window.history.state, '', before);
    queue.querySelector('.queue-filter')?.reset();
    return;
  }

  const fresh = page.querySelector('.workbench');
  const now = fresh.dataset.address;
  if (step === 'push' && now !== before) {
    keepPlace();
    const isAfterQueue = !workbench.classList.contains('is-case');
    window.history.pushState({ isAfterQueue }, '', now);
  } else {
    window.history.replaceState(window.history.state, '', now);
  }

  // The token is a new one if somebody has logged in again meanwhile
  const token = 'meta[name="csrf-token"]';
  document.querySelector(token).content = page.querySelector(token).content;
  ['.admin-menu nav', '#queueTools', '#queueRows', '#case'].forEach((part) =>
    document.querySelector(part).replaceWith(page.querySelector(part))
  );
  pickLists(queue);
  workbench.className = fresh.className;
  workbench.dataset.address = now;
  showDraft();

  const isTyping = document.activeElement === searchField;
  if (!isTyping) searchField.value = wordsOf(now);
  queue.classList.toggle('is-searching', isTyping || wordsOf(now) !== '');

  const isSameQueue = queueOf(now) === queueOf(before);
  if (step === 'back') {
    showPlace();
  } else if (!stay) {
    if (!isSameQueue) queueList.scrollTop = 0;
    window.scrollTo(0, 0);
  }
  markOpenRow();
  focus
    .map((part) => workbench.querySelector(part))
    .find((part) => part?.getClientRects().length)
    ?.focus({ preventScroll: true });

  // For a screen reader: that nothing is there, or how many were found
  const told =
    queue.querySelector('.empty-card h2') ??
    queue.querySelector('.queue-found');
  document.getElementById('queueSaid').textContent =
    isSameQueue || !told ? '' : told.textContent;
}

// Where the queue was scrolled to, for when somebody comes back to it. In a wide window it
// scrolls by itself, and in a small one with the page.
function keepPlace() {
  const place = { list: queueList.scrollTop, page: window.scrollY };
  window.history.replaceState({ ...window.history.state, ...place }, '');
}

function showPlace() {
  queueList.scrollTop = window.history.state?.list ?? 0;
  window.scrollTo(0, window.history.state?.page ?? 0);
}

// The row of what is open. In a small window the queue is only there while nothing is.
function markOpenRow() {
  const isOpen = isWide.matches || workbench.classList.contains('is-case');
  queue.querySelectorAll('.queue-row').forEach((row) => {
    if (isOpen && row.matches(openRow())) {
      row.setAttribute('aria-current', 'true');
      if (isWide.matches) row.scrollIntoView({ block: 'nearest' });
    } else {
      row.removeAttribute('aria-current');
    }
  });
}

const openRow = () => `.queue-row[data-id="${caseNow().dataset.id}"]`;

// ----------------------------------------------------------------------
// 4. LINKS AND THE BACK BUTTON
// ----------------------------------------------------------------------
// What has just happened stays until the next step (say() in tools.js)
const notice = workbench.querySelector('.toasts [role="status"]');

workbench.addEventListener('click', (event) => {
  const link = event.target.closest('a[href]');
  const isHere = link?.pathname === window.location.pathname;
  if (!isHere || !isPlainClick(event)) return;
  event.preventDefault();
  if (isDeciding) return;
  notice.replaceChildren();

  if (link.matches('.queue-row')) {
    show(link.href, { focus: ['#caseTitle'] });
  } else if (link.matches('.queue-more')) {
    const next = queue.querySelectorAll('.queue-item').length + 1;
    show(link.href, {
      step: 'replace',
      focus: [`.queue-item:nth-child(${next}) .queue-row`],
      stay: true,
    });
  } else if (!link.matches('.case-back')) {
    show(link.href, { focus: ['.queue-tabs [aria-current]'] });
  } else if (window.history.state?.isAfterQueue) {
    window.history.back();
  } else {
    show(link.href, { step: 'replace', focus: [openRow(), '#queueTitle'] });
  }
});

window.addEventListener('popstate', () => {
  notice.replaceChildren();
  show(window.location.href, {
    step: 'back',
    focus: ['#caseTitle', openRow(), '#queueTitle'],
  });
});

// ----------------------------------------------------------------------
// 5. SEARCHING AND CHOOSING
// ----------------------------------------------------------------------
const findButton = document.getElementById('queueFind');
let typing;

// In a wide window what is open stays open beside the results
function search() {
  clearTimeout(typing);
  const words = searchField.value.trim();
  if (words === wordsOf(workbench.dataset.address)) return;
  notice.replaceChildren();
  const id = isWide.matches ? caseNow().dataset.id : '';
  show(addressWith({ search: words, page: '', id }), { step: 'replace' });
}

function endSearch() {
  searchField.value = '';
  queue.classList.remove('is-searching');
  findButton.focus();
  search();
}

findButton.addEventListener('click', () => {
  queue.classList.add('is-searching');
  searchField.focus();
});

searchField.addEventListener('input', () => {
  clearTimeout(typing);
  typing = setTimeout(search, 300);
});

searchField.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape') return;
  event.preventDefault();
  endSearch();
});

document.getElementById('queueClear').addEventListener('click', endSearch);

document.getElementById('queueSearch').addEventListener('submit', (event) => {
  event.preventDefault();
  search();
});

workbench.addEventListener('change', ({ target }) => {
  if (target.id !== 'queueFilter') return;
  notice.replaceChildren();
  const changes = { [target.name]: target.value, page: '', id: '' };
  show(addressWith(changes), { focus: ['#queueFilterField'] });
});

// ----------------------------------------------------------------------
// 6. DECISIONS
// ----------------------------------------------------------------------
let isDeciding = false;

// Sends what an admin has decided, and done() goes on once it is saved. Until then nothing else
// can be pressed. If it can't be saved, it says why: late(answer) is what to do if another admin
// was faster, as two { words, act }, and otherwise it can be tried again. unsaved are the words
// for when there is no answer. field is where it was written. Returns what is wrong with the
// fields, or null.
async function decide(fields, options) {
  if (isDeciding) return null;
  isDeciding = true;
  const { button, words, done, late, unsaved } = options;
  const field = options.field ?? workbench.querySelector('#case [data-draft]');
  const others = [...workbench.querySelectorAll('.case-buttons .btn')].filter(
    (one) => one !== button
  );
  const hold = (isOnItsWay) => {
    if (field) field.readOnly = isOnItsWay;
    others.forEach((one) => one.toggleAttribute('inert', isOnItsWay));
  };
  const send = async () => {
    const answer = await askWriting(pagePath, fields); // tools.js
    if (answer.success) await done(answer);
    return answer;
  };

  try {
    while (true) {
      hold(true);
      const answer = await (button ? whileBusy(button, words, send) : send());
      hold(false);
      if (answer.success) return null;
      if (answer.errors) return answer.errors;

      if (answer.isLate) {
        const { title, error: text } = answer;
        const ways = late(answer);
        const [{ words: yes }, { words: no }] = ways;
        const choice = await choose({ title, text, yes, no });
        if (choice) await ways[choice === 'yes' ? 0 : 1].act?.();
        return null;
      }

      // Without words of its own nobody knows what has happened
      const isKnown = answer.status && (answer.title || answer.status < 500);
      const way = answer.way ? [' ', answer.way, '.'] : [];
      const choice = await choose({
        title: answer.title ?? unsaved.title,
        text: isKnown || answer.way ? [answer.error, ...way] : unsaved.text,
        yes: 'Try again',
        no: 'Go back',
      });
      if (choice !== 'yes') return null;
    }
  } finally {
    isDeciding = false;
  }
}

// Ways to go on once somebody else was faster, or Mendly isn't sure
const goToNext = (id) => ({
  words: 'Open the next one',
  act: () =>
    show(addressWith({ next: id, id: '', page: '' }), {
      step: 'replace',
      focus: ['#caseTitle', '#queueTitle'],
    }),
});

const goTo = (id, words) => ({
  words,
  act: () =>
    show(addressWith({ id, page: '' }), {
      step: 'replace',
      focus: ['#caseTitle'],
    }),
});

// After a decision the next one opens. The notice says what has happened, and how to undo it.
async function openNext(id, said, undo = null) {
  await goToNext(id).act();
  say(said, true, undo && { words: 'Undo', act: undo });
}

// After taking a decision back it opens again, because somebody wants to do something about it
async function openAgain(id, said) {
  const isCase = workbench.classList.contains('is-case');
  await show(addressWith({ id, show: '', page: '' }), {
    step: isCase ? 'replace' : 'push',
    focus: ['#caseTitle'],
  });
  say(said);
}

// ----------------------------------------------------------------------
// 7. LEAVING
// ----------------------------------------------------------------------
// A link keeps what was written, because it stays in this tab. Closing the tab doesn't, and
// the browser asks in its own words then.
document.addEventListener('click', ({ target }) => {
  if (!target.closest('a[href]')) return;
  isLeaving = true;
  setTimeout(() => {
    isLeaving = false;
  }, 1000);
});

window.addEventListener('beforeunload', (event) => {
  if (!isLeaving && Object.keys(drafts).length) event.preventDefault();
});

// Nobody else should find it there after somebody has logged out
document
  .querySelector('.admin-user a')
  .addEventListener('click', async (event) => {
    if (!Object.keys(drafts).length || !isPlainClick(event)) return;
    event.preventDefault();
    const { href } = event.currentTarget;
    document.querySelector('#adminMenuButton[aria-expanded="true"]')?.click();
    const answer = await choose({
      title: 'Log out now?',
      text: 'What you’ve written hasn’t been sent, and it will be discarded.',
      yes: 'Keep writing',
      no: 'Discard and log out',
    });
    if (answer === 'yes')
      workbench.querySelector('#case [data-draft]')?.focus();
    if (answer !== 'no') return;
    isLeaving = true;
    keepHere(DRAFTS, null);
    window.location.assign(href);
  });

// ----------------------------------------------------------------------
// 8. ONCE THE PAGE IS THERE
// ----------------------------------------------------------------------
window.history.scrollRestoration = 'manual';
showDraft();
showPlace();
markOpenRow();

isWide.addEventListener('change', markOpenRow);
window.addEventListener('pagehide', keepPlace);

// Back from another page: as it is now, not as it was left
window.addEventListener('pageshow', ({ persisted }) => {
  if (persisted) show(window.location.href, { step: 'back' });
});
