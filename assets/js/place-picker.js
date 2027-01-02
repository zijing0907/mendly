/* ==========================================================================
   STATE AND CITY: TYPE TO FIND (place-picker.js), before forms.js
   The page comes with two lists (locationFields in includes/locations.php). Here
   each one gets a field to type in, which shows the names that fit. The list
   itself stays in the form, out of sight: it has the answer that is sent, and
   the other scripts only know the list.
   ========================================================================== */
// Names that somebody may type instead
const ALSO_CALLED = { Melaka: 'Malacca', Penang: 'Pulau Pinang' };

// "kuala-l" finds Kuala Lumpur, and so does "KL"
const plainName = (text) =>
  text
    .toLowerCase()
    .replace(/[\s\p{Pd}]+/gu, ' ')
    .trim();
const firstLetters = (name) => name.replace(/(\S)\S*\s*/g, '$1');

// Names that begin like that come first, then those with a word that does
function placesLike(names, typed) {
  const text = plainName(typed);
  const begins = (name) => plainName(name).startsWith(text);
  const fits = (name) =>
    ` ${plainName(name)}`.includes(` ${text}`) ||
    (text.length > 1 && firstLetters(plainName(name)).startsWith(text)) ||
    plainName(ALSO_CALLED[name] ?? '').startsWith(text || '-');
  return [
    ...names.filter(begins),
    ...names.filter((name) => !begins(name) && fits(name)),
  ];
}

document.querySelectorAll('#state, #city').forEach((select) => {
  const label = document.querySelector(`label[for="${select.id}"]`);
  const field = document.createElement('input');
  const list = document.createElement('ul');
  let marked = -1; // the one that Enter takes

  Object.entries({
    id: `${select.id}Field`, // Safari would offer people for an id with "name"
    class: select.className,
    type: 'text',
    placeholder: select.options[0].textContent,
    autocomplete: 'off', // the browser fills in the list, and the field follows
    autocapitalize: 'words',
    spellcheck: 'false',
    role: 'combobox',
    'aria-autocomplete': 'list',
    'aria-expanded': 'false',
    'aria-controls': `${select.id}List`,
    'aria-describedby': select.getAttribute('aria-describedby'),
    'aria-required': 'true',
  }).forEach(([name, value]) => field.setAttribute(name, value));

  list.id = `${select.id}List`;
  list.className = 'place-names';
  list.setAttribute('role', 'listbox');
  list.setAttribute('aria-label', label.textContent);
  list.tabIndex = -1;
  list.hidden = true;

  label.htmlFor = field.id;
  select.before(field);
  select.after(list);
  select.hidden = true;

  // --- What the field says ---
  const names = () =>
    [...select.options].map(({ value }) => value).filter(Boolean);

  // While the words in the field aren't the answer, data-typed has them (see
  // stateMistake and cityMistake in forms.js)
  const isTyped = () => 'typed' in select.dataset;

  function showAnswer() {
    delete select.dataset.typed;
    field.value = select.value;
    field.disabled = select.disabled;
    close();
  }

  select.addEventListener('change', showAnswer);
  select.form.addEventListener('restart', showAnswer);
  window.addEventListener('pageshow', showAnswer);
  // Another state: other cities, or none yet
  new MutationObserver(showAnswer).observe(select, {
    attributeFilter: ['disabled'],
    childList: true,
  });

  function take(name) {
    const isNew = name !== select.value;
    select.value = name;
    showAnswer();
    // Like a list does it. Without "change" the city stays, if the state is the same.
    select.dispatchEvent(new Event('input', { bubbles: true }));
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
  }
  window.visualViewport.addEventListener('resize', () => {
    if (!list.hidden) putList();
  });

  // All of them, in their groups, or those that fit what is typed
  function open() {
    const typed = isTyped() ? field.value : '';
    const found = typed.trim() ? placesLike(names(), typed) : names();
    const groups = new Map(
      [...select.options].map((option) => [
        option.value,
        option.parentElement.label,
      ])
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
      lines.push(item);
    });
    if (!found.length) {
      lines.push(line(select.dataset.none, 'presentation'));
    }

    list.replaceChildren(...lines);
    if (list.hidden) putList();
    list.hidden = false;
    list.scrollTop = 0;
    field.setAttribute('aria-expanded', 'true');
    mark(
      typed.trim() ? Math.min(0, found.length - 1) : found.indexOf(select.value)
    );
    if (typed.trim()) {
      spoken.textContent = found.length
        ? `${found.length} ${found.length === 1 ? 'name fits' : 'names fit'}`
        : select.dataset.none;
    }
  }

  function close() {
    list.hidden = true;
    field.setAttribute('aria-expanded', 'false');
    mark(-1);
  }

  // Somebody goes on with half a name: enough, if only one fits. Otherwise the words stay, and
  // the line below says that they aren't in the list.
  function settle() {
    if (!isTyped()) return;
    const typed = plainName(field.value);
    const like = typed ? placesLike(names(), typed) : [];
    const same = like.find((name) => plainName(name) === typed);
    if (!typed) take('');
    else if (same || like.length === 1) take(same ?? like[0]);
  }

  // --- Mouse and keyboard ---
  field.addEventListener('click', ({ offsetX }) => {
    const isArrow = offsetX > field.offsetWidth - 44;
    if (!list.hidden && isArrow) {
      close();
      return;
    }
    if (!isTyped()) field.select(); // typing takes the place of the answer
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
  field.addEventListener('keydown', (event) => {
    const count = options().length;
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    if (event.isComposing) return;
    if (step) {
      event.preventDefault();
      if (list.hidden) open();
      else if (marked < 0) mark(step > 0 ? 0 : count - 1);
      else if (count) mark((marked + step + count) % count);
    } else if (event.key === 'Enter' && (!list.hidden || isTyped())) {
      event.preventDefault(); // nothing is sent yet
      if (!list.hidden && marked >= 0) take(options()[marked].textContent);
      else settle();
    } else if (event.key === 'Escape' && !list.hidden) {
      event.preventDefault(); // only the list goes, not the dialog around it
      event.stopPropagation();
      close();
    }
  });

  // The field keeps the keyboard
  list.addEventListener('mousedown', (event) => event.preventDefault());
  list.addEventListener('click', ({ target }) => {
    if (target.matches('[role="option"]')) take(target.textContent);
  });

  showAnswer();
});
