/* ==========================================================================
   THE DASHBOARD OF AN EXPERT (dashboard.js)
   1. The page afresh   2. Starting a repair, and finishing it   3. Taking new requests
   After tools.js and sheet.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const work = get('work');
  const isSending = (dialog) => dialog.classList.contains('is-sending');

  // ----------------------------------------------------------------------
  // 1. THE PAGE AFRESH
  // ----------------------------------------------------------------------
  // Takes everything from the page as the server shows it now, or leaves it as it is if the
  // server can't be reached. The keyboard stays at the same row. If that one is gone, it goes
  // to the heading.
  async function refresh() {
    const fresh = await partAfresh('#work');
    if (!fresh) return false;
    if (fresh.isEqualNode(work)) return true;

    const focused = work.contains(document.activeElement);
    const id = document.activeElement.closest('.work-row')?.id;
    const isHead = focused && !id;
    work.replaceChildren(...fresh.childNodes);
    if (focused) {
      const row = isHead ? work.querySelector('.work-head') : get(id);
      const next = row?.querySelector('.btn, .availability');
      (next ?? work.querySelector('h1')).focus({ preventScroll: true });
    }
    return true;
  }

  // What a customer does shows here by itself, and so does what the expert has done on another
  // page or in another tab. But not behind a question that is open.
  const refreshQuietly = async () =>
    !document.querySelector('dialog[open]') && refresh();

  whenSomethingIsNew(refreshQuietly);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) refreshQuietly();
  });
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) refreshQuietly();
  });

  // Something has been saved: the page shows how it is now
  async function finish(dialog, words) {
    dialog.close();
    say(words);
    if (!(await refresh())) window.location.reload();
  }

  // Safari gives the keyboard to no button that is clicked. This one gets it back later.
  function askAbout(button, dialog) {
    button.focus({ preventScroll: true });
    openDialog(dialog);
  }

  // ----------------------------------------------------------------------
  // 2. STARTING A REPAIR, AND FINISHING IT
  // ----------------------------------------------------------------------
  const stepSheet = get('stepSheet');
  const stepForm = get('stepForm');
  const stepButton = stepForm.querySelector('[type="submit"]');
  const DONE = {
    'In Progress': 'The repair is in progress.',
    'Ready for Collection': 'The item is ready for collection.',
  };
  let step; // { request, status }

  work.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-status]');
    if (!button) return;
    const { request, status, title, text, yes, first, talk } = button.dataset;
    step = { request, status };
    get('stepTitle').textContent = title;
    get('stepText').textContent = text;
    stepButton.textContent = yes;
    // Where the customer knows more, "Not yet" can lead to them
    get('stepLater').hidden = talk !== undefined;
    get('stepTalk').hidden = talk === undefined;
    get('stepTalk').textContent = `Not yet, message ${first}`;
    get('stepTalk').href = `pages/messages.php?request=${request}`;
    askAbout(button, stepSheet);
  });

  stepForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(stepSheet)) return;
    failIn(stepSheet, '');
    const { request, status } = step;
    const answer = await whileBusy(stepButton, 'Saving…', () =>
      ask('api/update-request-status.php', { request_id: request, status }),
    );
    if (answer.success) {
      finish(stepSheet, DONE[status]);
    } else if (answer.status === 409) {
      // Too late. Most likely it has moved on in another tab, and then the page shows where to.
      stepSheet.close();
      await refresh();
      const now = work.querySelector(`[data-request="${request}"]`);
      const isSame = now?.dataset.status === status;
      say(isSame ? answer.error : 'This repair has moved on already.', false);
    } else {
      failIn(stepSheet, answer.error);
    }
  });

  // ----------------------------------------------------------------------
  // 3. TAKING NEW REQUESTS, OR A BREAK
  // ----------------------------------------------------------------------
  const availabilitySheet = get('availabilitySheet');
  const availabilityForm = get('availabilityForm');

  work.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-availability]');
    if (!button) return;
    const { availability } = button.dataset;
    availabilityForm.elements.availability.value = availability;
    askAbout(button, availabilitySheet);
  });

  availabilityForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(availabilitySheet)) return;
    failIn(availabilitySheet, '');
    const action = availabilityForm.elements.availability.value;
    const answer = await whileBusy(
      availabilityForm.querySelector('[type="submit"]'),
      'Saving…',
      () => ask('actions/service-action.php', { action }),
    );
    if (answer.success) {
      const words = answer.accepting
        ? 'You’re taking new requests.'
        : 'New requests are paused.';
      finish(availabilitySheet, words);
    } else {
      failIn(availabilitySheet, answer.error);
    }
  });
});
