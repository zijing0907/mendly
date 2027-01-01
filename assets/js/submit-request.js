/* ==========================================================================
   REQUEST A REPAIR (submit-request.js, after forms.js and photo-picker.js)
   1. What the form needs   2. The service and the handover   3. Photos
   4. Sending the form without leaving the page
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const form = get('requestForm');

  // ----------------------------------------------------------------------
  // 1. WHAT THE FORM NEEDS
  // ----------------------------------------------------------------------
  // The server checks this again, and everything else (includes/requests.php)
  checkForm(form, {
    item_name: needed('Please name the item.'),
    repair_description: needed('Please describe what needs fixing.'),
  });

  const showLetters = lettersLeft(
    get('repair_description'),
    get('description_left')
  );
  window.addEventListener('pageshow', showLetters);
  showLetters();

  // ----------------------------------------------------------------------
  // 2. THE SERVICE AND THE HANDOVER
  // ----------------------------------------------------------------------
  // On small screens an arrow shows the rest about the service
  get('showService').addEventListener('click', ({ currentTarget }) => {
    const isOpen = currentTarget.getAttribute('aria-expanded') === 'true';
    currentTarget.setAttribute('aria-expanded', String(!isOpen));
  });

  // The last step of "What happens next?" fits the choice
  function showStep() {
    const choice = form.querySelector('[name="handover_method"]:checked');
    if (choice) get('handoverStep').textContent = choice.dataset.step;
  }

  form.addEventListener('change', showStep);
  window.addEventListener('pageshow', showStep); // the browser may have kept a choice

  // ----------------------------------------------------------------------
  // 3. PHOTOS
  // ----------------------------------------------------------------------
  const photos = photoPicker(
    get('reference_images'),
    get('closeCalendar').firstElementChild // the X
  );

  // ----------------------------------------------------------------------
  // 4. SENDING THE FORM WITHOUT LEAVING THE PAGE
  // ----------------------------------------------------------------------
  // If the server finds a mistake, everything is still here, also the photos, which no
  // browser fills in again
  async function send() {
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        body: new FormData(form),
      });
      return await response.json();
    } catch {
      return {
        error:
          'We couldn’t send your request. Please check your connection and try again.',
      };
    }
  }

  // On window, so it comes last: by now forms.js has said if this may go out, and the
  // button is busy
  window.addEventListener('submit', async (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    event.preventDefault();
    get('form_error').textContent = '';

    await photos.ready(); // one may still be looked at
    const { next, error = '', errors = {} } = await send();
    if (next) {
      window.location.replace(next); // "Back" leads to the service, not to a sent form
      return;
    }

    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js
    get('form_error').textContent = errors.form ?? error;
    Object.entries(errors).forEach(([name, message]) => {
      get(`${name}_error`).textContent = message;
    });

    // forms.js marks the fields first
    setTimeout(() => {
      const mistake = form.querySelector('[aria-invalid="true"]');
      mistake?.focus({ preventScroll: true });
      mistake
        ?.closest('.form-field')
        .scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
  });
});
