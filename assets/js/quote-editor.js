/* ==========================================================================
   A QUOTE IN THE MAKING (quote-editor.js), for experts on Messages (includes/quote-editor.php)
   In a wide window it stands beside the conversation, on a phone it is a sheet over it. What
   is typed is kept as a draft on the server, so it is there again on another day or device.
   1. Amounts   2. The rows and their sum   3. The time it takes   4. The draft
   5. Opening and closing   6. Sending
   ========================================================================== */
// ----------------------------------------------------------------------
// 1. AMOUNTS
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

const MOST_SEN = 9999999; // in one row: RM 99,999.99

const inRinggit = (sen) =>
  'RM\u00a0' +
  (sen / 100).toLocaleString('en', {
    minimumFractionDigits: sen % 100 ? 2 : 0,
    maximumFractionDigits: 2,
  });

// The page says how it gets the latest state of a request (fresh), and what follows when the
// form comes and goes (onToggle).
function quoteEditor({ fresh, onToggle }) {
  const get = (id) => document.getElementById(id);
  const dialog = get('quoteEditor');
  const form = get('quoteForm');
  const rows = get('quoteRows');
  const add = get('addRow');
  const time = get('repairTime');
  const own = get('ownTime');
  const sendButton = form.querySelector('[type="submit"]');
  const words = () => [...form.querySelectorAll('[name="description[]"]')];
  const amounts = () => [...form.querySelectorAll('[name="amount[]"]')];
  const isNarrow = window.matchMedia('(max-width: 860px)'); // as in messages.css

  let about = null; // the request, as long as the form is open
  let saved = ''; // what the server has of it

  // ----------------------------------------------------------------------
  // 2. THE ROWS AND THEIR SUM
  // ----------------------------------------------------------------------
  let count = 0; // for ids

  function row({ description = '', amount = '' } = {}) {
    count += 1;
    const [wordsError, amountError] = [`words-${count}`, `amount-${count}`];
    const error = (id) =>
      make('p', { class: 'field-error', id, 'aria-live': 'polite' });
    return make(
      'li',
      { class: 'quote-row' },
      make(
        'div',
        { class: 'form-field' },
        make('input', {
          class: 'field',
          type: 'text',
          name: 'description[]',
          value: description,
          maxlength: form.dataset.letters,
          placeholder: 'What you’ll do',
          'aria-label': 'What you’ll do',
          'aria-describedby': wordsError,
          autocomplete: 'off',
          enterkeyhint: 'next',
        }),
        error(wordsError)
      ),
      make(
        'div',
        { class: 'form-field' },
        make(
          'label',
          { class: 'field amount-field' },
          make('span', { 'aria-hidden': 'true' }, 'RM'),
          make('input', {
            type: 'text',
            inputmode: 'decimal',
            name: 'amount[]',
            value: amount,
            maxlength: 12,
            placeholder: '0',
            'aria-label': 'Amount in RM',
            'aria-describedby': amountError,
            autocomplete: 'off',
            enterkeyhint: 'next',
          })
        ),
        error(amountError)
      ),
      make(
        'button',
        {
          type: 'button',
          class: 'remove-row',
          'data-remove': true,
          'aria-label': 'Remove this item',
        },
        icon('circle-x')
      )
    );
  }

  function sumUp() {
    const sum = amounts().reduce(
      (sen, field) => sen + (amountInSen(field.value) || 0),
      0
    );
    get('quoteSum').textContent = inRinggit(sum);
    add.hidden = rows.children.length >= Number(form.dataset.rows);
  }

  add.addEventListener('click', () => {
    rows.append(row());
    changed();
    words().pop().focus();
  });

  // The last one is emptied, so there is always one to fill in
  rows.addEventListener('click', ({ target }) => {
    const its = target.closest('[data-remove]')?.closest('li');
    if (!its) return;
    const next = its.nextElementSibling ?? its.previousElementSibling;
    if (next) its.remove();
    else its.replaceWith(row());
    changed();
    (next ?? rows).querySelector('input').focus();
  });

  // Enter goes on to the next field. A quote is only sent by its button.
  form.addEventListener('keydown', (event) => {
    const { target } = event;
    if (event.key !== 'Enter' || !target.matches('input')) return;
    event.preventDefault();
    if (event.isComposing) return;
    const fields = [
      ...form.querySelectorAll('input, select, textarea, #addRow'),
    ];
    fields
      .slice(fields.indexOf(target) + 1)
      .find((field) => field.offsetParent)
      ?.focus();
  });

  // ----------------------------------------------------------------------
  // 3. THE TIME IT TAKES
  // ----------------------------------------------------------------------
  // One of the usual times, or something else in words. A time that isn't in the list, such as
  // that of the service, gets a place in it.
  function setTime(value) {
    time.querySelector('[data-added]')?.remove();
    if (value && ![...time.options].some((option) => option.value === value)) {
      time.options[0].after(make('option', { 'data-added': true }, value));
    }
    time.value = value;
    own.value = '';
    own.hidden = true;
  }

  time.addEventListener('change', () => {
    own.hidden = time.value !== 'own';
    if (!own.hidden) own.focus();
  });

  // ----------------------------------------------------------------------
  // 4. THE DRAFT
  // ----------------------------------------------------------------------
  let saving = Promise.resolve(); // one after the other, so that the last one counts
  let timer;

  function typed() {
    const fields = new URLSearchParams(new FormData(form));
    fields.set(
      'estimated_duration',
      time.value === 'own' ? own.value : time.value
    );
    return fields;
  }

  const DRAFT = {
    saving: ['Saving…'],
    saved: ['Draft saved', 'check'],
    failed: ['Not saved yet. We’ll keep trying.', 'alert-circle'],
  };

  function showDraft(state) {
    const [text = '', symbol] = DRAFT[state] ?? [];
    const place = get('draftState');
    place.className = `draft-state is-${state}`;
    place.replaceChildren(...[symbol && icon(symbol), text].filter(Boolean));
  }

  function changed() {
    sumUp();
    clearTimeout(timer);
    timer = setTimeout(keep, 800);
  }

  function keep() {
    clearTimeout(timer);
    if (!about || dialog.classList.contains('is-loading')) return;
    const its = about;
    const fields = typed();
    const print = String(fields);
    saving = saving.then(async () => {
      if (print === saved) return;
      showDraft('saving');
      const { success, error, status } = await ask(
        'api/quotation-draft.php',
        fields
      );
      if (success) saved = print;
      if (its !== about) return;
      if (success) {
        showDraft('saved');
      } else if (status === 409) {
        // A newer quote has been sent, or the request doesn't take one any more
        showDraft('');
        failIn(dialog, error);
      } else {
        showDraft('failed');
        timer = setTimeout(keep, 5000);
      }
    });
  }

  form.addEventListener('input', ({ target }) => {
    setError(target, '');
    failIn(dialog, '');
    changed();
  });

  // Somebody leaves the page right after the last letter
  window.addEventListener('pagehide', () => {
    if (!about || dialog.classList.contains('is-loading')) return;
    const fields = typed();
    if (String(fields) === saved) return;
    fields.set(
      'csrf_token',
      document.querySelector('meta[name="csrf-token"]').content
    );
    navigator.sendBeacon('api/quotation-draft.php', fields);
  });

  // ----------------------------------------------------------------------
  // 5. OPENING AND CLOSING
  // ----------------------------------------------------------------------
  function show() {
    if (isNarrow.matches)
      openDialog(dialog); // sheet.js
    else dialog.show();
    onToggle(true);
  }

  // A tablet is turned: the panel becomes a sheet, or the other way round
  isNarrow.addEventListener('change', () => {
    if (!dialog.open) return;
    dialog.close();
    show();
  });

  dialog.addEventListener('close', () => {
    if (dialog.open) return; // it only looks different now
    keep();
    about = null;
    onToggle(false);
  });
  dialog.addEventListener('click', ({ target }) => {
    const isSending = dialog.classList.contains('is-sending');
    if (target.closest('[data-close]') && !isSending) dialog.close();
  });
  dialog.addEventListener('keydown', ({ key }) => {
    if (key === 'Escape' && !dialog.matches(':modal')) dialog.close();
  });

  function open(its) {
    const { person, request } = its;
    const current = request.quotations[request.quotation];
    about = its;
    get('editorTitle').textContent =
      current?.state === 'open'
        ? 'Revise quote'
        : current
          ? 'Create new quote'
          : 'Create quote';
    get('quoteHint').textContent =
      (current?.state === 'open'
        ? `It takes the place of your quote for ${current.total}. `
        : '') + `${person.first} can accept, decline or message you.`;
    dialog
      .querySelector('.sheet-item')
      .replaceChildren(
        make('img', { src: request.photo, alt: '', width: 308, height: 246 }),
        make(
          'div',
          {},
          make('h3', {}, request.item),
          make('p', {}, person.name)
        )
      );
    form.querySelector('[data-first-name]').textContent = person.first;
    form.elements.request_id.value = request.id;
    load();
    show();
    get('editorTitle').focus({ preventScroll: true });
  }

  async function load() {
    const its = about;
    const state = get('editorState');
    dialog.classList.add('is-loading');
    state.replaceChildren('Loading…');
    await saving; // the draft that was just closed
    const { quote, error, status } = await ask(
      `api/quotation-draft.php?request=${its.request.id}`
    );
    if (its !== about) return;
    if (quote) {
      dialog.classList.remove('is-loading');
      state.replaceChildren();
      fill(quote);
    } else if (status === 409 || status === 403) {
      dialog.close();
      say(error, false);
      fresh(its);
    } else {
      const again = make(
        'button',
        { type: 'button', class: 'btn btn-quiet' },
        'Try again'
      );
      again.addEventListener('click', load);
      state.replaceChildren(make('p', {}, error), again);
    }
  }

  function fill({ based_on, is_draft, items, estimated_duration, note }) {
    form.elements.based_on.value = based_on;
    form.elements.note.value = note;
    rows.replaceChildren(...items.map(row));
    setTime(estimated_duration);
    setError(time, '');
    failIn(dialog, '');
    sumUp();
    saved = String(typed());
    showDraft(is_draft ? 'saved' : '');
    // With a keyboard one can start at once
    const isTouch = matchMedia('(pointer: coarse)').matches;
    if (!isTouch && !words()[0].value) words()[0].focus();
  }

  // ----------------------------------------------------------------------
  // 6. SENDING
  // ----------------------------------------------------------------------
  function setError(field, message) {
    const box = field.closest('.form-field');
    const control = box.querySelector('input:not([hidden]), select');
    const place = box.querySelector('.field-error');
    if (!place) return;
    place.textContent = message;
    box.classList.toggle('is-wrong', message !== '');
    if (message) control.setAttribute('aria-invalid', 'true');
    else control.removeAttribute('aria-invalid');
  }

  // What is wrong, under each field. A row that is left empty isn't sent, unless it is the
  // only one. The server checks the same (sentQuotation in includes/lifecycle.php).
  function check() {
    const isEmpty = (i) =>
      !words()[i].value.trim() && !amounts()[i].value.trim();
    const isNothing = words().every((field, i) => isEmpty(i));

    words().forEach((field, i) => {
      const price = amounts()[i];
      const sen = amountInSen(price.value);
      const isLeftOut = isEmpty(i) && !(isNothing && i === 0);
      setError(
        field,
        isLeftOut || field.value.trim() ? '' : 'Please say what this is for.'
      );
      setError(
        price,
        isLeftOut || (sen > 0 && sen <= MOST_SEN)
          ? ''
          : sen > MOST_SEN
            ? `Up to ${inRinggit(MOST_SEN)}`
            : 'For example 45.50'
      );
    });
    const isTimeMissing = !typed().get('estimated_duration').trim();
    setError(
      time,
      isTimeMissing ? 'Please say how long the repair takes.' : ''
    );
    return !form.querySelector('[aria-invalid]');
  }

  const goToMistake = () => form.querySelector('[aria-invalid]')?.focus();

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (dialog.classList.contains('is-sending')) return;
    failIn(dialog, '');
    if (!check()) {
      goToMistake();
      return;
    }

    const its = about;
    clearTimeout(timer);
    const { success, error, errors, status } = await whileBusy(
      sendButton,
      'Sending…',
      async () => {
        await saving; // a draft that is on its way must not come after it
        return ask(form.getAttribute('action'), typed());
      }
    );
    if (success) {
      about = null; // it is no draft any more
      showDraft('');
      dialog.close();
      say(`Your quote was sent to ${its.person.first}.`);
      fresh(its);
    } else if (errors) {
      // The server names a row by its place in the form
      Object.entries(errors).forEach(([name, message]) => {
        const [kind, place] = name.split('-');
        const field = { description: words, amount: amounts }[kind]?.()[place];
        if (field) setError(field, message);
        else if (kind === 'estimated_duration') setError(time, message);
      });
      failIn(dialog, error);
      goToMistake();
    } else if (status === 409) {
      sendAgain(its, error);
    } else {
      failIn(dialog, error);
    }
  });

  // Sent from another tab in the meantime, or the request has moved on. What was typed stays,
  // and can take the place of the newer quote.
  async function sendAgain(its, error) {
    fresh(its);
    const { quote } = await ask(
      `api/quotation-draft.php?request=${its.request.id}`
    );
    if (its !== about) return;
    if (quote) {
      form.elements.based_on.value = quote.based_on;
      failIn(
        dialog,
        `${error} If this one should take its place, send it now.`
      );
    } else {
      about = null;
      dialog.close();
      say(error, false);
    }
  }

  return {
    open,
    close: () => dialog.close(),
    get about() {
      return about;
    },
  };
}
