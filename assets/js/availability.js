/* ==========================================================================
   TAKING NEW REQUESTS, OR A BREAK (availability.js), on the Dashboard and on My services
   (includes/availability.php). After tools.js and sheet.js.
   ========================================================================== */
// box is the part of the page with the button, and refresh shows it as the server has it now
// (keepFresh in tools.js). If that doesn't work, the page loads again.
function availability(box, refresh) {
  const sheet = document.getElementById('availabilitySheet');
  const form = document.getElementById('availabilityForm');
  if (!sheet) return; // customers can't see this expert yet
  const choice = form.elements.availability;

  box.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-availability]');
    if (!button) return;
    choice.value = button.dataset.availability;
    button.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    openDialog(sheet);
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (sheet.classList.contains('is-sending')) return;
    failIn(sheet, '');
    const answer = await whileBusy(
      form.querySelector('[type="submit"]'),
      'Saving…',
      () => ask('actions/service-action.php', { action: choice.value })
    );
    if (!answer.success) {
      failIn(sheet, answer.error);
      return;
    }
    sheet.close();
    say(
      answer.accepting
        ? 'You’re taking new requests.'
        : 'New requests are paused.'
    );
    if (!(await refresh())) window.location.reload();
  });
}
