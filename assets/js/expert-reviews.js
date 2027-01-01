/* ==========================================================================
   CUSTOMER REVIEWS (expert-reviews.js)
   The reviews of an expert or a service (pages/expert-review.php). Without this script the
   filters, the order and "Load more reviews" are links that load the page again.
   1. Filters and order   2. More reviews   3. Your own   4. The menu of a review   5. Report
   6. Reply   7. Choose a service
   After tools.js, sheet.js and lightbox.js, for customers also review-dialogs.js and what that
   needs.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const results = get('reviewResults');

  // ----------------------------------------------------------------------
  // 1. FILTERS AND ORDER
  // ----------------------------------------------------------------------
  // The address says what is shown, and api/reviews.php takes the same one
  let latest = 0; // the last question. Answers to earlier ones don't count any more.
  let tryAgain = null;

  const askFor = (address, more = {}) => {
    const { searchParams } = new URL(address, document.baseURI);
    Object.entries(more).forEach(([name, value]) =>
      searchParams.set(name, value)
    );
    return ask(`api/reviews.php?${searchParams}`);
  };
  const noteAddress = (url) =>
    window.history.replaceState(window.history.state, '', url);

  // Shows the reviews of an address, where the page is now. The rating beside them comes again
  // too: one of them may have changed. If that doesn't work, everything stays as it was.
  async function showReviews(address) {
    const question = ++latest;
    const replying = putReplyAway();
    results.setAttribute('aria-busy', 'true');
    const answer = await askFor(address);
    if (question !== latest) return;
    results.removeAttribute('aria-busy');

    get('reviewsFailed').hidden = !answer.error;
    if (answer.error) {
      tryAgain = () => showReviews(address);
      get('reviewOrder')?.form.reset();
      return;
    }
    if (!answer.results) {
      window.location.replace(answer.url); // the last one is gone
      return;
    }

    const used = document.activeElement;
    get('reviewSummary').innerHTML = answer.summary;
    results.innerHTML = answer.results;
    noteAddress(answer.url);
    get('reviewsSaid').textContent =
      results.querySelector('.reviews-chosen span, .reviews-none h3')
        ?.textContent ??
      `${results.querySelector('.review-tabs [aria-current]').textContent} reviews`;
    // What had the keyboard is a new one now, or it is gone
    if (!used.isConnected) {
      (get(used.id) ?? get('reviewsTitle')).focus({ preventScroll: true });
    }
    if (replying) get(`reply-${replying}`)?.click();
  }

  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-filter]');
    if (!link || !isPlainClick(event)) return;
    event.preventDefault();
    showReviews(link.href);
  });

  results?.addEventListener('change', ({ target }) => {
    if (target.id !== 'reviewOrder') return;
    target.form.querySelector('span').textContent =
      target.selectedOptions[0].textContent;
    showReviews(`?${new URLSearchParams(new FormData(target.form))}`);
  });

  get('reviewsFailed')
    ?.querySelector('button')
    .addEventListener('click', () => {
      get('reviewsFailed').hidden = true;
      tryAgain();
    });

  // ----------------------------------------------------------------------
  // 2. MORE REVIEWS
  // ----------------------------------------------------------------------
  // The next ones after the last one that is here. The link has the address of the page with
  // them.
  results?.addEventListener('click', async (event) => {
    const link = event.target.closest('#moreReviews');
    if (!link || !isPlainClick(event)) return;
    event.preventDefault();
    if (link.classList.contains('is-busy')) return;

    const question = ++latest;
    const list = get('reviewList');
    const after = list.lastElementChild.id.replace('review-', '');
    const answer = await whileBusy(link, 'Loading…', () =>
      askFor(link.href, { after })
    );
    if (question !== latest) return;
    get('reviewsFailed').hidden = !answer.error;
    if (answer.error) {
      tryAgain = () => link.click();
      return;
    }

    const box = make('div');
    box.innerHTML = answer.list;
    const added = [...box.children].filter(({ id }) => !get(id));
    list.append(...added);
    noteAddress(answer.url);
    const next = new URL(answer.url, document.baseURI);
    next.searchParams.set('page', Number(next.searchParams.get('page')) + 1);
    link.href = next;
    if (!answer.more) link.remove();

    get('reviewsSaid').textContent = `${added.length} more reviews loaded`;
    const first = added[0]?.querySelector('h3');
    first?.setAttribute('tabindex', '-1');
    first?.focus({ preventScroll: true });
  });

  // ----------------------------------------------------------------------
  // 3. YOUR OWN: the same editor as on My requests
  // ----------------------------------------------------------------------
  async function fresh({ review }) {
    await showReviews(window.location.href);
    const card = review && get(`review-${review.review_id}`);
    return card?.dataset.about ? JSON.parse(card.dataset.about) : null;
  }
  const editor =
    get('reviewDialog') && reviewDialogs({ fresh, show: () => {} });

  results?.addEventListener('click', (event) => {
    const about = event.target.closest('a.review-edit')?.closest('[data-about]')
      ?.dataset.about;
    if (!about || !isPlainClick(event)) return;
    event.preventDefault();
    editor.write(JSON.parse(about));
  });

  // ----------------------------------------------------------------------
  // 4. THE MENU OF A REVIEW
  // ----------------------------------------------------------------------
  const openMenu = () =>
    document.querySelector('.review-more > [aria-expanded="true"]');

  function showMenu(button, isOpen) {
    button.setAttribute('aria-expanded', String(isOpen));
    button.nextElementSibling.hidden = !isOpen;
  }

  document.addEventListener('click', ({ target }) => {
    const button = target.closest('.review-more > button');
    const open = openMenu();
    if (open) showMenu(open, false);
    if (button && button !== open) showMenu(button, true);
  });
  document.addEventListener('focusin', ({ target }) => {
    const open = openMenu();
    if (open && !open.parentElement.contains(target)) showMenu(open, false);
  });
  document.addEventListener('keydown', ({ key }) => {
    const open = key === 'Escape' && openMenu();
    if (!open) return;
    showMenu(open, false);
    open.focus();
  });

  // ----------------------------------------------------------------------
  // 5. REPORT
  // ----------------------------------------------------------------------
  const reportDialog = get('reportDialog');
  const reportForm = get('reportForm');
  let reported = null; // the button in the menu

  const tellReport = (problems) =>
    ['reason', 'details'].forEach((name) => {
      get(`${name}_error`).textContent = problems[name] ?? '';
    });

  results?.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-report]');
    if (!button) return;
    reported = button;
    button.closest('.review-more').firstElementChild.focus(); // the menu is closed by now
    reportForm.reset();
    tellReport({});
    reportDialog.querySelector('[data-given]').textContent =
      button.dataset.givenName;
    openDialog(reportDialog); // sheet.js
  });

  reportForm?.addEventListener('change', ({ target }) => {
    if (target.name === 'reason') get('reason_error').textContent = '';
  });

  reportForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (reportDialog.classList.contains('is-sending')) return;
    failIn(reportDialog, '');
    const fields = new FormData(reportForm);
    if (!fields.get('reason')) {
      tellReport({ reason: 'Choose a reason' });
      reportForm.elements.reason[0].focus();
      return;
    }
    fields.append('review_id', reported.dataset.report);
    const answer = await whileBusy(
      reportForm.querySelector('[type="submit"]'),
      'Sending…',
      () => ask(reportForm.action, fields, true)
    );
    if (answer.success) {
      reportDialog.close();
      reported.textContent = 'You’ve reported this';
      reported.disabled = true;
      say('Report sent. Mendly will check this review.');
    } else if (answer.errors) tellReport(answer.errors);
    else failIn(reportDialog, answer.error);
  });

  // ----------------------------------------------------------------------
  // 6. REPLY
  // ----------------------------------------------------------------------
  // Below the review, or in a sheet on a phone. What has been typed is there again until it is
  // saved or cancelled.
  const replyDialog = get('replyDialog');
  const onPhone = window.matchMedia('(max-width: 640px)');
  const drafts = new Map();
  let reply = null; // the one that is open: { number, form, before }

  // Returns which one it was, if it was open below its review
  function putReplyAway() {
    if (!reply) return null;
    const { number, form, before } = reply;
    const text = form.elements.reply.value;
    const isInline = !replyDialog.contains(form);
    reply = null;
    if (text.trim() !== before.trim()) drafts.set(number, text);
    form.remove();
    get(`review-${number}`)?.classList.remove('is-replying');
    if (replyDialog.open) replyDialog.close();
    return isInline ? number : null;
  }

  function leaveReply(number) {
    putReplyAway();
    drafts.delete(number);
    get(`reply-${number}`)?.focus({ preventScroll: true });
  }

  results?.addEventListener('click', ({ target }) => {
    const button = target.closest('[data-reply]');
    if (!button) return;
    putReplyAway();
    const number = button.dataset.reply;
    const review = get(`review-${number}`);
    const before = review.querySelector('.reply-text')?.textContent ?? '';
    const form = get('replyEditor').content.firstElementChild.cloneNode(true);
    form.elements.reply.value = drafts.get(number) ?? before;
    reply = { number, form, before };

    if (onPhone.matches) {
      const who = review.querySelector('h3').textContent;
      get('replyTitle').textContent =
        `${before ? 'Edit reply' : 'Reply'} to ${who}`;
      replyDialog.querySelector('.sheet-body').replaceChildren(form);
      openDialog(replyDialog);
    } else {
      button.after(form);
      review.classList.add('is-replying');
    }
    form.elements.reply.focus();
  });
  replyDialog?.addEventListener('close', putReplyAway);

  document.addEventListener('click', ({ target }) => {
    if (reply && target.closest('.reply-form [data-cancel]')) {
      leaveReply(reply.number);
    }
  });

  document.addEventListener('input', ({ target }) => {
    if (target === reply?.form.elements.reply) tellReply('');
  });

  function tellReply(problem) {
    const text = reply.form.elements.reply;
    text.closest('.form-field').classList.toggle('is-wrong', problem !== '');
    get('reply_error').textContent = problem;
    if (!problem) {
      text.removeAttribute('aria-invalid');
      return;
    }
    text.setAttribute('aria-invalid', 'true');
    text.focus();
  }

  document.addEventListener('submit', async (event) => {
    if (event.target !== reply?.form) return;
    event.preventDefault();
    const { number, form } = reply;
    const button = form.querySelector('[type="submit"]');
    const message = form.querySelector('.message-error');
    if (button.classList.contains('is-busy')) return;
    message.hidden = true;
    if (!form.elements.reply.value.trim()) {
      tellReply('Write a reply');
      return;
    }
    const answer = await whileBusy(button, 'Saving…', () =>
      ask(
        form.action,
        { review_id: number, reply: form.elements.reply.value },
        true
      )
    );
    if (answer.success) {
      leaveReply(number);
      say('Reply saved');
      showReviews(window.location.href);
    } else if (reply?.form !== form) {
      say(answer.error, false);
    } else if (answer.errors) {
      tellReply(answer.errors.reply);
    } else {
      message.textContent = answer.error;
      message.hidden = false;
    }
  });

  // ----------------------------------------------------------------------
  // 7. CHOOSE A SERVICE
  // ----------------------------------------------------------------------
  const serviceDialog = get('serviceDialog');

  document.querySelectorAll('[data-choose]').forEach((link) =>
    link.addEventListener('click', (event) => {
      if (!isPlainClick(event)) return;
      event.preventDefault();
      serviceDialog.querySelectorAll('li a').forEach((service) => {
        service.href = service.dataset[link.dataset.choose];
      });
      openDialog(serviceDialog);
    })
  );
});
