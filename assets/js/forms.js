/* ==========================================================================
   FORMS (forms.js)
   What every page with fields has in common. Each page's own script still
   decides what is right or wrong and writes the message.
   ========================================================================== */

// ----------------------------------------------------------------------
// 1. SHOW / HIDE BESIDE A PASSWORD
// ----------------------------------------------------------------------
document.querySelectorAll('.password-wrap button').forEach((button) => {
  const input = button.parentElement.querySelector('input');

  button.addEventListener('click', () => {
    const show = input.type === 'password';
    const word = show ? 'Hide' : 'Show';

    input.type = show ? 'text' : 'password';
    button.textContent = word;
    // "Show password" becomes "Hide password" for screen readers too
    button.setAttribute(
      'aria-label',
      button.getAttribute('aria-label').replace(/^\S+/, word),
    );
  });
});

// ----------------------------------------------------------------------
// 2. FIELDS WITH A MISTAKE
// ----------------------------------------------------------------------
// When a message appears under a field, mark the field itself as wrong.
// forms.css draws the red edge, screen readers read the message with it.
document.querySelectorAll('.form-field .field-error').forEach((error) => {
  const field = error
    .closest('.form-field')
    .querySelector('input, select, textarea');
  if (!field) return;

  const mark = () => {
    if (error.textContent.trim()) field.setAttribute('aria-invalid', 'true');
    else field.removeAttribute('aria-invalid');
  };

  new MutationObserver(mark).observe(error, { childList: true });
  mark();
});

// Long forms: after pressing the button, go to the first mistake. It can be
// far above the button, and then it looks as if nothing happened.
document.addEventListener('submit', (event) => {
  const form = event.target;

  setTimeout(() => {
    const field = form.querySelector('[aria-invalid="true"]');
    if (!field) return;

    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    field.scrollIntoView({
      behavior: calm ? 'auto' : 'smooth',
      block: 'center',
    });
    field.focus({ preventScroll: true });
  });
});
