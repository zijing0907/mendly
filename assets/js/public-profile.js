/* ==========================================================================
   THE PUBLIC PROFILE OF AN EXPERT (public-profile.js), on My account (pages/profile.php)
   1. What the form needs   2. The photo of the workshop   3. What customers see   4. Saving
   5. Cancel, and leaving without saving
   After forms.js, tools.js, sheet.js, leave-guard.js and service-photos.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const form = get('profileForm');
  const {
    fullName,
    repairingSince,
    businessName,
    state,
    city,
    description,
    businessPhoto,
  } = form.elements;
  const words = [
    fullName,
    repairingSince,
    businessName,
    state,
    city,
    description,
  ];

  // ----------------------------------------------------------------------
  // 1. WHAT THE FORM NEEDS
  // ----------------------------------------------------------------------
  // The server has the same rules (sentProfile in includes/expert-account.php)
  checkForm(form, {
    fullName: nameMistake,
    businessName: (field) =>
      field.value.trim() ? businessNameMistake(field) : '',
    state: needed('Please select your state.'),
    city: cityMistake,
    description: (field) =>
      field.value.trim()
        ? descriptionMistake(field)
        : 'Please write a few words about your work.',
  });
  const showLettersLeft = lettersLeft(description, get('descriptionLeft'));

  // ----------------------------------------------------------------------
  // 2. THE PHOTO OF THE WORKSHOP
  // ----------------------------------------------------------------------
  // What is chosen or removed only counts once it is saved. photo is what the form has now: its
  // address in this browser, and the file if it is a new one. Without a photo both are empty.
  const workshop = businessPhoto.closest('.workshop');
  const picture = get('workshopPhoto');
  let photo = { address: picture.getAttribute('src') ?? '', file: null };
  let choice = 0; // opening a large photo takes a moment, and only the last one counts

  function showPhoto(next) {
    photo = next;
    workshop.classList.toggle('has-photo', photo.address !== '');
    get('photoWords').textContent = photo.address
      ? 'Change photo'
      : 'Add a workshop photo';
    if (photo.address) picture.src = photo.address;
    form.dispatchEvent(new Event('change')); // what customers see, and that it isn't saved yet
  }

  // A small one is there sooner, and some databases don't take a large one at all
  const PHOTO_SIDE = 1600;
  const LARGE_PHOTO = 700 * 1024;

  async function choosePhoto(file) {
    choice += 1;
    const mine = choice;
    const isPhoto = businessPhoto.accept.split(',').includes(file.type);
    const opened = isPhoto ? await openPhoto(file) : null;
    if (!opened) {
      return isPhoto
        ? 'We couldn’t open that photo. Please choose a different one.'
        : 'Please choose a JPG or PNG photo.';
    }
    const smaller = await makeSmaller(file, opened, PHOTO_SIDE, LARGE_PHOTO);
    if (smaller.size > businessPhoto.dataset.max * 1024 * 1024) {
      return `Please choose a photo of up to ${businessPhoto.dataset.max} MB.`;
    }
    if (mine === choice) showPhoto({ address: opened.src, file: smaller });
    return '';
  }

  businessPhoto.addEventListener('change', async () => {
    const [file] = businessPhoto.files;
    if (!file) return;
    businessPhoto.value = ''; // the same one can be chosen again
    const mistake = await choosePhoto(file);
    if (mistake) sayMistakes({ businessPhoto: mistake });
  });

  get('removePhoto').addEventListener('click', () => {
    choice += 1;
    sayMistakes({ businessPhoto: '' });
    showPhoto({ address: '', file: null });
    businessPhoto.focus({ preventScroll: true }); // the button is gone
  });

  // ----------------------------------------------------------------------
  // 3. WHAT CUSTOMERS SEE
  // ----------------------------------------------------------------------
  // Beside the form, or in a sheet on a smaller screen
  const previews = [...document.querySelectorAll('[data-preview]')];
  const sinceNote = get('sinceNote'); // only for an older account that has no year yet

  const initials = (name) =>
    name
      .split(/\s+/)
      .slice(0, 2)
      .map((word) => [...word][0]?.toUpperCase() ?? '')
      .join('') || '?';

  function showPreview() {
    const name = fullName.value.trim();
    const business = businessName.value.trim();
    const { years } = repairingSince.selectedOptions[0].dataset;
    if (sinceNote) sinceNote.hidden = repairingSince.value !== '';
    const lines = {
      business: business === name ? '' : business,
      place: [city.value, state.value].filter(Boolean).join(', '),
      years: years && `${years} of experience`,
      words: description.value.trim(),
    };

    previews.forEach((card) => {
      const heading = card.querySelector('h3');
      heading.textContent = name || 'Full name';
      heading.classList.toggle('is-empty', !name);
      Object.entries(lines).forEach(([part, text]) => {
        const line = card.querySelector(`[data-part="${part}"]`);
        line.textContent = text;
        line.hidden = !text;
      });

      // Without one of the workshop, the public page has another photo, or the initials
      const box = card.querySelector('.preview-photo');
      const now = box.querySelector('img');
      const address = photo.address || card.dataset.photo;
      box.querySelector('span').textContent = initials(name);
      if (!address) now?.remove();
      else if (now?.getAttribute('src') !== address) {
        now?.remove();
        box.append(make('img', { src: address, alt: '' }));
      }
    });
  }
  form.addEventListener('input', showPreview);
  form.addEventListener('change', showPreview);
  showPreview();

  get('checkLooks').addEventListener('click', ({ currentTarget }) => {
    currentTarget.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    openDialog(get('previewSheet'));
  });

  // ----------------------------------------------------------------------
  // 4. SAVING
  // ----------------------------------------------------------------------
  // If that doesn't work, everything is still here
  const problem = get('saveProblem');
  const inForm = () => ({ values: words.map(({ value }) => value), photo });
  let saved = inForm();

  function sayMistakes(mistakes) {
    Object.entries(mistakes).forEach(([name, message]) => {
      const box = form.elements[name].closest('.form-field');
      box.querySelector('.field-error').textContent = message;
    });
  }

  function showProblem({ status, error, way }) {
    const advice = status
      ? 'Please try again in a moment.'
      : 'Check your connection, then save again.';
    get('problemText').replaceChildren(
      ...(way ? [`${error} `, way, '.'] : [`They’re still here. ${advice}`])
    );
    problem.hidden = false;
    problem.scrollIntoView({ block: 'center' });
    problem.focus({ preventScroll: true });
  }

  // The name and the small photo in the header are on every page, so also on this one
  function showInHeader({ hasAvatar }, isNewPhoto) {
    const name = fullName.value.trim();
    document.querySelector('.dropdown-header strong').textContent = name;
    const face = document.querySelector('.user-avatar');
    if (!hasAvatar) {
      const letter = [...name][0].toUpperCase();
      face.replaceWith(
        make('span', { class: 'user-avatar user-avatar-initial' }, letter)
      );
    } else if (isNewPhoto) {
      const { address: src } = photo;
      face.replaceWith(
        make('img', { class: 'user-avatar', src, alt: 'User Avatar' })
      );
    }
  }

  // On window, so it comes last: by now forms.js has said if this may go out, and the button
  // is busy
  window.addEventListener('submit', async (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    event.preventDefault();
    problem.hidden = true;
    sayMistakes({ businessPhoto: '' });

    const sent = inForm();
    const isNewPhoto = sent.photo !== saved.photo;
    const fields = new FormData(form);
    fields.delete('businessPhoto');
    fields.delete('csrf_token'); // the header has the one that counts now
    if (isNewPhoto && photo.file) {
      fields.append('businessPhoto', photo.file, 'workshop');
    } else if (isNewPhoto) fields.append('removePhoto', '1');

    const answer = await askWriting(form.action, fields);
    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js
    if (answer.success) {
      saved = sent;
      showInHeader(answer, isNewPhoto);
      if (repairingSince.value) {
        repairingSince.querySelector('[value=""]')?.remove();
      }
      const href = document
        .querySelector('.account-top a')
        .getAttribute('href');
      say(answer.done, true, { words: 'See it', href });
      return;
    }
    if (!answer.errors) {
      showProblem(answer);
      return;
    }
    sayMistakes(answer.errors);
    // forms.js marks the fields first
    setTimeout(() => {
      const mistake = form.querySelector('[aria-invalid="true"]');
      mistake?.focus({ preventScroll: true });
      mistake?.closest('.form-field').scrollIntoView({ block: 'center' });
    });
  });

  // ----------------------------------------------------------------------
  // 5. CANCEL, AND LEAVING WITHOUT SAVING
  // ----------------------------------------------------------------------
  const isChanged = () => {
    const now = inForm();
    return (
      now.photo !== saved.photo ||
      now.values.some((value, i) => value !== saved.values[i])
    );
  };

  // Everything as it is saved. Without scripts the link loads the page again.
  get('cancel').addEventListener('click', (event) => {
    if (!isPlainClick(event)) return;
    event.preventDefault();
    choice += 1;
    words.forEach((field, i) => {
      field.value = saved.values[i];
      if (field === state) state.dispatchEvent(new Event('change')); // the cities in it
    });
    problem.hidden = true;
    sayMistakes({ businessPhoto: '', repairingSince: '' });
    form.dispatchEvent(new Event('restart')); // see checkForm in forms.js
    showLettersLeft();
    showPhoto(saved.photo);
    spoken.textContent = 'Your changes are gone.';
  });

  guardLeaving(form, isChanged, 'pages/dashboard.php');
});
