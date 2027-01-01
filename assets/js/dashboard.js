/* ==========================================================================
   THE DASHBOARD OF AN EXPERT (dashboard.js), after tools.js, sheet.js and availability.js
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const work = get('work');
  const isSending = (dialog) => dialog.classList.contains('is-sending');

  // Whatever changes meanwhile shows by itself (tools.js)
  const refresh = keepFresh(work, '.work-row', '.btn, .availability');
  availability(work, refresh); // availability.js

  // ----------------------------------------------------------------------
  // STARTING A REPAIR, AND FINISHING IT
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
    button.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    openDialog(stepSheet);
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
      stepSheet.close();
      say(DONE[status]);
      if (!(await refresh())) window.location.reload();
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
});
