/* ==========================================================================
   THE DIALOGS OF A REPAIR (request-dialogs.js)
   On Messages, My requests and Requests, for customers and experts
   (includes/request-dialogs.php). Everything they show comes from the request as the server
   last described it (requestForPage() in includes/messages.php): about is { role, person,
   request }.
   1. What became of a quote or an arrangement   2. The item, and a list with "something else"
   3. A quote   4. Arrange collection   5. An arrangement   6. The next step of an expert
   7. The no of an expert
   After tools.js and sheet.js.
   ========================================================================== */
// ----------------------------------------------------------------------
// 1. WHAT BECAME OF A QUOTE OR AN ARRANGEMENT
// ----------------------------------------------------------------------
const FATES = {
  accepted: 'Accepted',
  declined: 'Declined',
  replaced: 'Replaced',
  closed: 'No longer valid',
};

const fateOf = ({ state }, first) =>
  pill(
    FATES[state] ?? `Waiting for ${first}`,
    state === 'accepted' ? 'is-green' : ''
  );

const stateOf = ({ state, words }) =>
  pill(words, ['confirmed', 'sent'].includes(state) ? 'is-green' : '');

// ----------------------------------------------------------------------
// 2. THE ITEM AT THE TOP, AND A LIST WITH "SOMETHING ELSE"
// ----------------------------------------------------------------------
function showItem(dialog, { person, request }, words, mark) {
  dialog
    .querySelector('.sheet-item')
    .replaceChildren(
      make('img', { src: request.photo, alt: '', width: 308, height: 246 }),
      make('div', {}, make('h3', {}, request.item), make('p', {}, words), mark)
    );
  setNames(dialog, person);
}

const setNames = (dialog, { first }) =>
  dialog
    .querySelectorAll('[data-first-name]')
    .forEach((place) => (place.textContent = first));

// The last choice of a list ("own") opens a field for something that isn't in it. A value that
// was typed earlier gets a place in the list.
function listWithOwn(list, own) {
  list.addEventListener('change', () => {
    own.hidden = list.value !== 'own';
    if (!own.hidden) own.focus();
  });
  return {
    get value() {
      return (list.value === 'own' ? own.value : list.value).trim();
    },
    set value(text) {
      list.querySelector('[data-added]')?.remove();
      if (text && ![...list.options].some((one) => one.value === text)) {
        list.options[0].after(make('option', { 'data-added': true }, text));
      }
      list.value = text;
      own.value = '';
      own.hidden = true;
    },
  };
}

