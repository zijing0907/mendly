/* ==========================================================================
   REPORTING ONE PHOTO of a review (report-photos.js), in includes/report-photos.php
   After tools.js.
   ========================================================================== */
// The photos that somebody can choose from are those of the review that they see. Its links know
// their names (includes/photos.php), and what stands below them.
function offerPhotos(form, links) {
  const about = form.querySelector('.report-about');
  const choices = about.querySelector('div');
  const whole = choices.firstElementChild;
  whole.firstElementChild.checked = true;
  choices.replaceChildren(
    whole,
    ...links.map(({ href, dataset: { caption } }, i) =>
      make(
        'label',
        {},
        make('input', {
          type: 'radio',
          name: 'photo',
          value: new URL(href).searchParams.get('photo'),
        }),
        make('img', {
          src: href,
          alt: `Photo ${i + 1}${caption ? `, ${caption.toLowerCase()}` : ''}`,
        })
      )
    )
  );
  about.hidden = links.length === 0;
}
