/* ==========================================================================
   THE DETAILS OF A CUSTOMER (customer-details.js), on My account (pages/profile.php)
   1. What the form needs   2. The photo   3. Opening it   4. Saving   5. Closing without saving
   After forms.js, tools.js, sheet.js, leave-guard.js and service-photos.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const page = get('account');
  const sheet = get('detailsSheet');
  const form = get('detailsForm');
  const button = form.querySelector('[type="submit"]');
  const { fullName, phone, state, city, avatar } = form.elements;
  const words = { fullName, phone, state, city };
  const wordsNow = () =>
    Object.fromEntries(
      Object.entries(words).map(([name, field]) => [name, field.value.trim()])
    );

  // ----------------------------------------------------------------------
  // 1. WHAT THE FORM NEEDS
  // ----------------------------------------------------------------------
  // The server has the same rules (sentDetails in includes/customer-account.php)
  checkForm(form, {
    fullName: nameMistake,
    phone: phoneMistake,
    state: needed('Please select your state.'),
    city: cityMistake,
  });

  function sayMistakes(mistakes) {
    Object.entries(mistakes).forEach(([name, message]) => {
      const box = form.elements[name].closest('.form-field');
      box.querySelector('.field-error').textContent = message;
    });
  }

  // ----------------------------------------------------------------------
  // 2. THE PHOTO
  // ----------------------------------------------------------------------
  // What is chosen or removed only counts once it is saved. photo is what the form has now: its
  // address in this browser, and the file if it is a new one. Without a photo both are empty.
  const chosen = get('chosenFace');
  let photo = { address: '', file: null };
  let choice = 0; // opening a large photo takes a moment, and only the last one counts

  function showPhoto(next) {
    photo = next;
    chosen.querySelector('img')?.remove();
    if (photo.address) {
      chosen.prepend(make('img', { src: photo.address, alt: '' }));
    }
    get('photoWords').textContent = photo.address
      ? 'Change photo'
      : 'Add a photo';
    get('removePhoto').hidden = !photo.address;
    form.dispatchEvent(new Event('change')); // it isn't saved yet
  }

  // It is never shown large, and a small one is on every page at once
  const PHOTO_SIDE = 640;
  const LARGE_PHOTO = 150 * 1024;

  async function choosePhoto(file) {
    choice += 1;
    const mine = choice;
    const isPhoto = avatar.accept.split(',').includes(file.type);
    const opened = isPhoto ? await openPhoto(file) : null;
    if (!opened) {
      return isPhoto
        ? 'We couldn’t open that photo. Please choose a different one.'
        : 'Please choose a JPG or PNG photo.';
    }
    const smaller = await makeSmaller(file, opened, PHOTO_SIDE, LARGE_PHOTO);
    if (smaller.size > avatar.dataset.max * 1024 * 1024) {
      return `Please choose a photo of up to ${avatar.dataset.max} MB.`;
    }
    if (mine === choice) showPhoto({ address: opened.src, file: smaller });
    return '';
  }

  avatar.addEventListener('change', async () => {
    const [file] = avatar.files;
    if (!file) return;
    avatar.value = ''; // the same one can be chosen again
    sayMistakes({ avatar: await choosePhoto(file) });
  });

  get('removePhoto').addEventListener('click', () => {
    choice += 1;
    sayMistakes({ avatar: '' });
    showPhoto({ address: '', file: null });
    avatar.focus({ preventScroll: true }); // the button is gone
  });

  // ----------------------------------------------------------------------
  // 3. OPENING IT
  // ----------------------------------------------------------------------
  const problem = get('saveProblem');
  let saved = { values: {}, photo };
  let isDone = true; // saved, or left without saving

  // It starts with what the page shows, which stays up to date (keepFresh in tools.js)
  function start() {
    choice += 1;
    const address = page.querySelector('.account-face img')?.src ?? '';
    saved = {
      values: JSON.parse(get('editDetails').dataset.saved),
      photo: { address, file: null },
    };
    Object.entries(words).forEach(([name, field]) => {
      field.value = saved.values[name];
      if (field.selectedIndex === -1) field.value = ''; // an old place, not in the list
      if (field === state) state.dispatchEvent(new Event('change')); // the areas in it
      saved.values[name] = field.value;
    });
    showPhoto(saved.photo);
    chosen.querySelector('span').textContent =
      page.querySelector('.account-face span').textContent;
    problem.hidden = true;
    sayMistakes({ avatar: '' });
    button.textContent = 'Save changes';
    form.dispatchEvent(new Event('restart')); // see checkForm in forms.js
    sheet.querySelector('.sheet-body').scrollTop = 0;
  }

  page.addEventListener('click', ({ target }) => {
    const edit = target.closest('#editDetails');
    if (!edit) return;
    edit.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    start();
    isDone = false;
    openDialog(sheet, mayClose);
    // On a touch screen the keyboard would cover the dialog before it is read
    if (matchMedia('(pointer: fine)').matches) fullName.focus();
  });

  // ----------------------------------------------------------------------
  // 4. SAVING
  // ----------------------------------------------------------------------
  // If that doesn't work, everything is still here
  function showProblem({ error, way }) {
    get('problemText').replaceChildren(
      ...(way ? [`${error} `, way, '.'] : ['They’re still here. Try again.'])
    );
    button.textContent = 'Try again';
    problem.hidden = false;
    problem.scrollIntoView({ block: 'nearest' });
    problem.focus({ preventScroll: true });
  }

  // On window, so it comes last: by now forms.js has said if this may go out, and the button
  // is busy
  window.addEventListener('submit', async (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    event.preventDefault();
    problem.hidden = true;
    sayMistakes({ avatar: '' });

    const isNewPhoto = photo !== saved.photo;
    const fields = new FormData(form);
    fields.delete('avatar');
    fields.delete('csrf_token'); // the header has the one that counts now
    if (isNewPhoto && photo.file) fields.append('avatar', photo.file, 'photo');
    else if (isNewPhoto) fields.append('removePhoto', '1');

    sheet.classList.add('is-sending'); // it doesn't close
    const answer = await askWriting(form.getAttribute('action'), fields);
    // The page behind it shows the new details before it can be seen again
    const fresh = answer.success && (await partAfresh('#account'));
    sheet.classList.remove('is-sending');
    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js

    if (answer.success) {
      isDone = true;
      showInHeader(
        fullName.value.trim(),
        answer.hasAvatar,
        isNewPhoto && photo.address
      );
      if (fresh) page.replaceChildren(...fresh.childNodes);
      else get('editDetails').dataset.saved = JSON.stringify(wordsNow());
      sheet.close();
      get('editDetails').focus({ preventScroll: true }); // it is a new one
      say(answer.done);
      return;
    }
    if (!answer.errors) {
      showProblem(answer);
      return;
    }
    sayMistakes(answer.errors);
    // forms.js marks the fields first
    setTimeout(() => form.querySelector('[aria-invalid="true"]')?.focus());
  });

  // ----------------------------------------------------------------------
  // 5. CLOSING WITHOUT SAVING
  // ----------------------------------------------------------------------
  const isChanged = () =>
    !isDone &&
    (photo !== saved.photo ||
      Object.entries(wordsNow()).some(
        ([name, text]) => text !== saved.values[name].trim()
      ));
  const { askFirst } = guardLeaving(form, isChanged, 'index.php');

  // The question takes its place. "Keep editing" brings it back as it was.
  function mayClose() {
    if (!isChanged()) return true;
    askFirst(() => {
      isDone = true;
      get('leaveSheet').close();
      sheet.close();
    });
    return false;
  }

  // Some browsers close a dialog at the second Escape without asking anybody
  sheet.addEventListener('close', () => {
    if (!isChanged()) {
      isDone = true;
      return;
    }
    openDialog(sheet, mayClose);
    mayClose();
  });
});
