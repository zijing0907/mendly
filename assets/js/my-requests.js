/* ==========================================================================
   MY REQUESTS (my-requests.js)
   Asks before a request is cancelled. Without this file, its button cancels at once.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const dialog = document.getElementById('cancelDialog');
  const keep = document.getElementById('keepRequest');
  const cancel = document.getElementById('cancelRequest');
  let form; // the request that the question is about

  document.querySelectorAll('.cancel-form').forEach((one) => {
    one.addEventListener('submit', (event) => {
      event.preventDefault();
      form = one;
      const { item, expert } = form.dataset;
      document.getElementById('cancelText').textContent =
        `We’ll tell ${expert} that you no longer need help with “${item}”. You can’t undo this.`;
      dialog.showModal();
    });
  });

  // Once it is on its way, nothing else can be pressed
  cancel.addEventListener('click', () => {
    cancel.textContent = 'Cancelling…';
    cancel.disabled = true;
    keep.disabled = true;
    form.submit();
  });
  dialog.addEventListener('cancel', (event) => {
    if (cancel.disabled) event.preventDefault();
  });

  keep.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => {
    form.querySelector('[type="submit"]').focus({ preventScroll: true });
  });

  // Beside the question: pressed and let go there
  let isBeside = false;
  dialog.addEventListener('pointerdown', ({ target }) => {
    isBeside = target === dialog;
  });
  dialog.addEventListener('click', ({ target }) => {
    if (isBeside && target === dialog && !cancel.disabled) dialog.close();
  });

  // What has just happened is said once, not again after a reload
  if (window.location.search) {
    window.history.replaceState(null, '', window.location.pathname);
  }

  // After "Back" the browser may show the page as it was. The requests may have changed.
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) window.location.reload();
  });
});
