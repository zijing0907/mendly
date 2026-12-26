/* ==========================================================================
   FORMS (forms.js)
   What every page with fields has in common. Each page's own script only says
   which fields it needs and what can be wrong with them (see checkForm).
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
  const box = error.closest('.form-field');
  const field = box.querySelector('input, select, textarea');
  if (!field) return;

  const mark = () => {
    const wrong = error.textContent.trim() !== '';

    box.classList.toggle('is-wrong', wrong);
    if (wrong) field.setAttribute('aria-invalid', 'true');
    else field.removeAttribute('aria-invalid');
  };

  new MutationObserver(mark).observe(error, { childList: true });
  mark();
});

// A message goes away as soon as its field is changed. This listener runs
// before the page's own ones (capture), so they can still write a new message.
document.addEventListener(
  'input',
  (event) => {
    const field = event.target.closest('.form-field');
    const error = field && field.querySelector('.field-error');
    if (error) error.textContent = '';
  },
  true,
);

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

// ----------------------------------------------------------------------
// 3. A STATE, THEN A CITY OR AREA IN IT
// ----------------------------------------------------------------------
// The page has the cities of all states (includes/locations.php). Only those of
// the chosen state stay in the list, and without a state it can't be opened.
document.querySelectorAll('select[name="city"]').forEach((city) => {
  const state = city.form.elements.state;
  const placeholder = city.options[0];
  const cities = {};

  city.querySelectorAll('optgroup').forEach((group) => {
    cities[group.label] = [...group.children];
  });

  function showCities() {
    const chosen = city.value;
    const options = cities[state.value] ?? [];
    const kept = options.find((option) => option.value === chosen);

    city.replaceChildren(placeholder, ...options);
    (kept ?? placeholder).selected = true;
    city.disabled = !state.value;
  }

  state.addEventListener('change', () => {
    city.value = ''; // some names are in two states
    showCities();
    city.dispatchEvent(new Event('restart', { bubbles: true })); // see checkForm
  });

  // After "Back", Chrome puts the old answers in again when the page has loaded,
  // but only one that is in the list. So the list stays long until then.
  const [visit] = performance.getEntriesByType('navigation');
  if (visit?.type !== 'back_forward') showCities();
  window.addEventListener('pageshow', showCities);
});

// ----------------------------------------------------------------------
// 4. A FORM THAT CHECKS ITSELF
// ----------------------------------------------------------------------
// The button stays grey until every field is right. A field shows whether it
// is right when somebody leaves it, not while they are still typing.
//
// rules has one function for each field the form needs, under the field's name
// or id. It gets the field and returns what is wrong with it, or ''.
function checkForm(form, rules) {
  const button = form.querySelector('[type="submit"]');

  const fields = Object.entries(rules).map(([name, findMistake]) => {
    const control = form.elements[name]; // the stars of a review: all five
    const box = (control.closest ? control : control[0]).closest('.form-field');
    const error = box.querySelector('.field-error');

    error.setAttribute('aria-live', 'polite'); // read out when it appears
    return {
      control,
      box,
      error,
      mistake: () => (isSecretlyFilled(control) ? '' : findMistake(control)),
      isSeen: false, // has somebody been here and gone on?
    };
  });

  const findField = (element) =>
    fields.find(({ box }) => box.contains(element));
  const hasMistakes = () => fields.some((field) => field.mistake());
  const isBeingTypedIn = ({ control }) =>
    control === document.activeElement && control.matches(TYPED);

  // Green, red, or neither while it's too early to complain
  function show(field, isTooEarly) {
    const mistake = field.mistake();
    const message = isTooEarly ? '' : mistake;

    field.box.classList.toggle(
      'is-right',
      !mistake && !ONLY_THE_SERVER_KNOWS.includes(field.control.autocomplete),
    );
    if (field.error.textContent !== message) field.error.textContent = message;
  }

  // Look at everything again. While somebody types, no new message appears
  // anywhere, but one that is already there stays until it's put right.
  function refresh(isTyping = false) {
    fields
      .filter((field) => field.isSeen)
      .forEach((field) => {
        const isNew = field.error.textContent === '';
        show(field, isNew && (isTyping || isBeingTypedIn(field)));
      });

    button.setAttribute('aria-disabled', String(hasMistakes()));
  }

  // Typing, choosing or ticking, and the browser filling in an address
  function onChange({ type, target }) {
    const isText = target.matches(TYPED);
    if (isText && type === 'change') return; // somebody leaves, see focusout

    const field = findField(target);
    const isTyping = isText && target === document.activeElement;
    if (field && !isTyping) field.isSeen = true;
    refresh(isTyping);
  }

  form.addEventListener('input', onChange);
  form.addEventListener('change', onChange);

  // Another state: nobody has chosen one of its cities yet, so no mark there
  form.addEventListener('restart', ({ target }) => {
    const field = findField(target);
    clearTimeout(field.leaving);
    field.isSeen = false;
    show(field, true);
  });

  form.addEventListener('focusout', ({ target }) => {
    const field = findField(target);
    if (!field) return;

    // A moment later, because a long message moves what is below it. The
    // click that ended the typing has to reach its link or button first.
    field.leaving = setTimeout(() => {
      if (field.box.contains(document.activeElement)) return; // only at "Show"
      field.isSeen = true;
      refresh();
    }, 200);
  });

  // As long as something is wrong, the grey button and the Enter key send
  // nothing. They show what is wrong, and section 2 goes to the first mistake.
  form.addEventListener('submit', (event) => {
    if (!hasMistakes()) return;

    event.preventDefault();
    fields.forEach((field) => {
      field.isSeen = true;
      show(field);
    });
    refresh();
  });

  // What is in the fields when the page opens: My Account comes filled in, and
  // after "Back" the browser puts the earlier answers in again. Of what the
  // page came with, only a mistake stands out.
  function readFields() {
    fields.forEach((field) => {
      const { control } = field;
      if (!control.matches?.(`select, ${TYPED}`)) return;
      if (isBeingTypedIn(field)) return;

      const isChanged = control.value !== firstValue(control);
      if (isChanged || (control.value && field.mistake())) field.isSeen = true;
    });
    refresh();
  }

  form.noValidate = true; // our messages instead of the browser's own
  form.addEventListener('animationstart', () => refresh()); // isSecretlyFilled
  window.addEventListener('pageshow', readFields);
  readFields();
}

// The fields somebody types in
const TYPED =
  'textarea, input:not([type="checkbox"], [type="radio"], [type="file"])';

// These never get a green edge: the page can't know if a login is the right one
const ONLY_THE_SERVER_KNOWS = ['username', 'current-password'];

// What the page came with: the text of a field, or the choice of a list
const firstValue = (control) =>
  control.defaultValue ??
  control.querySelector('option[selected]')?.value ??
  '';

// Chrome fills in a saved login when the page opens, but keeps the words secret
// until the first click. All the page gets to see is the animation that
// forms.css gives a field when that happens.
function isSecretlyFilled(control) {
  return (
    control.value === '' &&
    control.matches?.(':is(:autofill, :-webkit-autofill)') === true
  );
}

// ----------------------------------------------------------------------
// 5. RULES FOR MORE THAN ONE PAGE
// ----------------------------------------------------------------------
// The server has the last word on all of this (actions/).

// Anything will do, as long as there is something: needed('Name is required.')
const needed = (message) => (field) => (field.value.trim() ? '' : message);

const cityMistake = (list) => {
  if (list.disabled) return 'Please select a state first.';
  return list.value ? '' : 'Please select your city or area.';
};

// An email needs its full ending: ".my" or ".com", not ".c"
const FULL_ENDING = /\.[a-z][a-z0-9-]*[a-z0-9]$/i;

// ".con" doesn't exist, and "gmail.co" is a ".com" that isn't finished. Gmail and
// iCloud have no other ending; the others also have some like "yahoo.com.my".
const WRONG_ENDING =
  /\.con$|@(gmail|icloud)\.(?!com$)|@(hotmail|outlook|yahoo)\.co$/i;

// The server uses the same rule (isEmailAddress in includes/helpers.php)
function emailMistake(field) {
  const email = field.value.trim();
  if (!email) return 'Email address is required.';

  // The browser knows which characters are allowed, but lets "ali@gmail" and
  // "ali..tan@gmail.com" pass
  const isRight =
    !field.validity.typeMismatch &&
    !/^\.|\.\.|\.@/.test(email) &&
    FULL_ENDING.test(email) &&
    !WRONG_ENDING.test(email);

  return isRight ? '' : 'Please enter a valid email address.';
}

// The least a name needs: not "A", "@" or "123"
const TWO_LETTERS = /\p{L}.*\p{L}/u;

// At the start, at the end or twice, a sign is a slip: "@May", "Emily @", "Ah--Kow"
const LOOSE_SIGN = /^[@/.-]|[@/-]$|(['‘’.@/-])\s*\1/u;

// Letters, in any language, and the signs real names have: S. Kumar,
// Siti O’Neil, Tan Ah-Kow, Muthu A/L Raman, Lim Mei @ May.
// The server uses the same rule (isFullName in includes/helpers.php)
function nameMistake(field) {
  const name = field.value.trim();
  if (!name) return 'Full name is required.';

  if (/^[^\s@]+@[^\s@]+$/.test(name)) {
    return 'Please enter your name, not an email address.';
  }

  const wrong = name.match(/[^\p{L}\p{M}\s'‘’.@/-]/u)?.[0];
  if (wrong) {
    const what = /\p{N}/u.test(wrong) ? 'numbers' : `“${wrong}”`;
    return `Please use letters, not ${what}.`;
  }

  return TWO_LETTERS.test(name) && !LOOSE_SIGN.test(name)
    ? ''
    : 'Please enter your full name, for example Emily Tan.';
}

// "99 Shoe Repair" is a business, "99" or "@" is not.
// The server uses the same rule (isBusinessName in includes/helpers.php)
function businessNameMistake(field) {
  const name = field.value.trim();
  if (!name) return 'Business or workshop name is required.';

  return TWO_LETTERS.test(name)
    ? ''
    : 'Please use letters, for example Tan Shoe Repair.';
}

// Digits, and between them any kind of space or hyphen (\p{Z}, \p{Pd}), dots or
// brackets: 012-345 6789, +60 12 345 6789, (03) 2123 4567
const PHONE = /^[+(]{0,2}\d([\p{Z}\p{Pd}().]{0,3}\d)*$/u;

// Malaysian phone numbers. The server uses the same rule (phoneNumber in
// includes/helpers.php)
function phoneMistake(field) {
  // A number copied from Contacts comes with invisible marks
  const typed = field.value.replace(/\p{Cf}/gu, '').trim();
  if (!typed) return 'Phone number is required.';

  if (!PHONE.test(typed)) {
    return 'Please use numbers only, for example 0123456789.';
  }

  const number = typed.replace(/\D/g, '').replace(/^600?/, '0'); // +60 12 is 012
  const start = number.match(/^(01\d?|0[3-9])/)?.[0];
  if (!start) return 'Please start with 01, or 03 to 09 for a landline.';

  let digits = 9; // 04-123 4567
  if (/^0[13]/.test(start)) digits = 10; // 012-345 6789 and 03-2123 4567
  if (/^01[15]/.test(start)) digits = 11; // 011-2345 6789

  return number.length === digits
    ? ''
    : `${start} numbers have ${digits} digits. Yours has ${number.length}.`;
}

// The password somebody already has. It may be nothing but spaces.
const passwordNeeded = (message) => (field) => (field.value ? '' : message);

const newPasswordNeeded = (message) => (field) =>
  field.value ? newPasswordMistake(field) : message;

// The rules come with the field (includes/passwords.php)
function newPasswordMistake(input) {
  if (input.value.length < input.minLength) {
    return `Password must contain at least ${input.minLength} characters.`;
  }
  if (input.dataset.common.split(' ').includes(input.value.toLowerCase())) {
    return 'Password is too easy to guess.';
  }
  return '';
}

// The new password once more: sameAs('password', 'Please confirm it.')
const sameAs = (name, message) => (field) => {
  if (!field.value) return message;

  const isSame = field.value === field.form.elements[name].value;
  return isSame ? '' : 'Passwords do not match.';
};
