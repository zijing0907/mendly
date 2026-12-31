/* ==========================================================================
   SHEETS (sheet.js)
   The calendar (date-picker.js) and the dialogs of My requests: in the middle of a wide
   window or below their field, and a sheet at the bottom of a phone. Here is how they are
   closed by hand. Escape is up to the browser.
   ========================================================================== */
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
    if (isBeside && target === dialog) close();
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
