/* ==========================================================================
   FORMS (forms.js)
   What every page with fields has in common. Each page's own script only says
   which fields it needs and what can be wrong with them (see checkForm).
   ========================================================================== */

// ----------------------------------------------------------------------
// 1. THE EYE AT THE END OF A PASSWORD
// ----------------------------------------------------------------------
// Says out loud what everybody else can see, for people with a screen reader
const spoken = document.createElement('p');
spoken.className = 'visually-hidden';
spoken.setAttribute('role', 'status');
document.body.prepend(spoken);

document.querySelectorAll('.password-wrap').forEach((wrap) => {
  const [input, button] = wrap.children;

  // forms.css draws the eye that fits: open to show, crossed out to hide
  function show(isShown) {
    input.type = isShown ? 'text' : 'password';
    button.setAttribute(
      'aria-label',
      isShown ? 'Hide password' : 'Show password',
    );
  }

  button.addEventListener('click', () => {
    const { type, selectionStart, selectionEnd } = input;
    const isShown = type === 'password';

    show(isShown);
    if (input === document.activeElement) {
      input.setSelectionRange(selectionStart, selectionEnd);
    }
    spoken.textContent = `Your password is ${isShown ? 'visible' : 'hidden'}.`;
  });

  // The cursor stays in the field: a click on the eye isn't leaving it
  button.addEventListener('mousedown', (event) => event.preventDefault());

  // Even when it can be read, a password is no text to correct
  input.spellcheck = false;
  input.setAttribute('autocapitalize', 'none');
  input.setAttribute('autocorrect', 'off');

  // It is sent as a password again, so the browser doesn't remember it like a
  // name or a street
  document.addEventListener('submit', (event) => {
    if (event.target === input.form && !event.defaultPrevented) show(false);
  });

  input.form?.addEventListener('reset', () => show(false));
  button.hidden = false;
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
    if (wrong) {
      box.classList.remove('is-right');
      field.setAttribute('aria-invalid', 'true');
    } else field.removeAttribute('aria-invalid');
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
// A form in steps (stepper.js) has a button for each step. A button with
// data-ready has its colour from the start (login.php).
//
// rules has one function for each field the form needs, under the field's name
// or id. It gets the field and returns what is wrong with it, or ''. NOT_YET
// means: no mistake, but another field has to be right first.
const NOT_YET = 'not yet';

function checkForm(form, rules) {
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
      waitsFor: form.elements[findMistake.waitsFor], // see sameAs
      isSeen: false, // has somebody been here and gone on?
      message: '', // the last one from here
    };
  });

  const findField = (element) =>
    fields.find(({ box }) => box.contains(element));

  // Each button needs the fields above it: all of them, or those up to its step
  const buttons = [...form.querySelectorAll('[type="submit"]')].map(
    (element) => ({
      element,
      needs: fields.filter(
        ({ box }) =>
          box.compareDocumentPosition(element) &
          Node.DOCUMENT_POSITION_FOLLOWING,
      ),
    }),
  );
  const hasMistakes = ({ needs }) => needs.some((field) => field.mistake());
  // Right here, or in the field that this one waits for
  const isBeingTypedIn = ({ control, waitsFor }) =>
    [control, waitsFor].includes(document.activeElement) &&
    document.activeElement.matches(TYPED);

  // Green, red, or neither while it's too early to complain
  function show(field, isTooEarly) {
    const mistake = field.mistake();
    const now = field.error.textContent;
    // The server knows more, for example that an email is taken. What it has
    // said stays until the field is changed (section 2) or sent again.
    if (!mistake && now && now !== field.message) return;

    field.message = isTooEarly || mistake === NOT_YET ? '' : mistake;
    field.box.classList.toggle(
      'is-right',
      !mistake && !ONLY_THE_SERVER_KNOWS.includes(field.control.autocomplete),
    );
    if (now !== field.message) field.error.textContent = field.message;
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

    buttons.forEach((button) => {
      if ('ready' in button.element.dataset) return;
      button.element.setAttribute('aria-disabled', String(hasMistakes(button)));
    });
  }

  // Typing, choosing or ticking, and the browser filling in an address
  function onChange({ type, target }) {
    const isText = target.matches(TYPED);
    if (isText && type === 'change') return; // somebody leaves, see focusout

    const field = findField(target);
    const isTyping = isText && target === document.activeElement;
    // A new password turns green at once, together with the list below it
    const isDone =
      target.autocomplete === 'new-password' && field?.mistake() === '';
    if (field && (!isTyping || isDone)) field.isSeen = true;
    refresh(isTyping);
  }

  form.addEventListener('input', onChange);
  form.addEventListener('change', onChange);

  // Another state: nobody has chosen one of its cities yet, so no mark there. On
  // the form itself it means all fields: the page has filled them in again.
  form.addEventListener('restart', ({ target }) => {
    const restarted = target === form ? fields : [findField(target)];
    restarted.forEach((field) => {
      clearTimeout(field.leaving);
      field.isSeen = false;
      field.error.textContent = '';
      show(field, true);
    });
    refresh();
  });

  form.addEventListener('focusout', ({ target }) => {
    const field = findField(target);
    if (!field) return;

    // A moment later, because a long message moves what is below it. The
    // click that ended the typing has to reach its link or button first.
    field.leaving = setTimeout(() => {
      if (field.box.contains(document.activeElement)) return; // only at the eye
      field.isSeen = true;
      refresh();
    }, 200);
  });

  // As long as something is wrong, the grey button and the Enter key send
  // nothing. They show what is wrong, and section 2 goes to the first mistake.
  form.addEventListener('submit', (event) => {
    const button = buttons.find(({ element }) => !element.closest('[hidden]'));
    if (!hasMistakes(button)) {
      fields.forEach(({ error }) => (error.textContent = ''));
      return;
    }

    event.preventDefault();
    button.needs.forEach((field) => {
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

// How much room is left in a field, once there isn't much. Returns how to look again, for when
// it was the page that has filled it in.
function lettersLeft(field, note) {
  function show() {
    const letters = field.maxLength - field.textLength;
    note.hidden = letters > 100;
    note.textContent = `${letters} ${letters === 1 ? 'character' : 'characters'} left`;
    if (letters === 0) spoken.textContent = 'There is no room for more words.';
  }
  field.addEventListener('input', show);
  return show;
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

// A box to tick: ticked('Please agree to the terms.')
const ticked = (message) => (box) => (box.checked ? '' : message);

// The two lists of a place. data-typed has words that aren't one of the names,
// and that is nothing when somebody has emptied the field (pick-list.js).
const stateMistake = (list) => {
  const { typed = list.value } = list.dataset;
  if (!typed.trim()) return 'Please select your state.';
  return typed === list.value ? '' : 'Please choose a state from the list.';
};

const cityMistake = (list) => {
  if (list.disabled) return 'Please select a state first.';
  const { typed = list.value } = list.dataset;
  if (!typed.trim()) return 'Please select your city or area.';
  return typed === list.value ? '' : 'Please choose a place from the list.';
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

// For a new account. data-taken is the address that the server has just refused.
function newEmailMistake(field) {
  const email = field.value.trim().toLowerCase();
  const isTaken = email !== '' && email === field.dataset.taken.toLowerCase();

  return isTaken
    ? 'This email is already registered. Please log in instead.'
    : emailMistake(field);
}

// Asks the server if nobody has an account with this address, before the next step of a sign-up
// (takeSteps in stepper.js). Without an answer somebody can go on: the server looks again when it
// saves the account.
async function isEmailFree(field) {
  const email = field.value.trim();
  if (email === field.dataset.free) return true; // it has said so before

  try {
    const response = await fetch('api/check-email.php', {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: new URLSearchParams({
        email,
        csrf_token: field.form.elements.csrf_token.value,
      }),
      signal: AbortSignal.timeout?.(8000),
    });
    if (!response.ok) return true;
    const { isTaken } = await response.json();
    field.dataset[isTaken ? 'taken' : 'free'] = email;
  } catch {
    return true;
  }
  return field.dataset.free === field.value.trim();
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

// What an expert writes about their work: 20 to 300 characters.
// The server uses the same rule (isDescription in includes/helpers.php)
function descriptionMistake(field) {
  const { length } = [...field.value.trim()]; // an emoji is one character
  if (length === 0) return 'Professional description is required.';

  const missing = 20 - length;
  const extra = length - 300;
  const characters = (count) => (count === 1 ? 'character' : 'characters');
  if (missing > 0) return `Please add ${missing} more ${characters(missing)}.`;
  return extra > 0 ? `Please remove ${extra} ${characters(extra)}.` : '';
}

// Digits, and between them any kind of space or hyphen (\p{Z}, \p{Pd}), dots or
// brackets: 012-345 6789, +60 12 345 6789, (03) 2123 4567
const PHONE = /^[+(]{0,2}\d([\p{Z}\p{Pd}().]{0,3}\d)*$/u;

// Malaysian phone numbers. The server uses the same rule (phoneNumber in
// includes/helpers.php). After a fixed +60 (section 7) nobody has to type the
// 0, so there the messages don't count it.
function phoneMistake(field) {
  const hasCode = field.closest('.phone-wrap') !== null;

  // A number copied from Contacts comes with invisible marks
  const typed = field.value.replace(/\p{Cf}/gu, '').trim();
  if (!typed) return 'Phone number is required.';

  if (!PHONE.test(typed)) {
    return `Please use numbers only, for example ${hasCode ? '12 345 6789' : '0123456789'}.`;
  }

  let number = typed.replace(/\D/g, '').replace(/^600?/, '0'); // +60 12 is 012
  if (hasCode && /^\(?[1-9]/.test(typed)) number = number.replace(/^0?/, '0');

  const start = number.match(/^(01\d?|0[3-9])/)?.[0];
  if (!start) {
    return hasCode
      ? 'Please start with 1, or 3 to 9 for a landline.'
      : 'Please start with 01, or 03 to 09 for a landline.';
  }

  let digits = 9; // 04-123 4567
  if (/^0[13]/.test(start)) digits = 10; // 012-345 6789 and 03-2123 4567
  if (/^01[15]/.test(start)) digits = 11; // 011-2345 6789

  const missing = digits - number.length;
  if (missing === 0) return '';
  if (!hasCode) {
    if (missing > 0 && field.dataset.short) return field.dataset.short;
    return `${start} numbers have ${digits} digits. Yours has ${number.length}.`;
  }

  const unit = Math.abs(missing) === 1 ? 'digit' : 'digits';
  return missing > 0
    ? `Please add ${missing} more ${unit}.`
    : `Please remove ${-missing} ${unit}.`;
}

// The password somebody already has. It may be nothing but spaces.
const passwordNeeded = (message) => (field) => (field.value ? '' : message);

// data-short is what the field says while the password is too short, in place of how much is
// missing. A phone number can have that too.
const newPasswordNeeded = (message) => (field) => {
  if (!field.value) return message;
  const { mistake, met } = checkPassword(field);
  return (!met.length && field.dataset.short) || mistake;
};

// The new password once more: sameAs('password', 'Please confirm it.'). It can't
// be right before the first one is, and it doesn't turn red while somebody is
// still changing that one.
function sameAs(name, message, different = 'Passwords do not match.') {
  const findMistake = (field) => {
    const first = field.form.elements[name];
    if (!field.value) return message;
    if (field.value !== first.value) return different;
    return checkPassword(first).mistake ? NOT_YET : '';
  };
  findMistake.waitsFor = name;
  return findMistake;
}

// ----------------------------------------------------------------------
// 6. A NEW PASSWORD
// ----------------------------------------------------------------------
// Which rules it meets, how strong it is, and what is wrong with it. The field
// brings the numbers and lists along, and the server uses the same rule
// (newPasswordError in includes/passwords.php).
function checkPassword(input) {
  const rules = JSON.parse(input.dataset.rules);
  const letters = Array.from(input.value);
  const why = easyParts(input.value, rules, aboutPerson(input));

  const count = (code) => why.filter((each) => each === code).length;
  const personal = count('personal_password');
  const rest = letters.filter((_, i) => why[i] === '');
  const easy = why.length - rest.length;

  const isLong = letters.length >= rules.minLength;
  const isMostlyEasy = easy >= 6 && easy > rest.length;

  let mistake = '';
  if (rest.length < rules.minRest && (isMostlyEasy || isLong)) {
    // This comes first: more of the same won't help
    const codes = ['common_password', 'pattern_password', 'personal_password'];
    codes.sort((a, b) => count(b) - count(a));
    mistake = rules.messages[codes[0]];
  } else if (!isLong) {
    const missing = rules.minLength - letters.length;
    mistake = `Please add ${missing} more character${missing === 1 ? '' : 's'}.`;
  } else if (new TextEncoder().encode(input.value).length > rules.maxBytes) {
    mistake = rules.messages.long_password;
  }

  // The list has no tick at the first letters, when nobody can say yet
  const met = {
    length: isLong,
    common: rest.length + personal >= rules.minRest,
    personal:
      rest.length >= rules.minRest ||
      (personal === 0 && letters.length >= rules.minRest),
  };

  let strength = 0;
  if (Object.values(met).every(Boolean)) strength = strengthOf(rest);
  else if (letters.length) strength = 1;

  return { mistake, met, strength };
}

// Weak is for a password that doesn't meet every rule. For the others, each
// character that isn't easy to guess is a point, and so is each step from
// letters to spaces, numbers or capitals and back.
const STRENGTH = ['Strength', 'Weak', 'Fair', 'Good', 'Strong'];

function strengthOf(rest) {
  const kindOf = (letter) =>
    [/\p{Lu}/u, /\p{L}/u, /\p{N}/u].findIndex((kind) => kind.test(letter));
  const steps = rest.filter(
    (letter, i) => i > 0 && kindOf(letter) !== kindOf(rest[i - 1]),
  );

  const points = rest.length + steps.length;
  if (points < 13) return 2;
  return points < 18 ? 3 : 4;
}

// What we know about the person: from this form, or from the account
const aboutPerson = ({ form, dataset }) =>
  ['fullName', 'businessName', 'email']
    .map((name) => form.elements[name]?.value ?? '')
    .concat(dataset.about)
    .join(' ');

// Goes through a password character by character: why is this one easy to guess?
// '' means that it isn't.
// The server has the same function (easyParts in includes/passwords.php).
function easyParts(password, { maxBytes, words, alone, rows, signs }, about) {
  const plainLetter = (letter) =>
    signs[letter.toLowerCase()] ?? letter.toLowerCase();

  // A longer one is refused anyway
  const typed = Array.from(password)
    .slice(0, maxBytes)
    .map((letter) => letter.toLowerCase());
  const plain = typed.map(plainLetter);
  const why = typed.map(() => '');

  const mark = (start, length, code) => {
    for (let i = start; i < start + length; i++) why[i] ||= code;
  };
  const markWords = (list, code) =>
    list.forEach((text) => {
      const word = Array.from(text, plainLetter);
      plain.forEach((_, i) => {
        if (word.every((letter, j) => letter === plain[i + j])) {
          mark(i, word.length, code);
        }
      });
    });

  markWords(words, 'common_password');

  // The only word, whatever numbers and signs are around it
  const isLetter = (one) => /^\p{L}/u.test(one);
  if (` ${alone} `.includes(` ${typed.filter(isLetter).join('')} `)) {
    typed.forEach((one, i) => isLetter(one) && mark(i, 1, 'common_password'));
  }

  // Three at a time: "123" or "qwe", "aaa", and what was there before
  const seen = new Set();
  for (let i = 0; i < typed.length - 2; i++) {
    const three = typed.slice(i, i + 3).join('');
    if (
      rows.includes(three) ||
      three === typed[i].repeat(3) ||
      seen.has(three)
    ) {
      mark(i, 3, 'pattern_password');
    }
    seen.add(three);

    // A year, because "word + year" is the next thing to try
    if (/^(19|20)\d\d$/.test(typed.slice(i, i + 4).join(''))) {
      mark(i, 4, 'pattern_password');
    }
  }

  // "Emily Tan" and "emily99@gmail.com": Emily, Tan, gmail, com
  markWords(
    about.match(/[\p{L}\p{M}]{3,}|\p{N}{3,}/gu) ?? [],
    'personal_password',
  );

  return why;
}

// While somebody types: the strength, the list, the line below it, and whether
// the second password is the same. None of this is an error yet, so nothing is
// red. checkForm shows a mistake once they leave the field.
document.querySelectorAll('[data-rules]').forEach((input) => {
  const box = input.closest('.form-field');
  const meter = box.querySelector('.strength');
  if (!meter) return; // My account has less (account-security.js)
  const word = meter.lastElementChild;
  const list = box.querySelectorAll('[data-rule]');
  const note = box.querySelector('.field-note');

  // Where the page is quiet (is-quiet), this line is all there is at first. The
  // rest opens when somebody comes to the field, and stays open: closing it
  // would move the next field away from under the click on it.
  const hint = note.textContent;
  const tip = note.dataset.tip ?? hint;
  let isOpen = !box.classList.contains('is-quiet');

  // Hidden, for password managers: the login name that belongs to the password
  const login = input.form.querySelector('[autocomplete="username"]');
  const { email } = input.form.elements;

  // The next field is the same password once more
  const again = box.nextElementSibling.querySelector('input');
  const matching = box.nextElementSibling.querySelector('.field-note');

  function update() {
    const { mistake, met, strength } = checkPassword(input);

    isOpen ||= input.value !== '';
    box.classList.toggle('is-closed', !isOpen);

    meter.dataset.level = strength;
    word.textContent = STRENGTH[strength];

    list.forEach((item) => {
      const isMet = met[item.dataset.rule];
      item.classList.toggle('is-met', isMet);
      item.firstElementChild.textContent = isMet ? 'Done:' : 'Not yet:';
    });

    if (!input.value) note.textContent = isOpen ? tip : hint;
    else if (mistake) note.textContent = mistake;
    else if (strength === 4) note.textContent = 'Great, this is hard to guess.';
    else {
      note.textContent = 'You can use this. Another word makes it stronger.';
    }

    const isSame = again.value !== '' && again.value === input.value;
    const isBeginning = input.value.startsWith(again.value);

    let news = '';
    if (isSame && mistake) news = 'They match, but it isn’t strong enough.';
    else if (isSame) news = 'Passwords match.';
    else if (!isBeginning) news = matching.dataset.different;

    matching.classList.toggle('is-ok', isSame && !mistake);
    if (matching.textContent !== news) matching.textContent = news;

    if (email) login.value = email.value;
  }

  // A screen reader says it once somebody stops typing, not at every letter
  let pause;
  input.addEventListener('input', () => {
    clearTimeout(pause);
    pause = setTimeout(() => {
      if (!input.value || input !== document.activeElement) return;
      spoken.textContent = `Password strength: ${word.textContent}. ${note.textContent}`;
    }, 1000);
  });

  input.addEventListener('focus', () => {
    isOpen = true;
    update();
  });

  // The name and email count too, so every field of the form is listened to
  input.form.addEventListener('input', update);
  input.form.addEventListener('change', update);
  window.addEventListener('pageshow', update);
  meter.hidden = false;
  update();
});

// ----------------------------------------------------------------------
// 7. A PHONE NUMBER AFTER +60
// ----------------------------------------------------------------------
// The +60 is there already, so typed or pasted once more it goes away. So does
// the 0 that takes its place inside Malaysia, but only when somebody leaves the
// field: a 0 that disappears at once would look like a broken key.
const CODE_AGAIN = /^[\s(]*(\+\s*60|0060|60(?=\D{0,3}[013-9]))[).]*/;

document.querySelectorAll('.phone-wrap input').forEach((input) => {
  function change(value) {
    if (value === input.value) return;

    // The cursor stays where it was, seen from the end
    const behind = input.value.length - input.selectionEnd;
    input.value = value;
    const place = Math.max(0, value.length - behind);
    if (input === document.activeElement) input.setSelectionRange(place, place);
  }

  input.addEventListener('input', () => {
    // The space or hyphen after it goes too, and invisible marks anywhere
    const plain = input.value.replace(/\p{Cf}/gu, '');
    change(plain.replace(CODE_AGAIN, '').replace(/^[\s\p{Pd}]+/u, ''));
  });
  input.addEventListener('change', () => {
    const plain = input.value.replace(/[()]/g, '');
    change(plain.replace(/^\s*0[\s\p{Pd}]*(?=[13-9])/u, ''));
  });
});

// ----------------------------------------------------------------------
// 8. A BUTTON THAT IS BUSY
// ----------------------------------------------------------------------
// From sending the form until the next page is there, the button says what it
// is doing (data-busy). Another click in between sends nothing.
document.querySelectorAll('[data-busy]').forEach((button) => {
  const label = button.innerHTML;

  document.addEventListener('submit', (event) => {
    if (event.target !== button.form || event.defaultPrevented) return;

    if (button.classList.contains('is-busy')) {
      event.preventDefault();
      return;
    }
    button.style.minWidth = `${button.offsetWidth}px`; // what is beside it stays where it is
    button.classList.add('is-busy');
    button.textContent = button.dataset.busy;
    spoken.textContent = button.dataset.busy;
  });

  function rest() {
    button.classList.remove('is-busy');
    button.style.minWidth = '';
    button.innerHTML = label;
  }

  // After "Back" the page can be the same one as before. A page that sends the
  // form by itself says when the answer is there.
  window.addEventListener('pageshow', rest);
  button.form.addEventListener('answered', rest);
});
