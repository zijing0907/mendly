/* ==========================================================================
   ASK FIRST (confirm.js)
   For forms that do something that can't be undone. The question is in the
   form's data-confirm attribute.
   ========================================================================== */

document.addEventListener('submit', (event) => {
  const question = event.target.dataset.confirm;

  if (question && !window.confirm(question)) event.preventDefault();
});
