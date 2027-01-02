/* ==========================================================================
   REQUEST A REPAIR (submit-request.js), after tools.js, forms.js, leave-guard.js and photo-picker.js
   1. What the form needs   2. The service and the handover   3. Another service
   4. Photos, and leaving   5. Sending the form without leaving the page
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
  document.addEventListener('click', ({ target }) => {
    const more = target.closest('#showService');
    if (!more) return;
    const isOpen = more.getAttribute('aria-expanded') === 'true';
    more.setAttribute('aria-expanded', String(!isOpen));
  });

  // The last step of "What happens next?" fits the choice
  function showStep() {
    const choice = form.querySelector('[name="handover_method"]:checked');
    if (choice) get('handoverStep').textContent = choice.dataset.step;
  }

  form.addEventListener('change', showStep);
  window.addEventListener('pageshow', showStep); // the browser may have kept a choice

  // ----------------------------------------------------------------------
  // 3. ANOTHER SERVICE of the same expert (includes/choose-service.php)
  // ----------------------------------------------------------------------
  // Everything that somebody has filled in stays, also the photos. What is about the service
  // comes from the same page for the new one.
  const sheet = get('chooseSheet');
  const services = get('chooseForm');

  document.addEventListener('click', (event) => {
    const change = event.target.closest('#changeService');
    if (!change || !isPlainClick(event)) return; // tools.js
    event.preventDefault();
    const { searchParams } = new URL(form.action);
    services.elements.service.value = searchParams.get('service');
    openDialog(sheet); // sheet.js
    services.querySelector(':checked').focus({ preventScroll: true });
  });

  services?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (sheet.classList.contains('is-sending')) return;
    const address = new URL(form.action);
    const chosen = services.elements.service.value;
    if (chosen !== address.searchParams.get('service')) {
      address.searchParams.set('service', chosen);
      const button = services.querySelector('.btn-main');
      const mistake = await whileBusy(button, 'One moment…', () =>
        changeTo(address)
      );
      if (mistake) return failIn(sheet, mistake);
      const title = form.parentElement.querySelector('.service-card h2');
      spoken.textContent = `${title.textContent} chosen`; // forms.js
    }
    sheet.close();
    get('changeService').focus({ preventScroll: true });
  });

  // Returns what went wrong, or ''
  async function changeTo(address) {
    let page;
    try {
      const response = await fetch(address, { cache: 'no-store' });
      if (response.redirected) {
        return 'You can’t request this service right now. Please choose another one.';
      }
      page = new DOMParser().parseFromString(
        response.ok ? await response.text() : '',
        'text/html'
      );
    } catch {
      // no connection
    }
    if (!page?.getElementById('requestForm')) {
      return 'We couldn’t change the service. Please try again.';
    }

    form.action = address;
    window.history.replaceState(window.history.state, '', address);
    const partOf = (one, part) => one.querySelector(part);
    partOf(document, '.service-card').replaceWith(
      partOf(page, '.service-card')
    );
    partOf(document, '.request-head .details-link').href = partOf(
      page,
      '.request-head .details-link'
    ).getAttribute('href');

    // The examples in the fields, and the name of the item unless somebody has changed it
    ['item_name', 'brand', 'repair_description'].forEach((name) => {
      const field = get(name);
      const next = page.getElementById(name);
      field.placeholder = next.placeholder;
      if (name !== 'item_name') return;
      const isOurs = field.value === field.defaultValue;
      field.defaultValue = next.defaultValue;
      if (!isOurs) return;
      field.value = next.defaultValue;
      field.dispatchEvent(new Event('restart', { bubbles: true })); // no mark yet
    });
    return '';
  }

  // ----------------------------------------------------------------------
  // 4. PHOTOS, AND LEAVING
  // ----------------------------------------------------------------------
  const photos = photoPicker(
    get('reference_images'),
    get('closeCalendar').firstElementChild // the X
  );

  // Before what somebody has written or chosen gets lost, the page asks
  const { item_name, brand, repair_description, preferred_date } =
    form.elements;
  const { goTo } = guardLeaving(
    form,
    () =>
      item_name.value !== item_name.defaultValue ||
      [brand, repair_description, preferred_date].some(
        ({ value }) => value.trim() !== ''
      ) ||
      photos.count() > 0,
    document.querySelector('.request-head .details-link').href
  );

  // ----------------------------------------------------------------------
  // 5. SENDING THE FORM WITHOUT LEAVING THE PAGE
  // ----------------------------------------------------------------------
  // If the server finds a mistake, everything is still here, also the photos, which no
  // browser fills in again
  async function send(address, fields) {
    try {
      const response = await fetch(address, {
        method: 'POST',
        headers: csrfHeaders({ Accept: 'application/json' }), // header.js
        body: fields,
      });
      if (response.redirected) return { status: 401 }; // to the login
      return { ...(await response.json()), status: response.status };
    } catch {
      return {
        error:
          'We couldn’t send your request. Please check your connection and try again.',
        status: 0,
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
    const fields = new FormData(form);
    fields.delete('csrf_token'); // the header has the one that counts now
    const {
      next,
      error = '',
      errors = {},
      way,
    } = await askWriting(form.action, fields, send);
    if (next) {
      goTo(next); // "Back" leads to the service, not to a sent form
      return;
    }

    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js
    get('form_error').replaceChildren(
      errors.form ?? error,
      ...(way ? [' ', way, '.'] : [])
    );
    Object.entries(errors).forEach(([name, message]) => {
      get(`${name}_error`).textContent = message;
    });

    // forms.js marks the fields first
    setTimeout(() => {
      const mistake = form.querySelector('[aria-invalid="true"]');
      mistake?.focus({ preventScroll: true });
      mistake?.closest('.form-field').scrollIntoView({ block: 'center' });
    });
  });
});
