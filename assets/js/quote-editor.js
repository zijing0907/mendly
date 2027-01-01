/* ==========================================================================
   A QUOTE IN THE MAKING (quote-editor.js), for experts on Requests and on Messages
   (includes/quote-editor.php). On Requests it is a dialog. In Messages it stands beside the
   conversation if the window is wide. What is typed is kept as a draft on the server, so it is
   there again on another day or device.
   1. Amounts   2. The rows and their sum   3. The time it takes   4. The draft
   5. Opening and closing   6. Sending
   After tools.js, sheet.js and request-dialogs.js.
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

// The page says how it gets the latest state of a request (fresh), how a request is declined
// (refuse), when there is a place for the form in the page (isPanel, a media query), and what
// follows when it comes and goes (onToggle).
function quoteEditor({ fresh, refuse, isPanel = null, onToggle = () => {} }) {
  const get = (id) => document.getElementById(id);
  const dialog = get('quoteEditor');
  const form = get('quoteForm');
  const rows = get('quoteRows');
  const add = get('addRow');
  const time = listWithOwn(get('repairTime'), get('ownTime')); // request-dialogs.js
  const sendButton = form.querySelector('[type="submit"]');
  const amounts = () => [...form.querySelectorAll('[name="amount[]"]')];
  const fieldsOf = (row) => [...row.querySelectorAll('input')];

  let about = null; // the request, as long as the form is open
  let start = ''; // how the form began
  let saved = ''; // what the server has of it
  let isOldDraft = false; // did it begin with a draft?

  // ----------------------------------------------------------------------
  // 2. THE ROWS AND THEIR SUM
  // ----------------------------------------------------------------------
  let count = 0; // for ids

  function row({ description = '', amount = '' } = {}) {
    count += 1;
    const error = `row-error-${count}`;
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
          placeholder: 'For example new zip',
          'aria-label': 'What you’ll do',
          'aria-describedby': error,
          autocomplete: 'off',
          enterkeyhint: 'next',
        })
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
            'aria-label': 'Price in RM',
            'aria-describedby': error,
            autocomplete: 'off',
            enterkeyhint: 'next',
          })
        )
      ),
      make(
        'button',
        {
          type: 'button',
          class: 'remove-row',
          'data-remove': true,
          'aria-label': 'Remove this item',
        },
        icon('trash')
      ),
      make('p', { class: 'field-error', id: error, 'aria-live': 'polite' })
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
    rows.lastElementChild.querySelector('input').focus();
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
  // that of the service, gets a place in it (listWithOwn in request-dialogs.js).
  const timeBox = get('repairTime').closest('.form-field');

  function setTimeError(text) {
    showError(timeBox, text);
    [get('repairTime'), get('ownTime')].forEach((field) => mark(field, text));
  }

  // ----------------------------------------------------------------------
  // 4. THE DRAFT
  // ----------------------------------------------------------------------
  // Saved one after the other, so that the last one counts. Each says what became of it.
  let saving = Promise.resolve({ success: true });
  let timer;

  const isLoading = () => dialog.classList.contains('is-loading');

  function typed() {
    const fields = new URLSearchParams(new FormData(form));
    fields.set('estimated_duration', time.value);
    return fields;
  }

  const saveDraft = (fields) => ask('api/quotation-draft.php', fields, true);
  const removeDraft = ({ request }) =>
    saveDraft({ request_id: request.id, delete: 1 });

  // It is only mentioned when it doesn't work
  function tellDraft(text) {
    get('draftState').replaceChildren(
      ...(text ? [icon('alert-circle'), text] : [])
    );
  }

  function changed() {
    sumUp();
    clearTimeout(timer);
    timer = setTimeout(keep, 800);
  }

  function keep() {
    clearTimeout(timer);
    if (!about || isLoading()) return saving;
    const its = about;
    const fields = typed();
    const print = String(fields);
    // Somebody has taken everything back that they typed: then there is no draft either
    const isNothing = !isOldDraft && print === start;
    saving = saving.then(async () => {
      if (print === saved) return { success: true };
      const answer = await (isNothing ? removeDraft(its) : saveDraft(fields));
      const { success, error, status } = answer;
      if (success) saved = print;
      if (its !== about) return answer;
      if (success) {
        tellDraft('');
      } else if (status === 409) {
        // A newer quote has been sent, or the request doesn't take one any more
        tellDraft('');
        tellTrouble(error);
      } else {
        tellDraft('Not saved yet. We’ll keep trying.');
        timer = setTimeout(keep, 5000);
      }
      return answer;
    });
    return saving;
  }

  form.addEventListener('input', ({ target }) => {
    const its = target.closest('.quote-row');
    if (its) setRowError(its, '');
    else if (timeBox.contains(target)) setTimeError('');
    tellTrouble('');
    changed();
  });

  // Somebody leaves the page right after the last letter
  window.addEventListener('pagehide', () => {
    if (!about || isLoading()) return;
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
  const keepDialog = get('keepDialog');
  const keepForm = get('keepForm');

  function show() {
    if (isPanel?.matches) dialog.show();
    else openDialog(dialog, () => leave()); // sheet.js. leave() closes it by itself.
    onToggle(true);
  }

  // A tablet is turned: the panel becomes a sheet, or the other way round
  isPanel?.addEventListener('change', () => {
    if (!dialog.open) return;
    dialog.close();
    show();
  });

  // Somebody closes it. With something in it that the customer hasn't got, there is a question
  // first.
  function leave() {
    if (dialog.classList.contains('is-sending')) return;
    const isUnsent = !isLoading() && (isOldDraft || String(typed()) !== start);
    if (!isUnsent) {
      dialog.close();
      return;
    }
    setNames(keepDialog, about.person);
    openDialog(keepDialog);
    dialog.classList.add('is-behind');
  }

  // A question stands in the place of the form, not on top of it
  [keepDialog, get('refuseDialog')].forEach((question) =>
    question.addEventListener('close', () =>
      dialog.classList.remove('is-behind')
    )
  );

  keepForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (keepDialog.classList.contains('is-sending')) return;
    failIn(keepDialog, '');
    const { success, error, status } = await whileBusy(
      keepForm.querySelector('[type="submit"]'),
      'Saving…',
      keep
    );
    if (success) {
      keepDialog.close();
      dialog.close();
      say('Your draft is saved.');
    } else if (status === 409) {
      keepDialog.close(); // the form says what has happened
    } else {
      failIn(keepDialog, error);
    }
  });

  get('deleteDraft').addEventListener('click', async ({ currentTarget }) => {
    if (keepDialog.classList.contains('is-sending')) return;
    failIn(keepDialog, '');
    clearTimeout(timer);
    const { success, error } = await whileBusy(
      currentTarget,
      'Deleting…',
      async () => {
        await saving; // a draft that is on its way must not come after it
        return removeDraft(about);
      }
    );
    if (!success) {
      failIn(keepDialog, error);
      return;
    }
    about = null;
    keepDialog.close();
    dialog.close();
    say('Your draft is deleted.');
  });

  // Closed in any way, such as for another conversation: what is in it stays as a draft
  dialog.addEventListener('close', () => {
    if (dialog.open) return; // it only looks different now
    keep();
    about = null;
    onToggle(false);
  });
  dialog.addEventListener('click', ({ target }) => {
    if (target.closest('[data-close]') && !dialog.matches(':modal')) leave();
  });
  dialog.addEventListener('keydown', ({ key }) => {
    if (key === 'Escape' && !dialog.matches(':modal')) leave();
  });

  // They can't take this one. Once the customer knows, there is nothing left to write.
  get('editorNo').addEventListener('click', () => {
    if (dialog.classList.contains('is-sending')) return;
    refuse(about, () => {
      about = null;
      dialog.close();
    });
    dialog.classList.add('is-behind');
  });

  function open(its) {
    const { person, request } = its;
    about = its;
    get('editorTitle').textContent = request.quotation
      ? 'Change quote'
      : 'Write quote';
    dialog
      .querySelector('.sheet-item')
      .replaceChildren(
        make('img', { src: request.photo, alt: '', width: 308, height: 218 }),
        make(
          'div',
          {},
          make('h3', {}, request.item),
          make('p', {}, person.name),
          request.words && make('p', { class: 'item-words' }, request.words)
        )
      );
    get('repairTimeNote').textContent = request.needed
      ? `${person.first} needs it by ${request.needed}.`
      : '';
    setNames(dialog, person);
    form.elements.request_id.value = request.id;
    rows.replaceChildren(row()); // it keeps its height until the draft is there
    dialog.querySelector('.sheet-body').scrollTop = 0;
    load();
    show();
    get('editorTitle').focus({ preventScroll: true });
  }

  async function load() {
    const its = about;
    const state = get('editorState');
    dialog.classList.add('is-loading');
    tellTrouble('');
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
    time.value = estimated_duration;
    setTimeError('');
    tellDraft('');
    sumUp();
    start = saved = String(typed());
    isOldDraft = is_draft;
    // With a keyboard one can start at once
    const isTouch = matchMedia('(pointer: coarse)').matches;
    const [first] = fieldsOf(rows);
    if (!isTouch && !first.value) first.focus({ preventScroll: true });
  }

  // ----------------------------------------------------------------------
  // 6. SENDING
  // ----------------------------------------------------------------------
  function mark(field, isWrong) {
    field.closest('.form-field').classList.toggle('is-wrong', Boolean(isWrong));
    if (isWrong) field.setAttribute('aria-invalid', 'true');
    else field.removeAttribute('aria-invalid');
  }

  const showError = (box, text) =>
    (box.querySelector('.field-error').textContent = text);

  // What is wrong stands below the row: in its words (0), its price (1) or both
  function setRowError(its, text, wrong = [0, 1]) {
    showError(its, text);
    fieldsOf(its).forEach((field, i) => mark(field, text && wrong.includes(i)));
  }

  // A row that is left empty isn't sent, unless it is the only one. The server checks the same
  // (sentQuotation in includes/lifecycle.php).
  function check() {
    const all = [...rows.children];
    const isEmpty = (its) => fieldsOf(its).every(({ value }) => !value.trim());
    const isNothing = all.every(isEmpty);

    all.forEach((its, i) => {
      const [text, price] = fieldsOf(its).map(({ value }) => value.trim());
      const sen = amountInSen(price);
      if (isEmpty(its)) {
        const isMissing = isNothing && i === 0;
        setRowError(its, isMissing ? 'Add what you’ll do, and its price.' : '');
      } else if (!text) {
        setRowError(its, 'Say what this price is for.', [0]);
      } else if (!price) {
        const name = text.length > 40 ? 'this' : `“${text}”`;
        setRowError(its, `Add a price for ${name}.`, [1]);
      } else if (!(sen > 0)) {
        setRowError(its, 'Enter a price such as 45 or 45.50.', [1]);
      } else if (sen > MOST_SEN) {
        setRowError(its, `A price can be up to ${inRinggit(MOST_SEN)}.`, [1]);
      } else {
        setRowError(its, '');
      }
    });
    setTimeError(time.value ? '' : 'Choose how long it will take.');
    return !form.querySelector('[aria-invalid]');
  }

  const goToMistake = () =>
    form.querySelector('[aria-invalid]:not([hidden])')?.focus();

  // What went wrong, at the top of the form. Everything is still there, and the same button
  // tries it again.
  function tellTrouble(title, text = '') {
    const box = get('editorTrouble');
    dialog.classList.toggle('has-trouble', Boolean(title));
    sendButton.textContent = title ? 'Try again' : 'Send quote';
    if (!title && !box.hasChildNodes()) return;
    box.replaceChildren(
      ...(title
        ? [
            icon('alert-circle'),
            make('h3', {}, title),
            text && make('p', {}, text),
          ].filter(Boolean)
        : [])
    );
    if (title) dialog.querySelector('.sheet-body').scrollTop = 0;
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (dialog.classList.contains('is-sending')) return;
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
        return ask(form.getAttribute('action'), typed(), true);
      }
    );
    if (success) {
      about = null; // it is no draft any more
      dialog.close();
      say(`Your quote was sent to ${its.person.first}.`);
      fresh(its);
    } else if (errors) {
      // The server names a row by its place in the form
      tellTrouble('');
      Object.entries(errors).forEach(([name, message]) => {
        const [kind, place] = name.split('-');
        const its = rows.children[place];
        if (its) setRowError(its, message, [kind === 'amount' ? 1 : 0]);
        else if (kind === 'estimated_duration') setTimeError(message);
        else tellTrouble(message);
      });
      goToMistake();
    } else if (status === 409) {
      sendAgain(its, error);
    } else if (!status || status >= 500) {
      tellTrouble(
        'Your quote wasn’t sent',
        'Nothing is lost. Check your connection.'
      );
    } else {
      tellTrouble('Your quote wasn’t sent', error);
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
      tellTrouble(error, 'If this one should take its place, send it again.');
    } else {
      about = null;
      dialog.close();
      say(error, false);
    }
  }

  return { open, leave, close: () => dialog.close() };
}