// The page says how it gets the latest state of a request (fresh: about => about, or null if
// it isn't there any more), and on Messages where somebody can write to the other one (write).
function requestDialogs({ fresh, write = null }) {
  const get = (id) => document.getElementById(id);
  const quoteDialog = get('quoteDialog');
  const collectionDialog = get('collectionDialog');
  const planDialog = get('planDialog');
  const isSending = (dialog) => dialog.classList.contains('is-sending');

  const messageLink = ({ person, request }) =>
    make(
      'a',
      {
        class: 'btn btn-quiet',
        href: `pages/messages.php?request=${request.id}`,
        'data-write': true,
      },
      icon('message'),
      make('span', {}, `Message ${person.first}`)
    );

  const button = (name, words, look = 'btn btn-main') =>
    make(
      'button',
      { type: 'button', class: look, [`data-${name}`]: true },
      words
    );

  const problem = () =>
    make('p', { class: 'message message-error', role: 'alert', hidden: true });

  // On Messages the conversation is there already: the dialog makes way for it
  if (write) {
    [quoteDialog, planDialog].forEach((dialog) =>
      dialog.addEventListener('click', (event) => {
        if (!event.target.closest('[data-write]') || !isPlainClick(event)) {
          return;
        }
        event.preventDefault();
        dialog.close();
        write();
      })
    );
  }

  // The server says no, because something has changed in the meantime. The dialog goes on with
  // what is there now (again), or makes way for what the page shows.
  async function catchUp(dialog, about, error, again) {
    const latest = await fresh(about);
    if (dialog.open && latest && again(latest)) {
      failIn(dialog, error);
    } else {
      dialog.close();
      say(error, false);
    }
  }

  // ----------------------------------------------------------------------
  // 3. A QUOTE
  // ----------------------------------------------------------------------
  // The customer reviews the one that waits for an answer. Any other can be looked up.
  const declineDialog = get('declineDialog');
  const declineForm = get('declineForm');
  let reviewed; // { about, quote }

  function showQuote(about, number) {
    const { role, person, request } = about;
    const quote = request.quotations[number];
    if (!quote) return;
    const { first } = person;
    const isCustomer = role === 'customer';
    const isReview = isCustomer && quote.state === 'open';
    reviewed = { about, quote };

    get('quoteTitle').textContent = isReview ? 'Review quote' : 'Quote details';
    showItem(
      quoteDialog,
      about,
      isCustomer ? `${request.service}, ${person.name}` : person.name,
      !isReview && fateOf(quote, first)
    );

    const parts = [
      // A quote from before there were parts only has its total
      quote.items.length > 0 && [
        make('h3', { class: 'sheet-title' }, 'Repair breakdown'),
        facts(quote.items, 'quote-parts'),
      ],
      make(
        'p',
        { class: 'quote-total' },
        make('span', {}, 'Total quote'),
        ' ',
        make('strong', {}, quote.total)
      ),
      facts([
        ['Previous quote', quote.previous],
        ['Estimated repair time', quote.time],
        ['Payment', `Arrange payment with ${first}`],
      ]),
      quote.note &&
        words(isCustomer ? `Note from ${first}` : 'Your note', quote.note),
      quote.reason &&
        words(
          isCustomer ? 'Why you declined it' : `Why ${first} declined it`,
          quote.reason
        ),
      isReview &&
        make(
          'p',
          { class: 'quote-note' },
          'No payment is taken when you accept.'
        ),
      problem(),
      make(
        'div',
        { class: 'sheet-actions' },
        isReview && button('accept', `Accept quote for ${quote.total}`),
        messageLink(about),
        isReview && button('decline', 'Decline quote', 'text-button')
      ),
    ];
    get('quoteParts').replaceChildren(...parts.flat().filter(Boolean));
    openDialog(quoteDialog);
  }

  const words = (title, text) =>
    make(
      'div',
      { class: 'quote-words' },
      make('h3', {}, title),
      make('p', {}, text)
    );

  async function answer(pressed, busy, fields) {
    const { about, quote } = reviewed;
    const { request, person } = about;
    const dialog = pressed.closest('dialog');
    const { success, error, status } = await whileBusy(pressed, busy, () =>
      ask('api/answer-quotation.php', {
        request_id: request.id,
        quotation_id: quote.id,
        ...fields,
      })
    );
    if (success) {
      declineDialog.close();
      quoteDialog.close();
      say(
        fields.answer === 'accept'
          ? `Quote accepted. ${person.first} can start your repair now.`
          : `Quote declined. ${person.first} can send you a new one.`
      );
      fresh(about);
    } else if (status === 409) {
      // The quote isn't the latest any more, or the request has moved on
      declineDialog.close();
      catchUp(quoteDialog, about, error, (latest) => {
        const isOpen = latest.request.state === 'quoted';
        if (isOpen) showQuote(latest, latest.request.quotation);
        return isOpen;
      });
    } else {
      failIn(dialog, error);
    }
  }

  quoteDialog.addEventListener('click', ({ target }) => {
    if (isSending(quoteDialog)) return;
    const accept = target.closest('[data-accept]');
    if (accept) {
      failIn(quoteDialog, '');
      answer(accept, 'Accepting…', { answer: 'accept' });
    } else if (target.closest('[data-decline]')) {
      declineForm.reset();
      setNames(declineDialog, reviewed.about.person);
      openDialog(declineDialog);
    }
  });

  declineForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    if (isSending(declineDialog)) return;
    failIn(declineDialog, '');
    answer(declineForm.querySelector('.btn-main'), 'Declining…', {
      answer: 'decline',
      reason: declineForm.elements.reason.value,
    });
  });

  // ----------------------------------------------------------------------
  // 4. ARRANGE COLLECTION
  // ----------------------------------------------------------------------
  // Both can propose how the item gets back, and change what they had arranged
  const collectionForm = get('collectionForm');
  const { method, preferred_date: date, message } = collectionForm.elements;
  let planned; // { about, key }: whose form this is, and which arrangement it knows
  let written = ''; // the message as this script wrote it
  let sent = {}; // what was sent last, and its key

  const METHODS = {
    customer: {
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
        chat: (name) =>
          `${name} will confirm the delivery arrangements in chat.`,
        payment: (name) =>
          `Agree on payment and any courier fee directly with ${name}.`,
        message: (name, item, day) =>
          `Hi ${name}, I’d like to arrange courier delivery for my ${item}${day ? ` on ${day}` : ''}. ` +
          'Could you confirm the delivery fee and estimated arrival date?',
      },
    },
    expert: {
      pick_up: {
        date: 'Preferred pickup date',
        chat: (name) =>
          `${name} can confirm this in chat, or suggest something else.`,
        payment: (name) => `Arrange payment directly with ${name}.`,
        message: (name, item, day) =>
          day
            ? `Hi ${name}, your ${item} is ready. You could collect it on ${day}. What time would work for you?`
            : `Hi ${name}, your ${item} is ready to be collected. What day and time would work for you?`,
      },
      courier: {
        date: 'Preferred delivery date',
        chat: (name) =>
          `${name} can confirm this in chat, or suggest something else.`,
        payment: (name) =>
          `Agree on payment and any courier fee directly with ${name}.`,
        message: (name, item, day) =>
          `Hi ${name}, your ${item} is ready. I could send it to you by courier${day ? ` on ${day}` : ''}. ` +
          'Would that work for you, and what address should it go to?',
      },
    },
  };

  // The words that belong to the method and the date. A message that somebody has changed
  // stays as it is.
  function describe() {
    const { role, person, request } = planned.about;
    const its = METHODS[role][method.value];
    const day =
      date.value &&
      new Date(date.value).toLocaleDateString('en-GB', {
        timeZone: 'UTC',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
      });
    get('dateWords').textContent = its.date;
    get('chatNote').textContent = its.chat(person.first);
    get('paymentNote').textContent = its.payment(person.first);
    if (['', written].includes(message.value)) {
      written = its.message(person.first, request.item, day);
      message.value = written;
    }
  }
  method.forEach((choice) => choice.addEventListener('change', describe));
  date.addEventListener('input', describe);

  // Closed and opened again for the same arrangement, everything is still there. A change
  // starts with what they had.
  function collect(about) {
    const { person, request } = about;
    const plan = request.arrangements[request.arrangement];
    const key = `${request.id}-${request.arrangement}`;
    if (planned?.key !== key) {
      collectionForm.reset(); // date-picker.js shows the empty date
      written = '';
      message.value = '';
      showMistakes({});
      if (plan) {
        method.value = plan.method;
        if (plan.date >= date.min) date.value = plan.date;
      }
    }
    planned = { about, key };
    get('collectionTitle').textContent = plan
      ? 'Change arrangement'
      : 'Arrange collection';
    showItem(
      collectionDialog,
      about,
      person.name,
      make(
        'p',
        { class: `badge badge-${request.look}` },
        icon(request.icon),
        request.badge
      )
    );
    describe();
    openDialog(collectionDialog);
  }

  function showMistakes({ preferred_date: day = '', message: text = '' }) {
    get('preferred_date_error').textContent = day;
    get('message_error').textContent = text;
    if (text) message.focus();
    else if (day) date.focus();
  }

  collectionForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(collectionDialog)) return;
    failIn(collectionDialog, '');
    if (!message.value.trim()) {
      showMistakes({ message: 'Please write a short message.' });
      return;
    }

    // Another try of the same has the same key, so it can't arrive twice
    const { about } = planned;
    const fields = {
      step: 'propose',
      request_id: about.request.id,
      based_on: about.request.arrangement ?? 0,
      method: method.value,
      preferred_date: date.value,
      message: message.value,
    };
    const content = JSON.stringify(fields);
    if (content !== sent.content) sent = { content, key: newSendKey() };

    const { success, error, errors, status } = await whileBusy(
      collectionForm.querySelector('[type="submit"]'),
      'Sending…',
      () => ask('api/arrange-collection.php', { ...fields, send_key: sent.key })
    );
    if (success) {
      planned = null; // the next time it starts anew
      sent = {};
      collectionDialog.close();
      say(`Your message was sent to ${about.person.first}.`);
      fresh(about);
    } else if (errors) {
      showMistakes(errors);
    } else if (status === 409) {
      // It isn't ready for collection any more, or the other one was faster. What was written
      // stays in the form, and what is new comes first.
      const latest = await fresh(about);
      const number = latest?.request.arrangement;
      collectionDialog.close();
      if (latest?.request.state === 'ready' && number) {
        planned = { about: latest, key: `${latest.request.id}-${number}` };
        showPlan(latest, number);
        failIn(planDialog, error);
      } else {
        say(error, false);
      }
    } else {
      failIn(collectionDialog, error);
    }
  });

  // ----------------------------------------------------------------------
  // 5. AN ARRANGEMENT
  // ----------------------------------------------------------------------
  // The one that counts can be confirmed by the one who didn't propose it, and changed by both
  // until the courier has the item. Older ones can be looked up.
  let shown; // { about, plan }

  function showPlan(about, number) {
    const { role, person, request } = about;
    const plan = request.arrangements[number];
    if (!plan) return;
    const { first } = person;
    const { state, mine } = plan;
    const isCourier = plan.method === 'courier';
    const isCurrent =
      request.state === 'ready' && plan.id === request.arrangement;
    const canConfirm = isCurrent && state === 'proposed' && !mine;
    const canChange = isCurrent && ['proposed', 'confirmed'].includes(state);
    const hasCourier =
      isCurrent &&
      role === 'expert' &&
      isCourier &&
      ['confirmed', 'sent'].includes(state);
    shown = { about, plan };

    showItem(planDialog, about, person.name, stateOf(plan));
    get('planParts').replaceChildren(
      facts([
        ['Collection', plan.name],
        [METHODS[role][plan.method].date, plan.day ?? 'To be agreed in chat'],
        ['Suggested by', mine ? 'You' : first],
        ['Courier', plan.courier],
        ['Tracking number', plan.number],
        ['Payment', `Arrange payment with ${first}`],
        ['Courier fee', isCourier && `Agree on it with ${first}`],
      ]),
      problem(),
      make(
        'div',
        { class: 'sheet-actions' },
        canConfirm && button('confirm', `Confirm ${plan.name.toLowerCase()}`),
        hasCourier &&
          button(
            'courier',
            state === 'sent' ? 'Correct courier details' : 'Mark as sent',
            state === 'sent' ? 'btn btn-quiet' : 'btn btn-main'
          ),
        messageLink(about),
        canChange &&
          button(
            'change',
            canConfirm ? 'Suggest a change' : 'Change arrangement',
            'text-button'
          )
      )
    );
    openDialog(planDialog);
  }

  // What the page shows now, if the item is still waiting to be collected
  const showLatest = (latest) => {
    const { state, arrangement } = latest.request;
    if (state !== 'ready' || !arrangement) return false;
    showPlan(latest, arrangement);
    return true;
  };

  planDialog.addEventListener('click', async ({ target }) => {
    const confirm = target.closest('[data-confirm]');
    if (isSending(planDialog)) return;
    if (target.closest('[data-change]')) {
      planDialog.close();
      collect(shown.about);
    } else if (target.closest('[data-courier]')) {
      openCourier();
    } else if (confirm) {
      failIn(planDialog, '');
      const { about, plan } = shown;
      const { success, error, status } = await whileBusy(
        confirm,
        'Confirming…',
        () =>
          ask('api/arrange-collection.php', {
            step: 'confirm',
            request_id: about.request.id,
            based_on: plan.id,
          })
      );
      if (success) {
        planDialog.close();
        say(`We’ve told ${about.person.first} that this works for you.`);
        fresh(about);
      } else if (status === 409) {
        catchUp(planDialog, about, error, showLatest);
      } else {
        failIn(planDialog, error);
      }
    }
  });

  // --- The expert says which courier has it, and can correct that later ---
  const courierDialog = get('courierDialog');
  const courierForm = get('courierForm');
  const courierSave = courierForm?.querySelector('[type="submit"]');
  const tracking = get('tracking_number');
  const courier =
    courierForm && listWithOwn(get('courierList'), get('courier_name'));

  function openCourier() {
    const { about, plan } = shown;
    const isSent = plan.state === 'sent';
    get('courierTitle').textContent = isSent
      ? 'Courier details'
      : 'Have you sent it?';
    courierSave.textContent = isSent ? 'Save details' : 'Mark as sent';
    courier.value = plan.courier ?? '';
    tracking.value = plan.number ?? '';
    markFields(courierForm, {});
    setNames(courierDialog, about.person);
    openDialog(courierDialog);
  }

  // From a list of requests, without the arrangement before it
  function send(about) {
    const { arrangements, arrangement } = about.request;
    shown = { about, plan: arrangements[arrangement] };
    openCourier();
  }

  // What is wrong, below each field: its id => the words. They go as soon as it is changed.
  function markFields(form, errors) {
    form.querySelectorAll('.field-error').forEach((place) => {
      const words = errors[place.id.replace(/_error$/, '')] ?? '';
      const box = place.closest('.form-field');
      place.textContent = words;
      box.classList.toggle('is-wrong', words !== '');
      box.querySelectorAll('.field').forEach((field) => {
        if (words) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
      });
    });
    form
      .querySelector('[aria-invalid]:not([hidden])')
      ?.focus({ preventScroll: true });
  }

  function unmark({ target }) {
    const box = target.closest('.form-field.is-wrong');
    if (!box) return;
    box.classList.remove('is-wrong');
    box.querySelector('.field-error').textContent = '';
    box
      .querySelectorAll('.field')
      .forEach((field) => field.removeAttribute('aria-invalid'));
  }
  courierForm?.addEventListener('input', unmark);

  courierForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(courierDialog)) return;
    failIn(courierDialog, '');
    const fields = {
      courier_name: courier.value,
      tracking_number: tracking.value.trim(),
    };
    const missing = {
      ...(!fields.courier_name && { courier_name: 'Choose the courier.' }),
      ...(!fields.tracking_number && {
        tracking_number: 'Enter the tracking number.',
      }),
    };
    markFields(courierForm, missing);
    if (Object.keys(missing).length) return;

    const { about, plan } = shown;
    const { success, error, errors, status } = await whileBusy(
      courierSave,
      'Saving…',
      () =>
        ask('api/arrange-collection.php', {
          step: 'dispatch',
          request_id: about.request.id,
          based_on: plan.id,
          ...fields,
        })
    );
    if (success) {
      courierDialog.close();
      planDialog.close();
      say(`${about.person.first} can see the courier details now.`);
      fresh(about);
    } else if (errors) {
      markFields(courierForm, errors);
    } else if (status === 409) {
      courierDialog.close();
      catchUp(planDialog, about, error, showLatest);
    } else {
      failIn(courierDialog, error);
    }
  });

  // ----------------------------------------------------------------------
  // 6. THE NEXT STEP OF AN EXPERT
  // ----------------------------------------------------------------------
  // The customer hears of each of them at once, so there is a question first. What it says
  // comes from the server (questionBefore() in includes/messages.php). With a repair that is
  // ready, a photo of the result can come along, if the page has a place for it.
  const stepDialog = get('stepDialog');
  const stepForm = get('stepForm');
  const picker = get('stepPhoto');
  let step; // { about, status, file, picture }

  const DONE = {
    'In Progress': 'The repair is in progress.',
    'Ready for Collection': 'The item is ready for collection.',
    Completed: 'The repair is completed.',
  };

  function takeStep(about) {
    const { person, request } = about;
    const { status, title, text, yes, talk } = request.step;
    if (step?.about.request.id !== request.id || step.status !== status) {
      stepForm.reset();
      step = { file: null, picture: '' };
      showPhoto();
    }
    Object.assign(step, { about, status });
    get('stepTitle').textContent = title;
    get('stepText').textContent = text;
    stepForm.querySelector('[type="submit"]').textContent = yes;
    stepForm.querySelectorAll('[data-result]').forEach((part) => {
      part.hidden = status !== 'Ready for Collection';
    });
    // Where the customer knows more, "Not yet" can lead to them. In a chat it is there already.
    get('stepTalk').hidden = !talk || write !== null;
    get('stepLater').hidden = !get('stepTalk').hidden;
    get('stepTalk').href = `pages/messages.php?request=${request.id}`;
    setNames(stepDialog, person);
    openDialog(stepDialog);
  }

  function showPhoto() {
    if (!picker) return;
    const { file, picture } = step;
    get('step_photo_error').textContent = '';
    get('stepPreview').hidden = !file;
    get('stepPreview').replaceChildren(...(file ? preview(file, picture) : []));
    [picker, ...picker.labels].forEach((part) => {
      part.hidden = Boolean(file);
    });
  }

  picker?.addEventListener('change', () => {
    const [file] = picker.files;
    picker.value = ''; // the same file can be chosen again
    if (!file) return;
    const wrong = problemOf(file, picker);
    if (!wrong) {
      Object.assign(step, { file, picture: URL.createObjectURL(file) });
      showPhoto();
      get('stepPreview').querySelector('button').focus();
    }
    get('step_photo_error').textContent = wrong;
  });

  get('stepPreview')?.addEventListener('click', ({ target }) => {
    if (!target.closest('[data-unstage]')) return;
    URL.revokeObjectURL(step.picture);
    Object.assign(step, { file: null, picture: '' });
    showPhoto();
    picker.focus();
  });

  stepForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(stepDialog)) return;
    failIn(stepDialog, '');
    const { about, status: next, file } = step;
    const fields = new FormData();
    fields.append('request_id', about.request.id);
    fields.append('status', next);
    if (picker && next === 'Ready for Collection') {
      fields.append('text', stepForm.elements.text.value);
      if (file) fields.append('attachment', file);
    }
    const { success, error, status } = await whileBusy(
      stepForm.querySelector('[type="submit"]'),
      file ? 'Sending…' : 'Saving…',
      () => ask('api/update-request-status.php', fields)
    );
    if (success) {
      step = null;
      stepDialog.close();
      say(DONE[next]);
      fresh(about);
    } else if (status === 409) {
      // Most likely it has moved on in another tab, and then the page shows where to
      stepDialog.close();
      const now = (await fresh(about))?.request.step;
      const isSame = now?.status === next;
      say(isSame ? error : 'This repair has moved on already.', false);
    } else {
      failIn(stepDialog, error);
    }
  });

  // ----------------------------------------------------------------------
  // 7. THE NO OF AN EXPERT
  // ----------------------------------------------------------------------
  // They decline a request, or cancel a repair that they haven't started yet. The customer
  // gets to know why. done is called once the request is over, or has moved on.
  const refuseDialog = get('refuseDialog');
  const refuseForm = get('refuseForm');
  const reason = get('refuseReason');
  let refused; // { about, done }

  function refuse(about, done = () => {}) {
    const { first } = about.person;
    const isAgreed = about.request.state === 'accepted';
    if (refused?.about.request.id !== about.request.id) reason.value = '';
    refused = { about, done };
    get('refuseTitle').textContent = isAgreed
      ? 'Cancel this repair?'
      : 'Decline this request?';
    get('refuseText').textContent = isAgreed
      ? `${first} has already accepted your quote. This can’t be undone.`
      : `${first} will be told, and can then ask someone else.`;
    refuseForm.querySelector('[type="submit"]').textContent = isAgreed
      ? 'Cancel repair'
      : 'Decline request';
    get('refuseBack').textContent = isAgreed ? 'Keep repair' : 'Go back';
    markFields(refuseForm, {});
    setNames(refuseDialog, about.person);
    openDialog(refuseDialog);
  }
  refuseForm?.addEventListener('input', unmark);

  refuseForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(refuseDialog)) return;
    failIn(refuseDialog, '');
    if (!reason.value.trim()) {
      markFields(refuseForm, { reason: 'Please give a reason.' });
      return;
    }

    const { about, done } = refused;
    const { first } = about.person;
    const isAgreed = about.request.state === 'accepted';
    const { success, error, errors, status } = await whileBusy(
      refuseForm.querySelector('[type="submit"]'),
      isAgreed ? 'Cancelling…' : 'Declining…',
      () =>
        ask('api/update-request-status.php', {
          request_id: about.request.id,
          status: 'Cancelled',
          from: isAgreed ? 'Accepted' : 'Pending',
          reason: reason.value,
        })
    );
    if (errors) {
      markFields(refuseForm, errors);
    } else if (success || status === 409) {
      refused = null;
      refuseDialog.close();
      done();
      say(
        success
          ? `${isAgreed ? 'The repair is cancelled' : 'The request is declined'}. ${first} has been told.`
          : error,
        success
      );
      fresh(about);
    } else {
      failIn(refuseDialog, error);
    }
  });

  return { showQuote, collect, showPlan, send, takeStep, refuse };
}
