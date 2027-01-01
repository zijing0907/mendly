/* ==========================================================================
   SHEETS (sheet.js)
   The calendar (date-picker.js) and the dialogs of a repair (request-dialogs.js): in the
   middle of a wide window or below their field, and a sheet at the bottom of a phone. Here is
   how they are opened, and how they are closed by hand. Escape is up to the browser.
   ========================================================================== */
// Opens a dialog. The page behind it stays put. While something is on its way (whileBusy in
// tools.js), it doesn't close. mayClose is asked whenever somebody closes it: a form with
// something in it says no, and asks first.
const usedDialogs = new WeakSet();

function openDialog(dialog, mayClose = () => true) {
  if (!usedDialogs.has(dialog)) {
    usedDialogs.add(dialog);
    const isFree = () => !dialog.classList.contains('is-sending') && mayClose();
    const leave = () => isFree() && dialog.close();
    dialog.addEventListener('click', ({ target }) => {
      if (target.closest('[data-close]')) leave();
    });
    closeByHand(dialog, dialog.querySelector('.sheet-head, h2'), leave);
    // Escape. A file window that is closed without a file says "cancel" too.
    dialog.addEventListener('cancel', (event) => {
      if (event.target === dialog && !isFree()) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
      const isLast = !document.querySelector('dialog:modal');
      if (isLast) document.documentElement.classList.remove('drawer-open');
    });
  }
  failIn(dialog, '');
  if (!dialog.open) dialog.showModal();
  document.documentElement.classList.add('drawer-open');
}

// What went wrong, above the buttons. If the dialog has been closed: at the bottom (say).
function failIn(dialog, text) {
  const message = dialog.querySelector('.message-error');
  if (message) {
    message.textContent = text;
    message.hidden = !text;
  }
  if (!text) return;
  if (dialog.open && message) message.scrollIntoView({ block: 'nearest' });
  else say(text, false);
}

// A press beside the dialog closes it. So does pulling a sheet down by its head, which the
// stylesheet leaves to us (touch-action: none). close can say no, as long as something is on
// its way.
function closeByHand(dialog, head, close = () => dialog.close()) {
  // Beside it: pressed and let go there
  let isBeside = false;
  dialog.addEventListener('pointerdown', ({ target }) => {
    isBeside = target === dialog;
  });
  dialog.addEventListener('click', ({ target }) => {
    if (isBeside && target === dialog && dialog.matches(':modal')) close();
  });

  // Pulling the sheet down by its head
  let from = null;
  head.addEventListener('pointerdown', (event) => {
    const isSheet = getComputedStyle(head).touchAction === 'none';
    if (!isSheet || event.button || event.target.closest('button')) return;
    from = event.clientY;
    head.setPointerCapture(event.pointerId);
    dialog.classList.add('pulled');
  });
  head.addEventListener('pointermove', ({ clientY }) => {
    if (from === null) return;
    dialog.style.translate = `0 ${Math.max(0, clientY - from)}px`;
  });
  ['pointerup', 'pointercancel'].forEach((type) => {
    head.addEventListener(type, ({ clientY }) => {
      if (from === null) return;
      const pulled = clientY - from;
      from = null;
      dialog.classList.remove('pulled');
      dialog.style.translate = '';
      if (type === 'pointerup' && pulled > 80) close();
    });
  });
}
