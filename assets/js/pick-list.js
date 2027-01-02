/* ==========================================================================
   LISTS THAT LOOK LIKE THE PAGE (pick-list.js), before forms.js
   A select with data-pick gets a field, and a list of ours next to it. With
   data-none it is one to type in, which shows the names that fit: the state and
   the city (includes/locations.php). The select itself stays in the form, out of
   sight: it has the answer that is sent, and the other scripts only know that.
   An option without a value is only the hint in the empty field. With
   data-pick="all" it is a choice like the others: "All Malaysia".
   ========================================================================== */
// Names that somebody may type instead
const ALSO_CALLED = { Melaka: 'Malacca', Penang: 'Pulau Pinang' };

const partsOf = (text) =>
  text
    .toLowerCase()
    .replace(/[\s\p{Pd}'’]+/gu, ' ')
    .trim()
    .split(' ');
// Spaces don't count: a Chinese keyboard writes "pe ra k" until Perak is there
const plainName = (text) => partsOf(text).join('');

// Names that begin like that come first, then those with a word that does, or with these first
// letters: "KL" finds Kuala Lumpur
function namesLike(names, typed) {
  const text = plainName(typed);
  const begins = (name) => plainName(name).startsWith(text);
  const fits = (name) => {
    const words = partsOf(name);
    const initials = words.map(([letter]) => letter).join('');
    return (
      words.some((_, i) => words.slice(i).join('').startsWith(text)) ||
      (text.length > 1 && initials.startsWith(text)) ||
      plainName(ALSO_CALLED[name] ?? '').startsWith(text)
    );
  };
  return [
    ...names.filter(begins),
    ...names.filter((name) => !begins(name) && fits(name)),
  ];
}

// Keeps the list that is open beside its field
let putAgain = null;
window.visualViewport.addEventListener('resize', () => putAgain?.());

// For a part of the page that has come anew, too
function pickLists(root = document) {
  root
    .querySelectorAll('select[data-pick]:not([hidden])')
    .forEach(makePickList);
}

function makePickList(select) {
  const canType = 'none' in select.dataset;
  const isChoice = ({ value }) => value || select.dataset.pick === 'all';
  const hint = [...select.options].find((option) => !isChoice(option));
  const label = document.querySelector(`label[for="${select.id}"]`);
  const field = document.createElement('input');
  const list = document.createElement('ul');
  let marked = -1; // the one that Enter takes

  Object.entries({
    id: `${select.id}Field`, // Safari would offer people for an id with "name"
    class: `${select.className} pick-field`.trim(),
    type: 'text',
    placeholder: hint?.text ?? '',
    autocomplete: 'off', // the browser fills in the list, and the field follows
    autocapitalize: 'words',
    spellcheck: 'false',
    role: 'combobox',
    'aria-autocomplete': canType ? 'list' : 'none',
    'aria-expanded': 'false',
    'aria-controls': `${select.id}List`,
    'aria-describedby': select.getAttribute('aria-describedby'),
    'aria-label': select.getAttribute('aria-label'),
    'aria-required': select.required || null,
  }).forEach(([name, value]) => {
    if (value !== null) field.setAttribute(name, value);
  });
  field.readOnly = !canType; // no keyboard on a phone either

  list.id = `${select.id}List`;
  list.className = 'pick-list';
  list.setAttribute('role', 'listbox');
  list.setAttribute(
    'aria-label',
    label?.textContent ?? select.getAttribute('aria-label')
  );
  list.tabIndex = -1;
  list.hidden = true;

  if (label) label.htmlFor = field.id;
  select.before(field);
  select.after(list);
  select.hidden = true;

  // --- What the field says ---
  const choices = () => [...select.options].filter(isChoice);
  const names = () => choices().map(({ text }) => text);
  const answer = () => choices().find((option) => option.selected)?.text ?? '';

  // While the words in the field aren't the answer, data-typed has them (see
  // stateMistake and cityMistake in forms.js)
  const isTyped = () => 'typed' in select.dataset;

  function showAnswer() {
    delete select.dataset.typed;
    field.value = answer();
    field.disabled = select.disabled;
    close();
  }

  // Other scripts go on using the select: they set it, go to it, empty its form, change its
  // options (another state has other cities), or mark it as wrong
  const plain = Object.getOwnPropertyDescriptor(
    HTMLSelectElement.prototype,
    'value'
  );
  Object.defineProperty(select, 'value', {
    get: plain.get,
    set(value) {
      plain.set.call(select, value);
      showAnswer();
    },
  });
  select.focus = (how) => field.focus(how);
  select.addEventListener('change', showAnswer);
  select.addEventListener('restart', showAnswer);
  select.form?.addEventListener('restart', showAnswer);
  select.form?.addEventListener('reset', () => setTimeout(showAnswer));
  new MutationObserver((changes) => {
    const isMark = ({ attributeName }) => attributeName === 'aria-invalid';
    if (changes.some(isMark)) {
      const isWrong = select.getAttribute('aria-invalid') === 'true';
      if (isWrong) field.setAttribute('aria-invalid', 'true');
      else field.removeAttribute('aria-invalid');
    }
    if (!changes.every(isMark)) showAnswer();
  }).observe(select, {
    attributeFilter: ['disabled', 'aria-invalid'],
    childList: true,
    subtree: true,
  });

  function take(name) {
    const isNew = name !== answer();
    select.value = choices().find(({ text }) => text === name)?.value ?? '';
    // Like a select does it. Typing the same state again ends a mistake, and the city stays.
    if (isNew || canType) {
      select.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (isNew) select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  // --- The names below it ---
  const options = () => [...list.querySelectorAll('[role="option"]')];

  function mark(number) {
    const all = options();
    marked = number;
    all.forEach((option, i) =>
      option.setAttribute('aria-selected', String(i === number))
    );
    const option = all[number];
    if (option) field.setAttribute('aria-activedescendant', option.id);
    else field.removeAttribute('aria-activedescendant');
    // Only the list moves, not the page
    if (!option) return;
    const { offsetTop: top, offsetHeight: height } = option;
    if (top < list.scrollTop) list.scrollTop = top;
    const end = top + height - list.clientHeight;
    if (end > list.scrollTop) list.scrollTop = end;
  }

  function line(text, role) {
    const item = document.createElement('li');
    item.textContent = text;
    item.setAttribute('role', role);
    return item;
  }

  // Below the field, or above it where there is more room, so the page doesn't have to move. A
  // dialog cuts off what is outside of it, and the header covers the top of a page.
  const HEADER = 64;
  const GAP = 14; // to the field, and a little to the edge
  const HEIGHT = 246; // half of the last name shows that there are more

  function putList() {
    const { top, bottom } = field.getBoundingClientRect();
    const sheet = field.closest('.sheet-body')?.getBoundingClientRect();
    const seen = window.visualViewport; // without the keyboard of a phone
    const end = Math.min(
      seen.offsetTop + seen.height,
      sheet?.bottom ?? Infinity
    );
    const above = top - Math.max(seen.offsetTop, sheet?.top ?? HEADER) - GAP;
    const below = end - bottom - GAP;
    const isAbove = below < HEIGHT && above > below;
    list.classList.toggle('is-above', isAbove);
    const room = Math.max(isAbove ? above : below, 120);
    list.style.maxHeight = `${Math.min(room, HEIGHT)}px`;

    // One that is wider than its field stays inside the margin of the page
    list.classList.remove('is-end');
    const { right } = list.getBoundingClientRect();
    const isOut = right > document.documentElement.clientWidth - 16;
    list.classList.toggle('is-end', isOut);
  }

  // All of them, in their groups, or those that fit what is typed
  function open() {
    const typed = isTyped() ? field.value : '';
    const found = typed.trim() ? namesLike(names(), typed) : names();
    const groups = new Map(
      choices().map(({ text, parentElement }) => [text, parentElement.label])
    );
    const lines = [];
    let group;

    found.forEach((name, i) => {
      if (!typed.trim() && groups.get(name) !== group) {
        group = groups.get(name);
        lines.push(line(group, 'presentation'));
      }
      const item = line(name, 'option');
      item.id = `${list.id}${i}`;
      item.classList.toggle('is-chosen', name === answer());
      lines.push(item);
    });
    if (!found.length) {
      lines.push(line(select.dataset.none, 'presentation'));
    }

    list.replaceChildren(...lines);
    const wasHidden = list.hidden;
    list.hidden = false;
    if (wasHidden) putList();
    putAgain = putList;
    list.scrollTop = 0;
    field.setAttribute('aria-expanded', 'true');
    mark(
      typed.trim() ? Math.min(0, found.length - 1) : found.indexOf(answer())
    );
    if (typed.trim()) {
      spoken.textContent = found.length
        ? `${found.length} ${found.length === 1 ? 'name fits' : 'names fit'}`
        : select.dataset.none;
    }
  }

  function close() {
    if (!list.hidden) putAgain = null;
    list.hidden = true;
    field.setAttribute('aria-expanded', 'false');
    mark(-1);
  }

  // Somebody goes on with half a name: enough, if only one fits. Otherwise the words stay, and
  // the line below says that they aren't in the list.
  function settle() {
    if (!isTyped()) return;
    const typed = plainName(field.value);
    const like = typed ? namesLike(names(), typed) : [];
    const same = like.find((name) => plainName(name) === typed);
    if (!typed) take('');
    else if (same || like.length === 1) take(same ?? like[0]);
  }

  // --- Mouse and keyboard ---
  field.addEventListener('click', ({ offsetX }) => {
    const isArrow = offsetX > field.offsetWidth - 44;
    if (!list.hidden && (isArrow || !canType)) {
      close();
      return;
    }
    if (canType && !isTyped()) field.select(); // typing takes the place of the answer
    if (list.hidden) open();
  });
  field.addEventListener('input', () => {
    select.dataset.typed = field.value;
    if (field === document.activeElement) open();
    else settle(); // the browser has filled it in
  });
  field.addEventListener('blur', () => {
    close();
    settle();
  });

  // A short list goes to what begins with the letters, like a select does: "1", or "10"
  let letters = '';
  let pause;
  function jump(letter) {
    clearTimeout(pause);
    pause = setTimeout(() => (letters = ''), 700);
    letters += letter;
    if (list.hidden) open();
    const number = names().findIndex((name) =>
      plainName(name).startsWith(plainName(letters))
    );
    if (number >= 0) mark(number);
  }

  field.addEventListener('keydown', (event) => {
    const count = options().length;
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    // These keys belong to a Chinese keyboard first. Safari says so only with 229.
    if (event.isComposing || event.keyCode === 229) return;
    const isLetter =
      event.key.length === 1 &&
      !event.metaKey &&
      !event.ctrlKey &&
      !event.altKey;
    if (step) {
      event.preventDefault();
      if (list.hidden) open();
      else if (marked < 0) mark(step > 0 ? 0 : count - 1);
      else if (count) mark((marked + step + count) % count);
    } else if (
      event.key === 'Enter' &&
      (!list.hidden || isTyped() || !canType)
    ) {
      event.preventDefault(); // nothing is sent yet, and nobody goes on to the next field
      event.stopPropagation();
      if (!list.hidden && marked >= 0) take(options()[marked].textContent);
      else if (canType) settle();
      else open();
    } else if (event.key === 'Escape' && !list.hidden) {
      event.preventDefault(); // only the list goes, not the dialog around it
      event.stopPropagation();
      close();
    } else if (canType) {
      // The rest is for the field
    } else if (event.key === 'Tab' && !list.hidden && marked >= 0) {
      take(options()[marked].textContent);
    } else if (event.key === ' ' && !letters) {
      event.preventDefault(); // the page would scroll
      if (list.hidden) open();
      else if (marked >= 0) take(options()[marked].textContent);
    } else if (isLetter) {
      event.preventDefault();
      jump(event.key);
    }
  });

  // The field keeps the keyboard
  list.addEventListener('mousedown', (event) => event.preventDefault());
  list.addEventListener('click', ({ target }) => {
    if (target.matches('[role="option"]')) take(target.textContent);
  });

  showAnswer();
}

pickLists();
// After "Back" the browser has put an earlier answer in
window.addEventListener('pageshow', () => {
  document.querySelectorAll('select[data-pick]').forEach((select) => {
    select.dispatchEvent(new Event('restart'));
  });
});
