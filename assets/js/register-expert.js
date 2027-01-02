/* ==========================================================================
   REPAIR EXPERT REGISTRATION (after forms.js and stepper.js)
   1. What the form needs, and its three steps
   2. The photo of the business   3. How long the description is
   4. Sending the form without leaving the page
   ========================================================================== */
const expertForm = document.getElementById('expertRegistrationForm');

// ----------------------------------------------------------------------
// 1. WHAT THE FORM NEEDS, AND ITS THREE STEPS
// ----------------------------------------------------------------------
// A new try, or the next step: what the server or the photo said is old. This
// comes before checkForm, which looks for messages.
expertForm.addEventListener('submit', () => {
  expertForm
    .querySelectorAll('.message-error, #businessPhotoError')
    .forEach((message) => {
      message.textContent = '';
    });
});

// The photo isn't here, because nobody has to have one. The server has the last
// word (actions/save-expert.php).
checkForm(expertForm, {
  fullName: nameMistake,
  email: newEmailMistake,
  phone: phoneMistake,
  businessName: businessNameMistake,
  experience: needed('Please select your years of experience.'),
  state: stateMistake,
  city: cityMistake,
  description: descriptionMistake,
  password: newPasswordNeeded('Password is required.'),
  confirmPassword: sameAs('password', 'Please confirm your password.'),
  terms: ticked('Please agree to the terms and the privacy policy.'),
});

// An email that is taken is said after the first step
const newEmail = expertForm.elements.email;
const openStep = takeSteps(
  expertForm,
  (step) => !step.contains(newEmail) || isEmailFree(newEmail),
);

// ----------------------------------------------------------------------
// 2. THE PHOTO OF THE BUSINESS
// ----------------------------------------------------------------------
const photoInput = expertForm.elements.businessPhoto;
const photoCard = photoInput.closest('.photo-card');
const photoView = photoCard.querySelector('.photo-view');
const photoNote = photoCard.querySelector('.field-note');
const photoError = photoCard.querySelector('.field-error');
const photoButton = photoCard.querySelector('.photo-choose');
const photoRemove = photoCard.querySelector('.photo-remove');

const camera = photoView.innerHTML;
const photoHint = photoNote.textContent;
let photo = null; // the file in the form, once it's a good one

function photoMistake({ type, size }) {
  const { maxMb } = photoInput.dataset;
  if (!['image/jpeg', 'image/png'].includes(type)) {
    return 'Please choose a JPG or PNG photo.';
  }
  return size > maxMb * 1024 * 1024
    ? `Please choose a photo of up to ${maxMb} MB.`
    : '';
}

// A file can be called .jpg and still not be a photo. Opening it is the only way
// to know. null means that it isn't one.
async function openPicture(file) {
  const picture = new Image();
  picture.alt = '';
  const isPhoto = await new Promise((resolve) => {
    picture.onload = () => resolve(true);
    picture.onerror = () => resolve(false);
    picture.src = URL.createObjectURL(file);
  });
  URL.revokeObjectURL(picture.src);
  return isPhoto ? picture : null;
}

// Puts a file into the form, or none
function fillIn(file) {
  const files = new DataTransfer();
  if (file) files.items.add(file);
  photoInput.files = files.files;
}

function showPhoto(file, picture) {
  photo = file;
  if (file) photoView.replaceChildren(picture);
  else photoView.innerHTML = camera;
  photoNote.textContent = file ? file.name : photoHint;
  photoButton.textContent = file ? 'Replace' : 'Upload photo';
  photoRemove.hidden = !file;
  photoCard.classList.toggle('has-photo', file !== null);
}

// A photo that is no good doesn't take the place of the one before. Neither does
// closing the window without choosing one.
async function choosePhoto() {
  const [file] = photoInput.files;
  if (file === photo) return;
  if (!file) {
    fillIn(photo);
    return;
  }

  let mistake = photoMistake(file);
  const picture = mistake ? null : await openPicture(file);
  if (file !== photoInput.files[0]) return; // another one has been chosen by now
  if (!mistake && !picture) {
    mistake = 'This file can’t be opened. Please choose another photo.';
  }

  if (mistake) fillIn(photo);
  else showPhoto(file, picture);
  photoError.textContent = mistake;
  spoken.textContent = mistake || `${file.name} is your business photo.`;
}

photoInput.addEventListener('change', choosePhoto);
window.addEventListener('pageshow', choosePhoto); // the browser may have kept it

photoRemove.addEventListener('click', () => {
  fillIn(null);
  showPhoto(null);
  photoError.textContent = '';
  spoken.textContent = 'The photo is removed.';
  photoInput.focus(); // this button is gone now
});

// The card shows where a photo can be dropped. Beside it, the browser would open
// the photo in place of this page.
['dragenter', 'dragleave', 'drop'].forEach((type) => {
  photoInput.addEventListener(type, () => {
    photoCard.classList.toggle('is-over', type === 'dragenter');
  });
});
['dragover', 'drop'].forEach((type) => {
  document.addEventListener(type, (event) => {
    const isFile = event.dataTransfer.types.includes('Files');
    if (isFile && event.target !== photoInput) event.preventDefault();
  });
});

// ----------------------------------------------------------------------
// 3. HOW LONG THE DESCRIPTION IS
// ----------------------------------------------------------------------
const description = expertForm.elements.description;
const counter = document.getElementById('descriptionCount');

function count() {
  const { textLength, maxLength } = description;
  const isFull = textLength >= maxLength;

  counter.textContent = `${textLength}/${maxLength}`;
  if (isFull && !counter.classList.contains('is-full')) {
    spoken.textContent = `You have used all ${maxLength} characters.`;
  }
  counter.classList.toggle('is-full', isFull);
}

description.addEventListener('input', count);
window.addEventListener('pageshow', count);
counter.hidden = false;
count();

// ----------------------------------------------------------------------
// 4. SENDING THE FORM WITHOUT LEAVING THE PAGE
// ----------------------------------------------------------------------
// If the server finds a mistake, everything is still here, also what a browser
// never fills in again: the photo and the passwords.
async function send() {
  try {
    const response = await fetch(expertForm.action, {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: new FormData(expertForm),
    });
    return await response.json();
  } catch {
    return {
      error:
        'We could not reach Mendly. Please check your connection and try again.',
    };
  }
}

// On window, so it comes last: by now forms.js has said if this may go out, and
// the button is busy
window.addEventListener('submit', async (event) => {
  if (event.target !== expertForm || event.defaultPrevented) return;
  event.preventDefault();

  const { next, error, code, field: name } = await send();
  if (next) {
    window.location.assign(next);
    return;
  }

  const field = expertForm.elements[name];
  const button = expertForm.querySelector('[data-busy]');
  const step = (field ?? button).closest('.step');

  expertForm.dispatchEvent(new Event('answered')); // see section 8 of forms.js
  step.querySelector('.message-error').textContent = error;
  if (code === 'duplicate_email') {
    field.dataset.taken = field.value.trim();
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }
  openStep(step);
  field?.focus();
});
