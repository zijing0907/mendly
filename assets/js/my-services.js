/* ==========================================================================
   MY SERVICES OF AN EXPERT (my-services.js)
   1. What has just happened   2. What can be done with a service   3. Hiding and showing one
   4. Deleting one
   After tools.js, sheet.js and availability.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const services = get('services');
  const send = (action, service) =>
    ask('actions/service-action.php', { action, service_id: service });

  // Whatever changes meanwhile shows by itself (tools.js)
  const refresh = keepFresh(services, '.service', 'a, button');
  availability(services, refresh); // availability.js

  // ----------------------------------------------------------------------
  // 1. WHAT HAS JUST HAPPENED
  // ----------------------------------------------------------------------
  // For a moment at the bottom of the window. Loading the page again doesn't say it again.
  const notice = get('notice');
  if (notice) {
    const link = notice.querySelector('a');
    say(
      notice.firstChild.textContent.trim(),
      notice.hasAttribute('data-done'),
      link && { words: link.textContent, href: link.getAttribute('href') }
    );
    notice.remove();
    window.history.replaceState(null, '', 'pages/my-services.php');
  }

  const menu = get('serviceMenu');
  if (!menu) return; // the list didn't load

  // ----------------------------------------------------------------------
  // 2. WHAT CAN BE DONE WITH A SERVICE
  // ----------------------------------------------------------------------
  const GAP = 8; // between the menu and its button
  const EDGE = 12; // to the edge of the window
  const isWide = window.matchMedia('(min-width: 641px)');
  const deleteSheet = get('deleteSheet');
  const isSending = (dialog) => dialog.classList.contains('is-sending');
  let chosen; // the service that the menu is about: { id, name, button }

  // Beside its button, or above it if there is no room below. On a phone it is a sheet.
  function placeMenu() {
    menu.style.inset = '';
    if (!menu.open || !isWide.matches) return;
    const { top, bottom, right } = chosen.button.getBoundingClientRect();
    const { offsetWidth, offsetHeight } = menu;
    const isBelow = bottom + GAP + offsetHeight + EDGE <= window.innerHeight;
    const y = isBelow ? bottom + GAP : Math.max(EDGE, top - GAP - offsetHeight);
    menu.style.inset = `${y}px auto auto ${right - offsetWidth}px`;
  }
  window.addEventListener('resize', placeMenu);

  const fill = (button, title, text) => {
    button.querySelector('b').textContent = title;
    button.querySelector('small').textContent = text;
  };

  services.addEventListener('click', ({ target, detail }) => {
    const button = target.closest('.service-more');
    if (!button) return;
    const row = button.closest('.service');
    const isHidden = row.classList.contains('is-hidden');
    const open = Number(row.dataset.open);
    const canDelete = row.dataset.all === '0';
    chosen = {
      id: row.dataset.service,
      name: row.querySelector('h2').textContent,
      button,
    };

    get('menuTitle').textContent = chosen.name;
    get('seeService').href = `pages/service-details.php?id=${chosen.id}`;
    get('hideService').parentElement.hidden = isHidden;
    get('showService').parentElement.hidden = !isHidden;
    fill(
      get('hideService'),
      'Hide from customers',
      open
        ? `Your ${open === 1 ? 'open request carries' : `${open} open requests carry`} on.`
        : 'You can show it again any time.'
    );
    fill(
      get('deleteService'),
      canDelete ? 'Delete service' : 'Can’t be deleted',
      canDelete
        ? ''
        : `Past requests still need it.${isHidden ? '' : ' Hide it instead.'}`
    );
    get('deleteService').setAttribute('aria-disabled', !canDelete);

    button.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    openDialog(menu);
    placeMenu();
    // Safari marks the first line for everybody. Only the keyboard (no detail) needs that.
    if (detail) menu.querySelector('ul').focus();
  });

  // Whoever comes back to this page doesn't want it any more
  get('seeService').addEventListener('click', () => menu.close());

  // ----------------------------------------------------------------------
  // 3. HIDING A SERVICE, AND SHOWING IT AGAIN
  // ----------------------------------------------------------------------
  // At once, with a way back. What it has going on carries on.
  async function show(isShown, { id, name }, button = null) {
    const action = isShown ? 'activate' : 'deactivate';
    const answer = button
      ? await whileBusy(
          button.lastElementChild,
          make('b', {}, isShown ? 'Showing…' : 'Hiding…'),
          () => send(action, id)
        )
      : await send(action, id);
    menu.close();
    const isFresh = await refresh();

    if (!answer.success) {
      const again = {
        words: 'Try again',
        act: () => show(isShown, { id, name }),
      };
      say(answer.error, false, answer.status === 404 ? null : again);
    } else if (!isFresh) {
      window.location.reload();
    } else if (!isShown) {
      say(`${name} hidden`, true, {
        words: 'Undo',
        act: async () => {
          await show(true, { id, name });
          get(`service-${id}`)?.querySelector('.service-more').focus();
        },
      });
    } else if (services.querySelector('[data-live]')) {
      say('Customers can now see it', true, {
        words: 'See it',
        href: `pages/service-details.php?id=${id}`,
      });
    } else {
      say('Customers will see it once your profile is approved.');
    }
  }

  ['hideService', 'showService'].forEach((name) => {
    get(name).addEventListener('click', () => {
      if (!isSending(menu)) show(name === 'showService', chosen, get(name));
    });
  });

  // ----------------------------------------------------------------------
  // 4. DELETING A SERVICE
  // ----------------------------------------------------------------------
  // Only as long as nobody has requested it, which the server makes sure of
  get('deleteService').addEventListener('click', ({ currentTarget }) => {
    if (currentTarget.getAttribute('aria-disabled') === 'true') return;
    menu.close();
    get('deleteText').textContent =
      `${chosen.name} will be gone for good. You can’t undo this.`;
    openDialog(deleteSheet);
  });

  get('deleteForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    if (isSending(deleteSheet)) return;
    failIn(deleteSheet, '');
    const answer = await whileBusy(
      deleteSheet.querySelector('[type="submit"]'),
      'Deleting…',
      () => send('delete', chosen.id)
    );
    // Too late: it has a request now, or it is gone already. The list then shows how it is.
    if (!answer.success && ![404, 409].includes(answer.status)) {
      failIn(deleteSheet, answer.error);
      return;
    }
    deleteSheet.close();
    if (!(await refresh())) window.location.reload();
    say(answer.success ? 'Service deleted' : answer.error, !!answer.success);
  });
});
