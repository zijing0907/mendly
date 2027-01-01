/* ==========================================================================
   INQUIRIES (inquiries.js): what admins do about what people write (admin/inquiries.php)
   1. The reply   2. Resolving   3. Taking it back   4. From somebody's own email app
   After workbench.js. The rules are on the server (includes/inquiries.php).
   ========================================================================== */
// Ways to go on once somebody else was faster, or Mendly isn't sure
const goToNext = (id) => ({
  words: 'Open the next one',
  act: () =>
    show(addressWith({ next: id, id: '', page: '' }), {
      step: 'replace',
      focus: ['#caseTitle', '#queueTitle'],
    }),
});

const goTo = (id, name) => ({
  words: `See ${name}’s inquiry`,
  act: () =>
    show(addressWith({ id, page: '' }), {
      step: 'replace',
      focus: ['#caseTitle'],
    }),
});

// ----------------------------------------------------------------------
// 1. THE REPLY
// ----------------------------------------------------------------------
const replyField = () => document.getElementById('reply');

// What is wrong stands below the field until somebody writes again
function showMistake(text) {
  const field = replyField();
  field.closest('.case-field').classList.toggle('is-wrong', text !== '');
  field.setAttribute('aria-invalid', String(text !== ''));
  document.getElementById('replyError').textContent = text;
  if (text) field.focus();
}

// The same words as on the server
function hasReply() {
  const isThere = replyField().value.trim() !== '';
  showMistake(isThere ? '' : 'Write a reply first.');
  return isThere;
}

workbench.addEventListener('input', ({ target }) => {
  if (target === replyField()) showMistake('');
});

// ----------------------------------------------------------------------
// 2. RESOLVING
// ----------------------------------------------------------------------
// With a reply or without one. Undoing it also brings back what wasn't sent (draft).
async function resolve(fields, { id, name, button, words, unsaved, draft }) {
  const errors = await decide(fields, {
    button,
    words,
    unsaved: unsaved ?? {
      title: 'That wasn’t saved',
      text: `${name}’s inquiry isn’t resolved yet. Check your connection, then try again.`,
    },
    late: [goToNext(id), goTo(id, name)],
    done: async ({ said, decision }) => {
      keepDraft(id, '');
      const undo = () =>
        putBack({ action: 'undo', id, decision }, { name, draft });
      await openNext(id, said, decision ? undo : null);
    },
  });
  if (errors) showMistake(errors.reply);
}

// Sends it from Mendly. An email server can take a while, and a form with files in it has more
// time than others (ask() in tools.js), so this one goes the same way.
function sendReply(form, { id, name, button }) {
  if (!hasReply()) return;
  const fields = new FormData(form);
  fields.delete('csrf_token'); // askWriting() sends the one that counts now
  fields.set('action', 'reply');
  resolve(fields, {
    id,
    name,
    button,
    words: 'Sending…',
    unsaved: {
      title: 'We got no answer',
      text: `Your reply to ${name} may not have been sent. Try again: it never goes out twice.`,
    },
  });
}

// An admin has replied from their own email app, and says so
const confirmReply = ({ id, name, reply, key }, button) =>
  resolve(
    { action: 'confirm', id, reply, send_key: key },
    { id, name, button, words: 'Saving…', draft: reply }
  );

// Without a reply. If there is one in the field, nothing happens to it before somebody says so.
async function markAsResolved(form, { id, name, button }) {
  keepHere(MAIL, null); // the question after an email (section 4) would be the same as this one
  const reply = replyField().value;
  const withoutReply = () =>
    resolve(
      { action: 'resolve', id },
      { id, name, button, words: 'Saving…', draft: reply }
    );
  if (!reply.trim()) {
    withoutReply();
    return;
  }

  if (document.getElementById('sendByEmail')) {
    const answer = await askIfSent(name, 'No, resolve without a reply');
    const key = form.elements.send_key.value;
    if (answer === 'yes') confirmReply({ id, name, reply, key }, button);
    if (answer === 'no') withoutReply();
    return;
  }
  const answer = await choose({
    title: 'Resolve without replying?',
    text: `Your reply to ${name} hasn’t been sent, and it will be discarded.`,
    yes: 'Keep writing',
    no: 'Discard and resolve',
  });
  if (answer === 'yes') replyField().focus();
  if (answer === 'no') withoutReply();
}

