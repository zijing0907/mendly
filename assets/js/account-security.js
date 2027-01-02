/* ==========================================================================
   THE ACCOUNT ITSELF (account-security.js), on My account (pages/profile.php): the email and the
   password of everybody, the phone number of an expert, and deleting the account
   1. The page stays up to date   2. What the forms need   3. Opening and closing them
   4. Sending them   5. An email that waits   6. Deleting the account
   After forms.js, tools.js and sheet.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);

  // ----------------------------------------------------------------------
  // 1. THE PAGE STAYS UP TO DATE
  // ----------------------------------------------------------------------
  // Also when the link for a new email is opened in another tab
  const page = get('account');
  const refresh = keepFresh(page, '.setting', 'a, button');

  // ----------------------------------------------------------------------
  // 2. WHAT THE FORMS NEED
  // ----------------------------------------------------------------------
  const yourPassword = passwordNeeded('Please enter your password.');
  const needs = {
    emailForm: { newEmail: emailMistake, emailPassword: yourPassword },
    passwordForm: {
      currentPassword: passwordNeeded('Please enter your current password.'),
      newPassword: newPasswordNeeded('Please enter a new password.'),
    },
    deleteForm: { deletePassword: yourPassword },
  };
  // A customer changes it together with the other details (customer-details.js)
  if (get('phoneForm')) needs.phoneForm = { phone: phoneMistake };
  Object.entries(needs).forEach(([id, rules]) => checkForm(get(id), rules));

  // Long enough? That is all the new password says while somebody types. What else can be wrong
  // with it is below the field when they leave it.
  const { newPassword } = get('passwordForm').elements;
  const long = get('newLength').firstElementChild;

  function showLength() {
    const isLong = checkPassword(newPassword).met.length;
    if (isLong && !long.classList.contains('is-met')) {
      spoken.textContent = 'Your password is long enough.';
    }
    long.classList.toggle('is-met', isLong);
    long.firstElementChild.textContent = isLong ? 'Done:' : 'Not yet:';
  }
  newPassword.addEventListener('input', showLength);

  // ----------------------------------------------------------------------
  // 3. OPENING AND CLOSING THEM
  // ----------------------------------------------------------------------
  page.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-opens]');
    if (!button) return;
    if (button.dataset.opens === 'phoneSheet') {
      get('phone').defaultValue = get('phoneNow').textContent;
      empty(get('phoneForm'));
    }
    button.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    openForm(get(button.dataset.opens));
  });

  // Ready to type. On a touch screen the keyboard would cover the dialog before it is read.
  function openForm(dialog) {
    openDialog(dialog);
    if (matchMedia('(pointer: fine)').matches) {
      dialog.querySelector('.field').focus();
    }
  }

  // No password stays in the page, whichever way its dialog is closed
  function empty(form) {
    form.reset();
    form.dispatchEvent(new Event('restart')); // see checkForm in forms.js
    showLength();
  }
  Object.keys(needs).forEach((id) => {
    const form = get(id);
    form.closest('dialog').addEventListener('close', () => empty(form));
  });

  // ----------------------------------------------------------------------
  // 4. SENDING THEM
  // ----------------------------------------------------------------------
  const inDialog = (form) => needs[form.id] && form.closest('dialog');

  // On window, so it comes last: by now forms.js has said if this may go out, and the button
  // is busy
  window.addEventListener('submit', async (event) => {
    const form = event.target;
    const dialog = inDialog(form);
    if (!dialog || event.defaultPrevented) return;
    event.preventDefault();

    const fields = new FormData(form);
    fields.delete('csrf_token'); // the header has the one that counts now
    failIn(dialog, '');
    dialog.classList.add('is-sending'); // it doesn't close
    const answer = await askWriting(form.getAttribute('action'), fields);
    if (answer.next) {
      window.location.replace(answer.next); // the account is gone, so nothing leads back here
      return;
    }
    dialog.classList.remove('is-sending');
    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js

    if (answer.success) {
      dialog.close();
      say(answer.done);
      refresh();
    } else if (answer.blocked) {
      dialog.close();
      showBlocked(answer.blocked);
    } else if (answer.errors) showMistakes(form, answer.errors);
    else {
      failIn(dialog, answer.error);
      if (answer.way) {
        dialog.querySelector('.message-error').append(' ', answer.way, '.');
      }
    }
  });

  function showMistakes(form, mistakes) {
    Object.entries(mistakes).forEach(([name, message]) => {
      const box = form.elements[name].closest('.form-field');
      box.querySelector('.field-error').textContent = message;
    });
    // forms.js marks the fields first
    setTimeout(() => form.querySelector('[aria-invalid="true"]')?.focus());
  }

  // ----------------------------------------------------------------------
  // 5. AN EMAIL THAT WAITS UNTIL IT IS CONFIRMED
  // ----------------------------------------------------------------------
  // "Send again" counts down as long as the server would say no (resetWait in login-guard.php)
  let counting;

  function countDown() {
    clearInterval(counting);
    const button = page.querySelector('[data-wait]');
    if (!button) return;
    const until = Date.now() + button.dataset.wait * 1000;

    function show() {
      const left = Math.ceil((until - Date.now()) / 1000);
      if (left <= 0) clearInterval(counting);
      if (button.classList.contains('is-busy')) return;
      const time = left > 60 ? `${Math.ceil(left / 60)} min` : `${left}s`;
      button.textContent = left > 0 ? `Send again in ${time}` : 'Send again';
      button.setAttribute('aria-disabled', String(left > 0));
    }
    counting = setInterval(show, 1000);
    show();
  }
  new MutationObserver(countDown).observe(page, { childList: true });
  countDown();

  page.addEventListener('submit', (event) => {
    event.preventDefault();
    const { submitter: button, target: form } = event;
    if (button.getAttribute('aria-disabled') === 'true') return;
    const words = button.value === 'again' ? 'Sending…' : 'Just a moment…';
    whileBusy(button, words, async () => {
      const fields = { step: button.value };
      const answer = await askWriting(form.getAttribute('action'), fields);
      say(answer.success ? answer.done : answer.error, answer.success === true);
      if (answer.status) await refresh();
    });
  });

  // ----------------------------------------------------------------------
  // 6. DELETING THE ACCOUNT
  // ----------------------------------------------------------------------
  // The server says whether that is possible now, and looks again before it does it
  const blocked = get('blockedSheet');
  const stop = get('stopRequests'); // only for an expert

  function showBlocked({ title, text, canPause, list, see }) {
    get('blockedTitle').textContent = title;
    get('blockedText').textContent = text;
    if (stop) stop.hidden = !canPause;
    // A customer sees which repairs it is about, and goes straight to the only one
    if (see) {
      const repairs = list.map(([item, expert, state]) =>
        make('li', {}, make('strong', {}, item), `${expert}, ${state}`)
      );
      get('openRepairs').replaceChildren(...repairs);
      get('openRepairs').hidden = !repairs.length;
      get('seeRepairs').textContent = see.words;
      get('seeRepairs').setAttribute('href', see.href);
    }
    openDialog(blocked);
  }

  page.addEventListener('click', ({ target }) => {
    const button = target.closest('#deleteAccount');
    if (!button || button.classList.contains('is-busy')) return;
    button.focus({ preventScroll: true });
    whileBusy(button, 'Checking…', async () => {
      const answer = await askWriting('actions/delete-account.php', {
        check: 1,
      });
      if (!answer.success) {
        const canHelp = !answer.status || answer.status >= 500;
        const act = () => button.click();
        say(answer.error, false, canHelp && { words: 'Try again', act });
      } else if (answer.blocked) showBlocked(answer.blocked);
      else openForm(get('deleteSheet'));
    });
  });

  // The same as on the Dashboard: a break for the expert. Open repairs carry on.
  stop?.addEventListener('click', async () => {
    if (stop.classList.contains('is-busy')) return;
    const answer = await whileBusy(stop, 'Saving…', () =>
      askWriting('actions/service-action.php', { action: 'pause' })
    );
    if (!answer.success) {
      failIn(blocked, answer.error);
      return;
    }
    blocked.close();
    say('New requests are paused');
  });
});
