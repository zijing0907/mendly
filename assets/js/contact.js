/* ==========================================================================
   CONTACT US (contact.js), pages/contact.php
   1. What the form needs   2. How long the message is   3. Sending it   4. Another one
   After pick-list.js, forms.js and tools.js.
   ========================================================================== */
{
  const get = (id) => document.getElementById(id);
  const card = get('write');
  const form = get('contactForm');
  const { message } = form.elements;
  const most = Number(message.dataset.most);

  // As the server counts them: an emoji is one
  const lengthOf = (text) => [...text].length;

  // ----------------------------------------------------------------------
  // 1. WHAT THE FORM NEEDS
  // ----------------------------------------------------------------------
  // The server has the same rules (sendInquiry in includes/contact.php)
  const words = {
    full_name: 'Enter your full name.',
    email: 'Enter a valid email address.',
    subject_type: 'Choose a topic.',
    message: 'Tell us how we can help.',
  };
  checkForm(form, {
    full_name: (field) => needed(words.full_name)(field) || nameMistake(field),
    email: (field) => (emailMistake(field) ? words.email : ''),
    subject_type: needed(words.subject_type),
    message: (field) =>
      needed(words.message)(field) ||
      (lengthOf(field.value.trim()) > most
        ? `Keep your message within ${most.toLocaleString('en')} characters.`
        : ''),
  });

  // ----------------------------------------------------------------------
  // 2. HOW LONG THE MESSAGE IS
  // ----------------------------------------------------------------------
  const counter = get('letterCount');

  function count() {
    const length = lengthOf(message.value);
    const isOver = length > most;
    counter.textContent = `${length}/${most}`;
    if (isOver && !counter.classList.contains('is-over')) {
      spoken.textContent = `Your message is longer than ${most} characters.`;
    }
    counter.classList.toggle('is-over', isOver);
  }
  message.addEventListener('input', count);
  window.addEventListener('pageshow', count); // after "Back" the words are there again

  // ----------------------------------------------------------------------
  // 3. SENDING IT
  // ----------------------------------------------------------------------
  const notSent = get('notSent');

  // On window, so it comes last: by now forms.js has said if this may go out, and the button
  // is busy
  window.addEventListener('submit', async (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    event.preventDefault();
    notSent.hidden = true;

    const fields = new FormData(form);
    fields.delete('csrf_token'); // the header has the one that counts now
    const answer = await askWriting(form.getAttribute('action'), fields);
    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js

    if (answer.success) showSent(answer.email);
    else if (answer.errors) showMistakes(answer.errors);
    else {
      notSent.hidden = false;
      notSent.scrollIntoView({ block: 'nearest' });
    }
  });

  function showSent(email) {
    get('sentTo').textContent = email;
    get('sent').hidden = false;
    card.classList.add('is-sent');
    get('sentTitle').focus(); // and a screen reader says it
  }

  function showMistakes(mistakes) {
    Object.entries(mistakes).forEach(([name, mistake]) => {
      const box = form.elements[name].closest('.form-field');
      box.querySelector('.field-error').textContent = mistake;
    });
    // forms.js marks the fields first
    setTimeout(() => form.querySelector('[aria-invalid="true"]')?.focus());
  }

  // The same way as the button below it, so the form is looked at again
  get('tryAgain').addEventListener('click', () => form.requestSubmit());

  // ----------------------------------------------------------------------
  // 4. ANOTHER ONE
  // ----------------------------------------------------------------------
  // The name and the email stay
  get('writeAgain').addEventListener('click', (event) => {
    if (!isPlainClick(event)) return;
    event.preventDefault();
    form.elements.subject_type.value = '';
    message.value = '';
    form.dispatchEvent(new Event('restart')); // see checkForm in forms.js
    count();
    card.classList.remove('is-sent');
    get('sent').hidden = true;
    form.elements.subject_type.focus();
  });
}
