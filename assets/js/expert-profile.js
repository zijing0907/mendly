/* ==========================================================================
   THE PROFILE OF AN EXPERT (expert-profile.js)
   Its buttons are links and a form, and lead on without this too. Here they open a dialog
   first, or don't leave the page at all.
   1. Dialogs: a service to choose, the login, and what "Verified" means   2. Saving
   3. Recent work   4. The way back to the list
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const profile = document.querySelector('.profile[data-expert]');
  const { expert: id, name } = profile?.dataset ?? {};
  const isGuest = profile && 'guest' in profile.dataset;

  // ----------------------------------------------------------------------
  // 1. DIALOGS
  // ----------------------------------------------------------------------
  // data-opens says which one, and data-for what it is about: 'request' or 'message'
  const sheet = get('chooseSheet');
  const form = get('chooseForm');

  function choose(what) {
    form.dataset.for = what;
    form
      .querySelectorAll('.choose-note')
      .forEach((note) => (note.hidden = note.dataset.for !== what));
    openDialog(sheet); // sheet.js
    form.querySelector(':checked').focus({ preventScroll: true });
  }

  document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-opens]');
    if (!opener || !isPlainClick(event)) return;
    event.preventDefault();
    const dialog = get(opener.dataset.opens);
    if (dialog === sheet) choose(opener.dataset.for);
    else openDialog(dialog);
  });

  // On to the form or to the conversation. Nothing is sent there yet.
  form?.addEventListener('submit', (event) => {
    const isAbout = form.dataset.for === 'message';
    if (!isAbout && !isGuest) return; // it is the address of the form
    event.preventDefault();
    const chosen = form.querySelector(':checked');
    if (isAbout) {
      window.location.assign(`pages/messages.php?service=${chosen.value}`);
      return;
    }

    // A visitor logs in first, with what they have chosen
    const login = get('loginRequest');
    const card = chosen.closest('label');
    login.querySelector('[name="service"]').value = chosen.value;
    login.querySelector('.login-who img').src = card.querySelector('img').src;
    login.querySelector('.login-who b').textContent =
      card.querySelector('b').textContent;
    sheet.close();
    openDialog(login);
  });

  // They wanted to write to the expert before they logged in
  if (profile && 'asks' in profile.dataset) choose('message');

  // ----------------------------------------------------------------------
  // 2. SAVING
  // ----------------------------------------------------------------------
  const heart = get('saveExpert'); // not for experts
  let isBusy = false;

  function paint(isSaved) {
    heart.setAttribute('aria-pressed', String(isSaved));
    heart.name = isSaved ? 'unsave' : 'save';
    heart.querySelector('[data-words]').textContent = isSaved
      ? 'Saved'
      : 'Save';
  }

  // The heart changes at once, and back again if that didn't work
  async function save(isSaved, isUndo = false) {
    if (isBusy) return;
    isBusy = true;
    paint(isSaved);
    if (isSaved) beat(heart); // tools.js
    const answer = await ask(
      'actions/favorite-expert.php',
      { [isSaved ? 'save' : 'unsave']: id },
      true
    );
    isBusy = false;
    if (answer.error) paint(!isSaved);
    if (answer.status === 401) openDialog(get('loginSave'));
    else if (answer.error) {
      tellNotSaved(name, isSaved, answer, () => save(isSaved, isUndo));
    } else tellSaved(isSaved, isUndo);
  }

  function tellSaved(isSaved, isUndo = false) {
    const undo = () => {
      heart.focus({ preventScroll: true });
      save(!isSaved, true);
    };
    say(
      `${name} ${isSaved ? 'saved' : 'removed'}`,
      true,
      isUndo ? null : { words: 'Undo', act: undo }
    );
  }

  heart?.addEventListener('click', (event) => {
    event.preventDefault(); // without this script it sends a form
    if (isGuest) openDialog(get('loginSave'));
    else save(heart.getAttribute('aria-pressed') !== 'true');
  });

  // Somebody has pressed it, logged in, and is back again
  if (profile?.dataset.saved) {
    const { mistake } = JSON.parse(profile.dataset.saved);
    if (mistake) say(mistake, false);
    else tellSaved(true);
  }

  // ----------------------------------------------------------------------
  // 3. RECENT WORK
  // ----------------------------------------------------------------------
  const work = get('recentWork');
  if (work?.querySelector('[data-track]')) {
    const steps = [...work.querySelectorAll('[data-step]')];
    const last = work.querySelector('[data-track]').children.length - 1;
    const row = photoRow(work, (now) =>
      steps.forEach(({ dataset, ariaDisabled }, i) => {
        const isEnd = now === (dataset.step < 0 ? 0 : last);
        if (ariaDisabled !== String(isEnd)) {
          steps[i].setAttribute('aria-disabled', String(isEnd));
        }
      })
    ); // lightbox.js
    steps.forEach((step) =>
      step.addEventListener('click', () =>
        row.show(row.current() + Number(step.dataset.step))
      )
    );

    work.addEventListener('click', (event) => {
      const photo = event.target.closest('.work-pair a');
      if (!photo || !isPlainClick(event)) return;
      event.preventDefault();
      const { dataset } = photo.closest('li');
      const all = [...photo.closest('.work-pair').querySelectorAll('a')];
      enlarge(
        all.map(({ href, dataset: { caption } }) => ({ src: href, caption })),
        all.indexOf(photo),
        { title: dataset.title, by: dataset.about || name }
      );
    });
  }

  // ----------------------------------------------------------------------
  // 4. THE WAY BACK TO THE LIST
  // ----------------------------------------------------------------------
  // As it was the last time in this tab, with its search, its order and its place on the page
  // (experts.js), also after a look at the reviews
  const back = get('backToExperts');
  try {
    const [list] = JSON.parse(window.sessionStorage.getItem('mendly-experts'));
    if (back && /^pages\/experts\.php(\?|$)/.test(list)) back.href = list;
  } catch {
    // Without storage it is the list that they came from
  }

  // A page that the browser has kept can have another heart by now, or another visitor
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) window.location.reload();
  });
});
