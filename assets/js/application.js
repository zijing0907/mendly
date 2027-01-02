/* ==========================================================================
   YOUR APPLICATION (application.js): an expert answers what an admin has asked
   (pages/application.php). After forms.js, tools.js, sheet.js, leave-guard.js and photo-picker.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const form = get('detailsForm');
  const answer = get('answer');
  const button = form.querySelector('[type="submit"]');
  const problem = get('saveProblem');

  const photos = photoPicker(get('detailPhotos'), icon('close'));
  lettersLeft(answer, get('answerLeft')); // forms.js
  const { goTo } = guardLeaving(
    form,
    () => answer.value.trim() !== '' || photos.count() > 0,
    'pages/dashboard.php'
  );

  // Everything is still there
  function showProblem({ status, error, way, isLate }) {
    const isKnown = way || isLate || (status && status < 500);
    get('problemText').replaceChildren(
      isKnown
        ? error
        : 'Everything is still here. Check your connection, then try again.',
      ...(way ? [' ', way, '.'] : [])
    );
    problem.hidden = false;
    problem.scrollIntoView({ block: 'center' });
    problem.focus({ preventScroll: true });
  }

  const tell = (field, words) => {
    get(`${field}_error`).textContent = words;
  };

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (button.classList.contains('is-busy')) return;
    problem.hidden = true;
    await photos.ready(); // one may still be looked at
    // The same words as on the server (sendDetails in includes/own-application.php)
    if (!answer.value.trim() && !photos.count()) {
      tell('answer', 'Write an answer, or add a photo.');
      answer.focus();
      return;
    }

    const fields = new FormData(form);
    fields.delete('csrf_token'); // the header has the one that counts now
    answer.readOnly = true;
    const reply = await whileBusy(button, 'Sending…', () =>
      askWriting(form.action, fields)
    );
    answer.readOnly = false;
    if (reply.success) {
      goTo(reply.next);
      return;
    }
    if (!reply.errors) {
      showProblem(reply);
      return;
    }
    Object.entries(reply.errors).forEach(([field, words]) =>
      tell(field, words)
    );
    form.querySelector('.field-error:not(:empty)').scrollIntoView({
      block: 'center',
    });
  });
});
