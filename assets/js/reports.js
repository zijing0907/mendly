/* ==========================================================================
   REVIEW REPORTS (reports.js): what admins decide about a reported review, or about one photo of
   it (admin/reviews.php)
   1. Deciding   2. Taking it back   3. Which button   4. Photos
   After lightbox.js and workbench.js. The rules are on the server (includes/reports.php).
   ========================================================================== */
const notSaved = (text) => ({
  title: 'That wasn’t saved',
  text: `${text} Check your connection, then try again.`,
});

// ----------------------------------------------------------------------
// 1. DECIDING
// ----------------------------------------------------------------------
// What the button says meanwhile, and what is still true if it can't be saved
const WAYS = {
  keep: ['Saving…', 'The report is still open.'],
  hide: ['Hiding…', 'Everybody still sees the review.'],
  'hide-photo': ['Hiding…', 'Everybody still sees the photo.'],
  show: ['Showing…', 'The review is still hidden.'],
  'show-photo': ['Showing…', 'The photo is still hidden.'],
};

// If somebody else was faster, or the customer has changed the review
function waysOn({ state }, id, isWaiting) {
  const see = goTo(id, 'Look at it again');
  if (state === 'changed') return [see, goToNext(id)];
  if (!isWaiting) return [see, { words: 'Go back' }];
  return state === 'gone'
    ? [goToNext(id), { words: 'Go back' }]
    : [goToNext(id), goTo(id, 'See what was decided')];
}

// After what waits comes the next one. What is done stays open, as it is now.
function decideAbout(form, button, way) {
  const { id, waiting } = form.elements;
  const number = id.value;
  const isRow = form.matches('.queue-undo');
  const [words, stillSo] = WAYS[way];
  const fields = Object.fromEntries(new FormData(form));
  delete fields.csrf_token; // askWriting() sends the one that counts now

  return decide(
    // The server only hides or shows a review that somebody was asked about
    { ...fields, action: way, ...(button.dataset.ask && { confirmed: 1 }) },
    {
      button,
      words,
      unsaved: notSaved(stillSo),
      late: (answer) => waysOn(answer, number, Boolean(waiting)),
      done: async ({ said, decision }) => {
        const undo = () => takeBack(number, decision);
        if (waiting) {
          await openNext(number, said, undo);
          return;
        }
        await show(addressWith({}), {
          step: 'replace',
          focus: [
            isRow ? `.queue-row[data-id="${number}"]` : '#caseTitle',
            '#queueTitle',
          ],
          stay: true,
        });
        say(said, true, { words: 'Undo', act: undo });
      },
    }
  );
}

// Asks first, if there is a question. With "instead" the first answer does less than what was
// asked for: it hides the photo and not the whole review.
async function pressed(form, button) {
  const { ask: question } = button.dataset;
  if (!question) return decideAbout(form, button, button.value);
  const { instead, ...words } = JSON.parse(question);
  const answer = await choose(words);
  if (answer === 'yes') {
    return decideAbout(form, button, instead ?? button.value);
  }
  return answer === 'no' && instead
    ? decideAbout(form, button, button.value)
    : null;
}

// ----------------------------------------------------------------------
// 2. TAKING IT BACK, for a few minutes
// ----------------------------------------------------------------------
const takeBack = (id, decision, button) =>
  decide(
    { action: 'undo', id, decision },
    {
      button,
      words: 'Undoing…',
      unsaved: notSaved('The decision still stands.'),
      late: () => [goTo(id, 'See how it is now'), { words: 'Go back' }],
      done: ({ said }) => openAgain(id, said),
    }
  );

// ----------------------------------------------------------------------
// 3. WHICH BUTTON
// ----------------------------------------------------------------------
workbench.addEventListener('submit', (event) => {
  const form = event.target;
  const button = event.submitter;
  if (!form.matches('[data-decide]')) return;
  event.preventDefault();
  if (isDeciding) return;
  const { id, decision } = form.elements;
  if (button.value === 'undo') takeBack(id.value, decision.value, button);
  else pressed(form, button);
});

// ----------------------------------------------------------------------
// 4. PHOTOS, large (lightbox.js)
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
