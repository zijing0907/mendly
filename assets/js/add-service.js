/* ==========================================================================
   ADDING A SERVICE, AND CHANGING ONE (add-service.js), for experts (pages/add-service.php)
   1. What the form needs   2. What customers see   3. Leaving without saving   4. Saving
   After forms.js, tools.js, sheet.js, leave-guard.js and service-photos.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const form = get('serviceForm');
  const { title, categoryId, description, startingPrice, estimatedDuration } =
    form.elements;
  const isNew = form.elements.serviceId.value === '0';

  // ----------------------------------------------------------------------
  // 1. WHAT THE FORM NEEDS
  // ----------------------------------------------------------------------
  // The server has the same rules (sentService in includes/services.php)
  const photos = servicePhotos(get('servicePhotos'), () => showPreview());

  function priceMistake({ value }) {
    if (!value.trim()) return 'Add a price.';
    const sen = amountInSen(value); // tools.js
    if (Number.isNaN(sen)) return 'Use numbers, like 25 or 25.50.';
    if (sen === 0) return 'Use more than RM 0.';
    return sen > MOST_SEN ? `Use up to ${inRinggit(MOST_SEN)}.` : '';
  }

  checkForm(form, {
    title: ({ value }) =>
      /\p{L}/u.test(value) ? '' : 'Add a name, like Jeans hemming.',
    categoryId: needed('Choose a category.'),
    description: needed('Say what’s included.'),
    startingPrice: priceMistake,
    estimatedDuration: needed('Choose a time.'),
    servicePhotos: photos.mistake,
  });
  lettersLeft(description, get('descriptionLeft'));

  // ----------------------------------------------------------------------
  // 2. WHAT CUSTOMERS SEE
  // ----------------------------------------------------------------------
  // Beside the form, or in a sheet on a smaller screen
  const previews = [...document.querySelectorAll('[data-preview]')];

  function showPreview() {
    const name = title.value.trim();
    const price = priceMistake(startingPrice)
      ? ''
      : `From ${inRinggit(amountInSen(startingPrice.value))}`;
    const terms = [price, estimatedDuration.value].filter(Boolean).join(', ');

    previews.forEach((card) => {
      const write = (part, words, otherwise) => {
        part.textContent = words || otherwise;
        part.classList.toggle('is-empty', !words);
      };
      write(card.querySelector('h3'), name, 'Service name');
      write(card.querySelector('.preview-terms'), terms, 'Price and time');

      // An older service can have the photo of its category
      const file = photos.cover() || card.dataset.photo;
      const box = card.querySelector('.preview-photo');
      const now = box.querySelector('img');
      if (!file) now?.remove();
      else if (now?.getAttribute('src') !== file) {
        now?.remove();
        box.append(make('img', { src: file, alt: '' }));
      }
    });
  }
  form.addEventListener('input', showPreview);
  form.addEventListener('change', showPreview);
  showPreview();

  get('checkLooks').addEventListener('click', ({ currentTarget }) => {
    currentTarget.focus({ preventScroll: true }); // Safari wouldn't, and then it can't go back there
    openDialog(get('previewSheet'));
  });

  // ----------------------------------------------------------------------
  // 3. LEAVING WITHOUT SAVING
  // ----------------------------------------------------------------------
  const typed = () =>
    JSON.stringify([
      ...[title, categoryId, description, startingPrice, estimatedDuration].map(
        ({ value }) => value
      ),
      photos.order(),
    ]);
  const atFirst = typed();
  const { goTo } = guardLeaving(
    form,
    () => typed() !== atFirst,
    'pages/my-services.php'
  );

  // ----------------------------------------------------------------------
  // 4. SAVING
  // ----------------------------------------------------------------------
  // If that doesn't work, everything is still here
  const problem = get('saveProblem');
  const KEPT = isNew ? 'Everything is still here.' : 'They’re still here.';

  function showProblem({ status, error, way }) {
    get('problemText').replaceChildren(
      ...(way
        ? [`${error} `, way, '.']
        : [
            {
              0: `${KEPT} Check your connection, then ${isNew ? 'try' : 'save'} again.`,
              404: error,
            }[status] ?? `${KEPT} Please try again in a moment.`,
          ])
    );
    problem.hidden = false;
    problem.scrollIntoView({ block: 'center' });
    problem.focus({ preventScroll: true });
  }

  // On window, so it comes last: by now forms.js has said if this may go out, and the button
  // is busy
  window.addEventListener('submit', async (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    event.preventDefault();
    problem.hidden = true;

    await photos.ready(); // one may still be on its way
    if (photos.mistake()) {
      form.dispatchEvent(new Event('answered')); // see section 8 of forms.js
      get('servicePhotos').focus();
      return;
    }
    const fields = new FormData(form);
    fields.delete('servicePhotos[]'); // they are there already
    fields.delete('csrf_token'); // the header has the one that counts now
    photos.names().forEach((name) => fields.append('photos[]', name));

    const answer = await askWriting(form.action, fields);
    if (answer.success) {
      goTo(answer.next); // the list
      return;
    }
    form.dispatchEvent(new Event('answered'));
    if (!answer.errors) {
      showProblem(answer);
      return;
    }
    if (answer.gone) photos.lose(answer.gone, answer.errors.photos);
    Object.entries(answer.errors).forEach(([name, message]) => {
      get(`${name}_error`).textContent = message;
    });
    // forms.js marks the fields first
    setTimeout(() => {
      const mistake = form.querySelector('[aria-invalid="true"]');
      mistake?.focus({ preventScroll: true });
      mistake?.closest('.form-field').scrollIntoView({ block: 'center' });
    });
  });
});
