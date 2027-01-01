/* ==========================================================================
   THE REVIEW OF A REPAIR (review-dialogs.js)
   On My requests, a customer writes a review of a finished repair, reads it, changes it and
   deletes it (includes/review-dialogs.php). about is { person, request, review, hasProfile },
   as the card has it. review is null until there is one.
   1. The stars   2. What stood out   3. The words, the photos and a "Before"   4. The form
   5. Leaving it   6. What is wrong   7. Sending it   8. Reading it   9. Deleting it
   After tools.js, forms.js, sheet.js, photo-picker.js, lightbox.js and request-dialogs.js.
   ========================================================================== */
// The page says how it gets the latest state of a request (fresh: about => about, or null if
// it isn't there any more), and how it opens this one again (show). Returns how to open it: what
// fits (open), or the form (write).
function reviewDialogs({ fresh, show }) {
  const get = (id) => document.getElementById(id);
  const dialog = get('reviewDialog');
  const form = get('reviewForm');
  const send = get('sendReview');
  let about;

  // ----------------------------------------------------------------------
  // 1. THE STARS
  // ----------------------------------------------------------------------
  const starRow = get('ratingStars');
  const stars = [...starRow.querySelectorAll('input')];
  const chosen = () => stars.find((star) => star.checked);

  // How many are filled, and the word beside them: up to the star under the mouse, or else up to
  // the one that is chosen
  function showStars(star = chosen()) {
    const number = stars.indexOf(star);
    stars.forEach((one, i) =>
      one.parentElement.classList.toggle('is-on', i <= number)
    );
    const isMissing = get('rating_error').textContent !== '';
    get('ratingWord').textContent =
      star?.dataset.word ?? (isMissing ? '' : 'Tap to rate');
  }

  starRow.addEventListener('pointerover', ({ target, pointerType }) => {
    if (pointerType !== 'mouse') return;
    showStars(target.closest('label')?.querySelector('input'));
  });
  starRow.addEventListener('pointerleave', () => showStars());

  // ----------------------------------------------------------------------
  // 2. WHAT STOOD OUT
  // ----------------------------------------------------------------------
  // The question fits the rating. What was good about a repair isn't what could be better, so
  // with another question the answers go.
  const QUESTIONS = {
    low: 'What could be better?',
    middle: 'What would you like to highlight?',
    high: 'What stood out?',
  };
  const moodOf = (rating) =>
    rating < 3 ? 'low' : rating > 3 ? 'high' : 'middle';
  const pills = get('tagPills');
  const tags = () => [...pills.querySelectorAll('input')];
  let mood = '';

  function showRating() {
    const star = chosen();
    const now = star ? moodOf(Number(star.value)) : '';
    if (now !== mood) tags().forEach((tag) => (tag.checked = false));
    mood = now;
    get('tagField').hidden = !star;
    get('tagQuestion').textContent = QUESTIONS[mood] ?? '';
    showStars();
  }

  starRow.addEventListener('change', () => {
    tell('rating', '');
    showRating();
  });

  // Those of the review. An earlier one can have others than we offer now, and keeps them.
  function showTags(names) {
    pills.querySelectorAll('[data-earlier]').forEach((pill) => pill.remove());
    names.forEach((name) => {
      let tag = tags().find(({ value }) => value === name);
      if (!tag) {
        const pill = pills.lastElementChild.cloneNode(true);
        pill.dataset.earlier = '';
        pill.lastElementChild.textContent = name;
        pills.append(pill);
        tag = pill.querySelector('input');
        tag.value = name;
      }
      tag.checked = true;
    });
  }

  // ----------------------------------------------------------------------
  // 3. THE WORDS, THE PHOTOS AND A "BEFORE"
  // ----------------------------------------------------------------------
  const text = get('reviewText');
  const mostLetters = text.maxLength;
  const showLetters = lettersLeft(text, get('reviewLeft')); // forms.js

  const picker = photoPicker(
    get('reviewPhotos'),
    dialog.querySelector('[data-close]').firstElementChild, // the X
    showBefore
  );

  // A photo of the request is only sent along once somebody has said so. For that there has to
  // be one, and a photo of the repair to compare it with.
  const wantsBefore = get('showBefore');
  const choices = get('beforePhotos');

  function showBefore() {
    const photos = about?.request.photos ?? [];
    const canCompare = photos.length > 0 && picker.count() > 0;
    const isShown = canCompare && wantsBefore.checked;
    get('beforeField').hidden = !canCompare;
    choices.hidden = !isShown || photos.length < 2;
    choices.disabled = !isShown;
  }
  wantsBefore.addEventListener('change', showBefore);

  function showChoices(photos, now) {
    choices.querySelectorAll('label').forEach((choice) => choice.remove());
    choices.append(
      ...photos.map((file, i) =>
        make(
          'label',
          {},
          make('input', {
            type: 'radio',
            name: 'before',
            value: file,
            checked: file === (now ?? photos[0]),
          }),
          make('img', { src: file, alt: `Photo ${i + 1} of your request` })
        )
      )
    );
  }

  // ----------------------------------------------------------------------
  // 4. THE FORM
  // ----------------------------------------------------------------------
  // Without a review it starts empty
  function write(latest) {
    about = latest;
    const { request, review } = about;
    form.reset();
    ['rating', 'comment', 'media'].forEach((name) => tell(name, ''));

    stars.forEach((star) => {
      star.checked = Number(star.value) === review?.rating;
    });
    mood = review ? moodOf(review.rating) : '';
    showTags(review?.tags ?? []);
    showRating();

    // An earlier review can be longer than a new one
    text.value = review?.comment ?? '';
    text.maxLength = Math.max(mostLetters, text.textLength);
    showLetters();

    showChoices(request.photos, review?.before);
    wantsBefore.checked = Boolean(review?.before);
    picker.set(review?.media ?? []);

    showItem(dialog, about, `${request.service} by ${about.person.name}`);
    showKind();
    untouched = content();
    openDialog(dialog, mayClose);
    form.scrollTop = 0;
  }

  // Is it a new one, or another version of the one that is there?
  function showKind() {
    const isNew = !about.review;
    get('reviewTitle').textContent = isNew ? 'Write a review' : 'Edit review';
    send.textContent = isNew ? 'Submit review' : 'Save changes';
    get('deleteReview').hidden = isNew;
    const where = get('reviewWhere');
    showWhere(where);
    where.firstElementChild.textContent = isNew
      ? 'Your review will appear on'
      : 'Shown on';
  }

  // Who can read it: everybody, or only its customer once an admin has hidden it
  function showWhere(where) {
    const isHidden = Boolean(about.review?.is_hidden);
    where.hidden = isHidden || !about.hasProfile;
    where.nextElementSibling.hidden = !isHidden;
  }

  // ----------------------------------------------------------------------
  // 5. LEAVING IT
  // ----------------------------------------------------------------------
  // Whoever closes a form with something new in it is asked first
  const discardDialog = get('discardDialog');
  let untouched = ''; // what was in it at the beginning

  const content = () =>
    JSON.stringify([
      picker.saved(),
      picker.isLooking(),
      ...[...new FormData(form)].map(([name, value]) => [
        name,
        value instanceof File ? `${value.name} ${value.size}` : value,
      ]),
    ]);

  function mayClose() {
    if (content() === untouched) return true;
    const isNew = !about.review;
    get('discardTitle').textContent = isNew
      ? 'Discard your review?'
      : 'Discard your changes?';
    get('discardText').textContent = isNew
      ? 'Your rating, text and photos won’t be saved.'
      : 'Your new rating, text and photos won’t be saved.';
    openDialog(discardDialog);
    return false;
  }

  // Without its photos. One that is still being looked at doesn't come any more.
  function leave() {
    picker.set([]);
    untouched = content();
    dialog.close();
  }

  get('discardReview').addEventListener('click', () => {
    discardDialog.close();
    leave();
  });

  // After "Keep writing", Chrome closes it at the next Escape without asking anybody
  dialog.addEventListener('close', () => {
    if (content() !== untouched) {
      openDialog(dialog, mayClose);
      mayClose();
    }
  });

  // ----------------------------------------------------------------------
  // 6. WHAT IS WRONG
  // ----------------------------------------------------------------------
  // Below the field it is about. The stars are no field of their own, so forms.js, which marks
  // the others, doesn't know them.
  function tell(name, problem) {
    get(`${name}_error`).textContent = problem;
    if (name !== 'rating') return;
    const field = get('ratingField');
    field.classList.toggle('is-wrong', problem !== '');
    if (problem) field.setAttribute('aria-invalid', 'true');
    else field.removeAttribute('aria-invalid');
    showStars();
  }

  // The same rules as on the server (reviewMistakes() in includes/reviews.php)
  const mistakes = () => ({
    ...(!chosen() && { rating: 'Choose a rating' }),
    ...(!text.value.trim() && { comment: 'Write a short review' }),
  });

  // Goes to the first of them
  function tellAll(problems) {
    Object.entries(problems).forEach(([name, problem]) => tell(name, problem));
    const first =
      (problems.rating && stars[0]) ||
      (problems.comment && text) ||
      (problems.media && get('reviewPhotos'));
    first?.focus();
  }

  // ----------------------------------------------------------------------
  // 7. SENDING IT
  // ----------------------------------------------------------------------
  // The login can end while somebody writes. After a new one, in another tab, the old token
  // doesn't count any more. So the form gets the one that does, and nothing is lost.
  async function post(address, fields) {
    const answer = await ask(address, fields, true);
    if (![401, 403].includes(answer.status)) return answer;

    const token = 'meta[name="csrf-token"]';
    const now = await partAfresh(token, true);
    if (!now) {
      return {
        error: 'You’ve been logged out. Nothing is lost:',
        way: make(
          'a',
          { href: 'pages/login.php', target: '_blank' },
          'log in in a new tab, then try again here'
        ),
      };
    }
    const old = document.querySelector(token);
    if (now.content === old.content) return answer;
    old.content = now.content;
    return ask(address, fields, true);
  }

  function fail(where, { error, way }) {
    failIn(where, error);
    if (way) where.querySelector('.message-error').append(' ', way, '.');
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (dialog.classList.contains('is-sending')) return;
    failIn(dialog, '');
    const missing = mistakes();
    if (Object.keys(missing).length) {
      tellAll(missing);
      return;
    }

    const { request, review } = about;
    const answer = await whileBusy(
      send,
      review ? 'Saving…' : 'Posting…',
      async () => {
        await picker.ready(); // a photo may still be looked at
        const fields = new FormData(form);
        fields.append('request_id', request.id);
        fields.append('based_on', review?.stamp ?? '');
        picker.saved().forEach((id) => fields.append('keep[]', id));
        return post(form.action, fields);
      }
    );

    if (answer.success) {
      leave();
      const latest = fresh(about);
      if (review) say('Review updated');
      else {
        const act = () => showPosted(latest);
        say('Review posted', true, { words: 'View', act });
      }
    } else if (answer.errors) {
      tellAll(answer.errors);
    } else if (answer.status === 409) {
      catchUp(answer.error);
    } else {
      fail(dialog, answer);
    }
  });

  // As soon as the list has it. If that didn't come, it is fetched once more.
  async function showPosted(latest) {
    const now = (await latest)?.review ? await latest : await fresh(about);
    if (now?.review) show(now);
    else say('We couldn’t load your review. Please try again.', false);
  }

  // It was changed or deleted in another tab. What is in the form stays, except for photos that
  // are gone, and can be sent once more.
  async function catchUp(error) {
    const latest = await fresh(about);
    if (!latest) {
      leave();
      say(error, false);
      return;
    }
    about = latest;
    picker.keep(about.review?.media.map(({ id }) => id) ?? []);
    showKind();
    failIn(dialog, error);
  }

  // ----------------------------------------------------------------------
  // 8. READING IT
  // ----------------------------------------------------------------------
  const ownDialog = get('ownReviewDialog');

  function read(latest) {
    about = latest;
    const { person, request } = about;
    const card = get(`request-${request.id}`);
    get('ownReview').replaceChildren(
      card.querySelector('[data-review]').content.cloneNode(true)
    );
    showItem(ownDialog, about, `${request.service} by ${person.name}`);
    showWhere(ownDialog.querySelector('.review-where'));
    openDialog(ownDialog);
    ownDialog.querySelector('.sheet-body').scrollTop = 0;
  }

  get('editReview').addEventListener('click', () => {
    write(about);
    ownDialog.close();
  });

  // ----------------------------------------------------------------------
  // 9. DELETING IT
  // ----------------------------------------------------------------------
  const deleteDialog = get('deleteReviewDialog');
  const deleteForm = get('deleteReviewForm');

  get('deleteReview').addEventListener('click', () => openDialog(deleteDialog));

  deleteForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (deleteDialog.classList.contains('is-sending')) return;
    failIn(deleteDialog, '');
    const answer = await whileBusy(
      deleteForm.querySelector('[type="submit"]'),
      'Deleting…',
      () =>
        post(deleteForm.action, {
          request_id: about.request.id,
          review_id: about.review.review_id,
        })
    );
    if (!answer.success) {
      fail(deleteDialog, answer);
      return;
    }
    deleteDialog.close();
    leave();
    say('Review deleted');
    fresh(about);
  });

  return {
    open: (latest) => (latest.review ? read(latest) : write(latest)),
    write,
  };
}
