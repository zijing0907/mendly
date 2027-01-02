/* ==========================================================================
   CUSTOMER REVIEWS, FOR THEIR EXPERT (my-reviews.js)
   Without it the tabs, the order and "Load more reviews" on pages/my-reviews.php load the page
   again. What is in the list is always up to the server (includes/own-reviews.php).
   1. What is chosen   2. More reviews   3. The rating   4. The photos, large   5. A review that
   has changed   6. A reply   7. Deleting it   8. Reporting a review
   After tools.js, sheet.js and lightbox.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const replyDialog = get('replyDialog');
  if (!replyDialog) return; // no reviews yet, or none that loaded

  const title = get('reviewsTitle');
  const keepAddress = (body) =>
    window.history.replaceState(window.history.state, '', body.dataset.address);

  // ----------------------------------------------------------------------
  // 1. WHAT IS CHOSEN: a tab and an order
  // ----------------------------------------------------------------------
  const loadError = get('loadError');
  let latest = 0; // the last question. Answers to earlier ones don't count any more.
  let asked; // its address

  // Shows the reviews of an address, where the page is now. isQuiet: nobody waits for it, so
  // nothing changes if they don't come.
  async function show(address, isQuiet = false) {
    const question = ++latest;
    const body = get('reviewsBody');
    asked = address;
    body.setAttribute('aria-busy', 'true');
    const fresh = await partAfresh('#reviewsBody', isQuiet, address);
    if (question !== latest) return;
    body.removeAttribute('aria-busy');
    if (!fresh && isQuiet) return;

    body.hidden = !fresh;
    loadError.hidden = Boolean(fresh);
    if (!fresh) {
      loadError.querySelector('a').focus();
      return;
    }

    const used = document.activeElement;
    const isOpen = get('ratingMore')?.getAttribute('aria-expanded') === 'true';
    body.replaceWith(fresh);
    pickLists(fresh);
    if (isOpen) get('ratingMore')?.click();
    if (fresh.dataset.address) keepAddress(fresh);
    get('reviewsSaid').textContent = (
      fresh.querySelector('.work-note h3') ??
      fresh.querySelector('.review-tabs [aria-current]') ??
      fresh.querySelector('h2')
    ).textContent;
    // What had the keyboard is a new one now, or it is gone
    if (!used.isConnected || loadError.contains(used)) {
      (get(used.id) ?? title).focus({ preventScroll: true });
    }
  }

  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-filter], #loadError a');
    if (!link || !isPlainClick(event)) return;
    event.preventDefault();
    if (loadError.contains(link)) whileBusy(link, 'Loading…', () => show(asked));
    else leaveReply(() => show(link.href));
  });

  document.addEventListener('change', ({ target }) => {
    if (target.id !== 'reviewOrder') return;
    const { form } = target;
    leaveReply(
      () => {
        form.querySelector('span').textContent = target.selectedOptions[0].text;
        show(`${form.action}?${new URLSearchParams(new FormData(form))}`);
      },
      () => form.reset()
    );
  });

  // Back from another page: as it is now, not as it was left
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted && !editor) show(window.location.href, true);
  });

  // ----------------------------------------------------------------------
  // 2. MORE REVIEWS
  // ----------------------------------------------------------------------
  // They come below those that are here, which stay as they are, also with a reply that is
  // being written
  document.addEventListener('click', async (event) => {
    const link = event.target.closest('#moreReviews');
    if (!link || !isPlainClick(event)) return;
    event.preventDefault();
    if (link.classList.contains('is-busy')) return;

    const question = ++latest;
    const fresh = await whileBusy(link, 'Loading…', () =>
      partAfresh('#reviewsBody', true, link.href)
    );
    if (question !== latest) return;
    if (!fresh) {
      say('The next reviews didn’t load', false, {
        words: 'Try again',
        act: () => link.click(),
      });
      return;
    }

    const added = [...fresh.querySelectorAll('.own-review')].filter(
      ({ id }) => !get(id)
    );
    get('reviewList').append(...added);
    const next = fresh.querySelector('#moreReviews');
    if (next) link.replaceWith(next);
    else link.remove();
    keepAddress(fresh);
    get('reviewsSaid').textContent = `${added.length} more loaded`;
    const first = added[0]?.querySelector('h3');
    first?.setAttribute('tabindex', '-1');
    first?.focus({ preventScroll: true });
  });

  // ----------------------------------------------------------------------
  // 3. THE RATING: on small screens only its number is there at first
  // ----------------------------------------------------------------------
  document.addEventListener('click', ({ target }) => {
    const button = target.closest('#ratingMore');
    if (!button) return;
    const isOpen = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', String(!isOpen));
  });

  // ----------------------------------------------------------------------
  // 4. THE PHOTOS, LARGE
  // ----------------------------------------------------------------------
  const step = (way, words, symbol) =>
    make(
      'button',
      { type: 'button', 'data-step': way, 'aria-label': words },
      icon(symbol)
    );

  document.addEventListener('click', (event) => {
    const photo = event.target.closest('.own-photos a');
    if (!photo || !isPlainClick(event)) return;
    event.preventDefault();
    const card = photo.closest('.own-review');
    const photos = [...card.querySelectorAll('.own-photos a')];
    const words = card.querySelector('.review-text')?.textContent.trim();
    const many = photos.length > 1;

    const viewer = make(
      'dialog',
      { class: 'lightbox photo-viewer', 'aria-labelledby': 'viewerTitle' },
      make(
        'div',
        { class: 'viewer-top' },
        make('h2', { id: 'viewerTitle' }, card.querySelector('h3').textContent),
        make(
          'button',
          { type: 'button', 'data-close': true, 'aria-label': 'Close' },
          icon('close')
        )
      ),
      make(
        'div',
        { class: 'viewer-main' },
        make(
          'div',
          {
            class: 'lightbox-track',
            'data-track': true,
            ...(many && { tabindex: 0, role: 'group', 'aria-label': 'Photos' }),
          },
          photos.map(({ href, dataset: { caption } }, i) =>
            make(
              'figure',
              {},
              make('img', {
                src: href,
                alt: `Photo ${i + 1} of ${photos.length}`,
              }),
              caption && make('figcaption', {}, caption)
            )
          )
        ),
        many &&
          make(
            'div',
            { class: 'viewer-steps' },
            step(-1, 'Previous photo', 'chevron-left'),
            make(
              'p',
              { role: 'status' },
              make('span', { class: 'visually-hidden' }, 'Photo '),
              make('span', { 'data-number': true }, '1'),
              ` of ${photos.length}`
            ),
            step(1, 'Next photo', 'chevron-right')
          ),
        make(
          'div',
          { class: 'viewer-words' },
          words && make('p', {}, `“${words}”`),
          make('p', {}, card.dataset.writer)
        )
      )
    );
    document.body.append(viewer);
    viewer.addEventListener('close', () => viewer.remove());
    fullScreen(viewer)(photos.indexOf(photo)); // lightbox.js
  });

  // ----------------------------------------------------------------------
  // 5. A REVIEW THAT HAS CHANGED
  // ----------------------------------------------------------------------
  // It takes its place again as the server shows it now, and the tab says how many are waiting.
  // It stays there, also on "No reply yet", until something else is chosen above the list.
  function putBack(number, { card, waiting }) {
    const box = make('div');
    box.innerHTML = card;
    const now = box.firstElementChild;
    const old = get(`review-${number}`);
    if (now) old.replaceWith(now);
    else old.remove(); // it is gone in the meantime
    get('waitingReviews').textContent = waiting;
    if (now && editor?.number === number) {
      placeBelow(now);
      editor.form.elements.reply.focus();
    } else toItsButton(now);
  }

  const toItsButton = (card) =>
    card?.querySelector('[data-reply]').focus({ preventScroll: true });

  // ----------------------------------------------------------------------
  // 6. A REPLY
  // ----------------------------------------------------------------------
  const discardDialog = get('discardDialog');
  const isPhone = window.matchMedia('(max-width: 640px)'); // as in request-dialogs.css
  let editor = null; // the one that is open: { number, form, before, stamp }

  const typed = () => editor.form.elements.reply.value.trim();
  const isUnsaved = () => editor !== null && typed() !== editor.before;

  function write(card) {
    const before = card.querySelector('.reply-text')?.textContent ?? '';
    const [head, note, action] = before
      ? ['Edit your reply', 'It will be marked as edited.', 'Save reply']
      : [
          `Reply to ${card.dataset.given}`,
          'Everyone can read your reply.',
          'Post reply',
        ];
    const form = get('replyEditor').content.firstElementChild.cloneNode(true);
    form.querySelector('.reply-note').textContent = note;
    form.querySelector('[type="submit"]').textContent = action;
    form.elements.reply.value = before;
    editor = {
      number: card.dataset.review,
      form,
      before,
      stamp: card.dataset.stamp,
    };

    if (isPhone.matches) {
      form.querySelector('h4').remove();
      get('replyTitle').textContent = head;
      replyDialog.querySelector('.sheet-body').replaceChildren(form);
      openDialog(replyDialog); // sheet.js
    } else {
      form.querySelector('h4').textContent = head;
      placeBelow(card);
    }
    form.elements.reply.focus();
    form.elements.reply.setSelectionRange(before.length, before.length);
  }

  // In the place of the button, or of the reply that is being changed
  function placeBelow(card) {
    card.classList.add('is-replying');
    card.querySelector('.own-reply, :scope > [data-reply]').after(editor.form);
  }

  // Puts the editor away with everything in it. Returns its review.
  function endReply() {
    if (!editor) return null;
    const { number, form } = editor;
    editor = null;
    replyDialog.close();
    form.remove();
    const card = get(`review-${number}`);
    card?.classList.remove('is-replying');
    return card;
  }

  // Whatever closes the editor comes through here. goOn happens once it is closed. If that would
  // lose something, the page asks first, and stay happens if somebody goes on writing. While
  // the reply is on its way, nothing closes it.
  let answers;

  function leaveReply(goOn, stay = () => {}) {
    if (editor?.form.querySelector('.is-busy')) {
      stay();
      return;
    }
    if (!isUnsaved()) {
      goOn(endReply());
      return;
    }
    answers = { goOn, stay };
    const isEdit = editor.before !== '';
    get('discardTitle').textContent = isEdit
      ? 'Discard your changes?'
      : 'Discard your reply?';
    get('discardText').textContent = isEdit
      ? 'You haven’t saved them yet.'
      : 'You haven’t posted it yet.';
    get('discardNow').textContent = isEdit
      ? 'Discard changes'
      : 'Discard reply';
    discardDialog.returnValue = '';
    replyDialog.close(); // on a phone one sheet takes the place of the other
    openDialog(discardDialog);
  }

  get('discardNow').addEventListener('click', () =>
    discardDialog.close('discard')
  );

  discardDialog.addEventListener('close', () => {
    if (discardDialog.returnValue === 'discard') {
      answers.goOn(endReply());
      return;
    }
    answers.stay();
    if (replyDialog.contains(editor.form)) openDialog(replyDialog);
    editor.form.elements.reply.focus();
  });

  // The sheet was closed by hand: with its X, with Escape, or pulled down
  replyDialog.addEventListener('close', () => {
    if (editor && !discardDialog.open) leaveReply(toItsButton);
  });

  document.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-reply]');
    if (button) leaveReply(() => write(button.closest('.own-review')));
    else if (target.closest('[data-cancel]')) leaveReply(toItsButton);
  });

  // Closing the tab, or going to another page: the browser asks in its own words
  window.addEventListener('beforeunload', (event) => {
    if (isUnsaved()) event.preventDefault();
  });

  function tellReply(problem) {
    const field = editor.form.elements.reply;
    field.closest('.form-field').classList.toggle('is-wrong', problem !== '');
    get('reply_error').textContent = problem;
    if (problem) {
      field.setAttribute('aria-invalid', 'true');
      field.focus();
    } else field.removeAttribute('aria-invalid');
  }

  document.addEventListener('input', ({ target }) => {
    if (target === editor?.form.elements.reply) tellReply('');
  });

  document.addEventListener('submit', async (event) => {
    if (event.target !== editor?.form) return;
    event.preventDefault();
    const { number, form, before, stamp } = editor;
    const button = form.querySelector('[type="submit"]');
    if (button.classList.contains('is-busy')) return;
    const reply = typed();
    tellReply(reply ? '' : 'Write a reply');
    if (!reply) return;
    if (reply === before) {
      toItsButton(endReply()); // nothing to save
      return;
    }

    const failed = form.querySelector('.reply-failed');
    failed.hidden = true;
    const answer = await whileBusy(button, before ? 'Saving…' : 'Posting…', () =>
      askWriting(form.action, { review_id: number, reply, based_on: stamp })
    );
    if (answer.success) {
      endReply();
      putBack(number, answer);
      say(before ? 'Reply saved' : 'Reply posted');
    } else if (answer.errors) {
      tellReply(answer.errors.reply);
    } else {
      // What was typed stays. The next try can replace a newer reply, now that they know of it.
      editor.stamp = answer.stamp ?? stamp;
      failed.querySelector('strong').textContent = before
        ? 'Your changes weren’t saved'
        : 'Your reply wasn’t posted';
      failed
        .querySelector('p')
        .replaceChildren(
          answer.status === 0
            ? 'Nothing is lost. Check your connection.'
            : answer.error,
          ...(answer.way ? [' ', answer.way, '.'] : [])
        );
      failed.hidden = false;
      failed.scrollIntoView({ block: 'nearest' });
      button.textContent = 'Try again';
    }
  });

  // ----------------------------------------------------------------------
  // 7. DELETING IT
  // ----------------------------------------------------------------------
  const deleteDialog = get('deleteDialog');
  let about; // the number of the review that a question is about

  document.addEventListener('click', ({ target }) => {
    const card = target.closest('[data-delete]')?.closest('.own-review');
    if (!card) return;
    about = card.dataset.review;
    get('deleteText').textContent = `${card.dataset.given}’s review will stay.`;
    openDialog(deleteDialog);
  });

  get('deleteNow').addEventListener('click', async ({ currentTarget }) => {
    if (currentTarget.classList.contains('is-busy')) return;
    failIn(deleteDialog, '');
    const answer = await whileBusy(currentTarget, 'Deleting…', () =>
      askWriting('api/delete-reply.php', { review_id: about })
    );
    if (answer.success) {
      deleteDialog.close();
      putBack(about, answer);
      say('Reply deleted');
    } else tellFailure(deleteDialog, answer);
  });

  // ----------------------------------------------------------------------
  // 8. REPORTING A REVIEW
  // ----------------------------------------------------------------------
  const reportDialog = get('reportDialog');
  const reportForm = get('reportForm');

  function tellFailure(dialog, { error, way }) {
    failIn(dialog, error);
    if (way) dialog.querySelector('.message-error').append(' ', way, '.');
  }

  document.addEventListener('click', ({ target }) => {
    const card = target.closest('[data-report]')?.closest('.own-review');
    if (!card) return;
    about = card.dataset.review;
    reportForm.reset();
    offerPhotos(reportForm, [...card.querySelectorAll('.own-photos a')]); // report-photos.js
    get('reason_error').textContent = '';
    openDialog(reportDialog);
  });

  reportForm.addEventListener('change', () => {
    get('reason_error').textContent = '';
  });

  reportForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = reportForm.querySelector('[type="submit"]');
    if (button.classList.contains('is-busy')) return;
    failIn(reportDialog, '');
    const { reason, photo } = Object.fromEntries(new FormData(reportForm));
    if (!reason) {
      get('reason_error').textContent = 'Choose a reason';
      reportForm.elements.reason[0].focus();
      return;
    }
    const answer = await whileBusy(button, 'Sending…', () =>
      askWriting(reportForm.action, { review_id: about, reason, photo })
    );
    if (answer.success) {
      reportDialog.close();
      putBack(about, answer);
      say('Report sent');
    } else tellFailure(reportDialog, answer);
  });
});