// ----------------------------------------------------------------------
// 3. TAKING IT BACK: right after resolving it, or later
// ----------------------------------------------------------------------
// It opens again, because somebody wants to do something about it
function putBack(fields, { name, button, draft = '' }) {
  const { id } = fields;
  return decide(fields, {
    button,
    words: 'Reopening…',
    unsaved: {
      title: 'That wasn’t saved',
      text: `${name}’s inquiry is still resolved. Check your connection, then try again.`,
    },
    late: [goTo(id, name), { words: 'Go back' }],
    done: async ({ said }) => {
      if (draft) keepDraft(id, draft);
      const isCase = workbench.classList.contains('is-case');
      await show(addressWith({ id, show: '', page: '' }), {
        step: isCase ? 'replace' : 'push',
        focus: ['#caseTitle'],
      });
      say(said);
    },
  });
}

workbench.addEventListener('submit', (event) => {
  const form = event.target;
  const button = event.submitter;
  if (!form.matches('[data-decide]')) return;
  event.preventDefault();

  const id = form.elements.id.value;
  const { name } = form.dataset;
  if (button.value === 'reply') {
    sendReply(form, { id, name, button });
  } else if (button.value === 'resolve') {
    markAsResolved(form, { id, name, button });
  } else {
    const decision = form.elements.decision.value;
    putBack({ action: button.value, id, decision }, { name, button });
  }
});

// ----------------------------------------------------------------------
// 4. FROM SOMEBODY'S OWN EMAIL APP, while Mendly has no email server
// ----------------------------------------------------------------------
const MAIL = `mendly-mail-${workbench.dataset.admin}`;
const LONGEST_MAILTO = 2000; // Windows cuts off longer addresses

const askIfSent = (name, no) =>
  choose({
    title: `Did you reply to ${name}?`,
    text: 'Mendly can’t see emails you send.',
    yes: 'Yes, mark as resolved',
    no,
  });

// Opens the app with the reply in an email. A long one has to be pasted.
async function openEmailApp(mailto, reply) {
  const body = encodeURIComponent(reply.replace(/\n/g, '\r\n'));
  let address = `${mailto}&body=${body}`;
  if (address.length > LONGEST_MAILTO) {
    address = mailto;
    const isCopied = await navigator.clipboard
      ?.writeText(reply)
      .then(() => true)
      .catch(() => false);
    say(
      isCopied
        ? 'This reply is too long to fill in, so we’ve copied it. Paste it into your email.'
        : 'This reply is too long to fill in. Copy it from here into your email.',
      Boolean(isCopied)
    );
  }
  isLeaving = true; // some browsers would ask whether to leave this page
  window.location.href = address;
  setTimeout(() => {
    isLeaving = false;
  }, 1000);
}

workbench.addEventListener('click', (event) => {
  const link = event.target.closest('#sendByEmail');
  if (!link) return;
  event.preventDefault();
  if (isDeciding || !hasReply()) return;

  const form = link.closest('form');
  const reply = replyField().value.trim();
  keepHere(MAIL, {
    id: form.elements.id.value,
    name: form.dataset.name,
    key: form.elements.send_key.value,
    reply,
  });
  openEmailApp(link.getAttribute('href'), reply);
  // If no app has opened, nobody comes back from it either
  setTimeout(() => {
    if (document.hasFocus()) askAfterEmail();
  }, 3000);
});

// Once they are back, also if the page has loaded again meanwhile
async function askAfterEmail() {
  const mail = keptHere(MAIL);
  if (!mail || document.hidden || document.querySelector('dialog[open]')) {
    return;
  }
  keepHere(MAIL, null);
  const answer = await askIfSent(mail.name, 'Not yet');
  const isOpen = caseNow().dataset.id === mail.id;
  const button = isOpen ? document.getElementById('sendByEmail') : null;
  if (answer === 'yes') confirmReply(mail, button);
}

window.addEventListener('focus', askAfterEmail);
document.addEventListener('visibilitychange', askAfterEmail);
askAfterEmail();
