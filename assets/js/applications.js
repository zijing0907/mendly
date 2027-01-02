/* ==========================================================================
   APPLICATIONS (applications.js): what admins decide about new experts (admin/experts.php)
   1. Deciding   2. Taking it back   3. Words for the expert   4. Which button   5. Photos
   After lightbox.js and workbench.js. The rules are on the server (includes/applications.php).
   ========================================================================== */
// ----------------------------------------------------------------------
// 1. DECIDING
// ----------------------------------------------------------------------
// What was written about somebody, for each of the two questions (section 3)
const draftOf = (id, action) => `${id}-${action}`;
const forgetDrafts = (id) =>
  ['ask', 'reject'].forEach((action) => keepDraft(draftOf(id, action), ''));

// If somebody else was faster: the next one, or how this one stands now
function waysOn({ state }, { id, name }) {
  if (state === 'pending') {
    return [goTo(id, `See ${name}’s application`), goToNext(id)];
  }
  forgetDrafts(id); // it is too late for these
  const page = `pages/expert-profile.php?id=${id}`;
  const see = {
    approved: {
      words: `See ${name}’s page`,
      act: () => window.location.assign(page),
    },
    rejected: goTo(id, `See ${name}’s application`),
  };
  return [goToNext(id), see[state] ?? { words: 'Go back' }];
}

const notSaved = (text) => ({
  title: 'That wasn’t saved',
  text: `${text} Check your connection, then try again.`,
});

// A form with files in it has more time than others (ask() in tools.js), so this goes the same
// way: behind it, an email server can take a while.
function fieldsOf(form, action) {
  const fields = new FormData(form);
  fields.delete('csrf_token'); // askWriting() sends the one that counts now
  fields.set('action', action);
  return fields;
}

// Approves or rejects. Then the next one opens.
const decideAbout = (person, form, action, options) =>
  decide(fieldsOf(form, action), {
    ...options,
    done: async ({ said, decision }) => {
      options.sheet?.close();
      forgetDrafts(person.id);
      await openNext(person.id, said, () => takeBack(person, decision));
    },
  });

const approve = (person, form, button) =>
  decideAbout(person, form, 'approve', {
    button,
    words: 'Approving…',
    unsaved: notSaved(`${person.name} isn’t approved yet.`),
    late: (answer) => waysOn(answer, person),
  });

// ----------------------------------------------------------------------
// 2. TAKING IT BACK, for a few minutes
// ----------------------------------------------------------------------
const takeBack = ({ id, name }, decision, button) =>
  decide(
    { action: 'undo', id, decision },
    {
      button,
      words: 'Undoing…',
      unsaved: notSaved(`The decision about ${name} still stands.`),
      late: () => [goTo(id, `See ${name}’s application`), { words: 'Go back' }],
      done: ({ said }) => openAgain(id, said),
    }
  );

// ----------------------------------------------------------------------
// 3. WORDS FOR THE EXPERT: what an admin needs, or why it is a no
// ----------------------------------------------------------------------
// The same words as on the server
const NOTHING_WRITTEN = {
  ask: () => 'Say what you need.',
  reject: (name) => `Add a reason. ${name} will see it.`,
};
const ROOM_LEFT = 50; // from here on it says how many characters are left

const noteSheet = (action) =>
  workbench.querySelector(`[data-note="${action}"]`);

// What is wrong stands below the field until somebody writes again
function showNoteMistake(sheet, text) {
  const field = sheet.querySelector('textarea');
  field.closest('.case-field').classList.toggle('is-wrong', text !== '');
  field.setAttribute('aria-invalid', String(text !== ''));
  sheet.querySelector('.field-error').textContent = text;
  if (text) field.focus();
}

function showRoom(sheet) {
  const { maxLength, textLength } = sheet.querySelector('textarea');
  const room = maxLength - textLength;
  const note = sheet.querySelector('.field-note');
  note.hidden = room > ROOM_LEFT;
  note.textContent = `${room} ${room === 1 ? 'character' : 'characters'} left`;
}

// What was written about this one before is still there
function openNote(action, { id, name }, seen) {
  const sheet = noteSheet(action);
  const { elements } = sheet.querySelector('form');
  elements.id.value = id;
  elements.seen.value = seen;
  elements.note.value = drafts[draftOf(id, action)] ?? '';
  sheet.querySelectorAll('[data-first]').forEach((place) => {
    place.textContent = name;
  });
  showNoteMistake(sheet, '');
  showRoom(sheet);
  openDialog(sheet); // sheet.js
}

async function sendNote(sheet, form, button) {
  const { note: action } = sheet.dataset;
  const { id, note } = form.elements;
  const person = {
    id: id.value,
    name: sheet.querySelector('[data-first]').textContent,
  };
  if (!note.value.trim()) {
    showNoteMistake(sheet, NOTHING_WRITTEN[action](person.name));
    return;
  }

  const options = {
    button,
    field: note,
    sheet,
    late: (answer) => {
      sheet.close();
      return waysOn(answer, person);
    },
  };
  sheet.classList.add('is-sending'); // it can't be closed meanwhile (sheet.js)
  const errors = await (action === 'reject'
    ? decideAbout(person, form, action, {
        ...options,
        words: 'Rejecting…',
        unsaved: notSaved(`${person.name} isn’t rejected yet.`),
      })
    : decide(fieldsOf(form, action), {
        ...options,
        words: 'Sending…',
        unsaved: {
          title: 'That wasn’t sent',
          text: `${person.name} hasn’t been asked yet. Check your connection, then try again.`,
        },
        // It stays open, and in its place
        done: async ({ said }) => {
          sheet.close();
          keepDraft(draftOf(person.id, action), '');
          await goTo(person.id).act();
          say(said);
        },
      }));
  sheet.classList.remove('is-sending');
  if (errors) showNoteMistake(sheet, errors.note);
}

workbench.querySelectorAll('.note-sheet').forEach((sheet) => {
  if (sheet.open) sheet.close(); // the page came back without scripts
  sheet.addEventListener('input', ({ target }) => {
    const id = sheet.querySelector('form').elements.id.value;
    keepDraft(draftOf(id, sheet.dataset.note), target.value);
    showNoteMistake(sheet, '');
    showRoom(sheet);
  });
});

// ----------------------------------------------------------------------
// 4. WHICH BUTTON
// ----------------------------------------------------------------------
workbench.addEventListener('submit', (event) => {
  const form = event.target;
  const button = event.submitter;
  const sheet = form.closest('.note-sheet');
  if (!sheet && !form.matches('[data-decide]')) return;
  event.preventDefault();
  if (isDeciding) return;
  if (sheet) {
    sendNote(sheet, form, button ?? form.querySelector('.btn-main'));
    return;
  }

  const { id, seen, decision } = form.elements;
  const person = { id: id.value, name: form.dataset.name };
  if (button.value === 'approve') approve(person, form, button);
  else if (button.value === 'undo') takeBack(person, decision.value, button);
  else openNote(button.value, person, seen.value);
});

// ----------------------------------------------------------------------
// 5. PHOTOS, large (lightbox.js)
// ----------------------------------------------------------------------
workbench.addEventListener('click', (event) => {
  const photo = event.target.closest('[data-photos] a');
  if (!photo || !isPlainClick(event)) return;
  event.preventDefault();
  const all = [...photo.closest('[data-photos]').querySelectorAll('a')];
  enlarge(
    all.map(({ href, dataset }) => ({ src: href, caption: dataset.caption })),
    all.indexOf(photo)
  );
});
