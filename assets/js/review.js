const list = document.getElementById('list');
const subcount = document.getElementById('subcount');
const cards = list.querySelectorAll('.review-card');

const MAX_MEDIA = 3; // keep in sync with api/submit-review.php

// Recomputes the "awaiting feedback" count from actual card state each time,
// instead of a manually-decremented counter (which let repeat clicks on
// "Submit" keep counting down). Cards that already had a saved review when
// the page rendered carry data-submitted="1" (see pages/review.php).
const updateCount = () => {
  const remaining = list.querySelectorAll(
    '.review-card:not([data-submitted])',
  ).length;

  if (cards.length === 0) {
    subcount.textContent = '';
  } else if (remaining === 0) {
    subcount.textContent =
      'You’re all caught up. Thanks for sharing your feedback!';
  } else {
    subcount.textContent = `${remaining} artisan${remaining === 1 ? '' : 's'} awaiting your feedback`;
  }
};
updateCount();

// Builds a thumbnail element for an uploaded image/video File, or for a
// {path, type} object already saved on the server.
function fileToThumb(source) {
  const isFile = source instanceof File;
  const isVideo = isFile
    ? source.type.startsWith('video/')
    : source.type === 'video';

  const media = document.createElement(isVideo ? 'video' : 'img');
  media.src = isFile ? URL.createObjectURL(source) : source.path;

  if (isVideo) {
    media.muted = true;
    media.playsInline = true;
    media.controls = !isFile;
  } else {
    media.alt = '';
  }

  const thumb = document.createElement('div');
  thumb.className = 'thumb';
  thumb.append(media);

  return thumb;
}

cards.forEach((card) => {
  const form = card.querySelector('.review-form');
  const submittedView = card.querySelector('.submitted-view');

  setUpSummary(submittedView);

  if (card.dataset.submitted !== '1') setUpForm(card, form, submittedView);
});

// "See your review" opens and closes the saved review
function setUpSummary(submittedView) {
  const button = submittedView.querySelector('.see-review-btn');
  const summary = submittedView.querySelector('.summary');

  button.addEventListener('click', () => {
    summary.hidden = !summary.hidden;
    button.textContent = summary.hidden
      ? 'See your review'
      : 'Hide your review';
    button.setAttribute('aria-expanded', String(!summary.hidden));
  });
}

function setUpForm(card, form, submittedView) {
  const ratingError = form.querySelector('.rating-error');
  const tags = form.querySelectorAll('.tag');
  const box = form.querySelector('.review-box');
  const contentError = form.querySelector('.content-error');
  const submit = form.querySelector('.submit-btn');
  const submitError = form.querySelector('.submit-error');

  const mediaFiles = setUpMedia(form);

  // A mistake goes away as soon as it is put right
  form.querySelector('.rating-input').addEventListener('change', () => {
    ratingError.textContent = '';
  });

  box.addEventListener('input', () => {
    if (box.value.trim()) contentError.textContent = '';
  });

  tags.forEach((tag) => {
    tag.addEventListener('click', () => {
      const pressed = tag.getAttribute('aria-pressed') === 'true';
      tag.setAttribute('aria-pressed', String(!pressed));
    });
  });

  // Require rating + review text before submitting (forms.js then goes to
  // the first mistake). On submit, POST everything (rating, tags, text,
  // media) to api/submit-review.php. Once the server confirms it's saved,
  // the form is replaced with a read-only "See your review" summary built
  // from the server's response, and can no longer be edited.
  form.addEventListener('submit', async (event) => {
    event.preventDefault();

    const rating = form.querySelector('[name="rating"]:checked')?.value;
    const comment = box.value.trim();

    ratingError.textContent = rating
      ? ''
      : 'Select a rating before submitting.';
    contentError.textContent = comment
      ? ''
      : 'Enter a review before submitting.';
    submitError.textContent = '';

    if (!rating || !comment) return;

    const formData = new FormData();
    formData.append('request_id', card.dataset.requestId);
    formData.append('rating', rating);
    formData.append('comment', comment);
    tags.forEach((tag) => {
      if (tag.getAttribute('aria-pressed') === 'true') {
        formData.append('tags[]', tag.textContent);
      }
    });
    mediaFiles.forEach((file) => formData.append('media[]', file));

    submit.disabled = true;
    const originalLabel = submit.textContent;
    submit.textContent = 'Submitting...';

    try {
      const res = await fetch('api/submit-review.php', {
        method: 'POST',
        headers: csrfHeaders(),
        body: formData,
      });
      const data = await res.json().catch(() => ({}));

      if (!res.ok || !data.success) {
        throw new Error(data.error || 'Failed to submit review.');
      }

      showSubmitted(submittedView, data);

      // Lock the card: swap the form out for the read-only view
      card.dataset.submitted = '1';
      form.hidden = true;
      submittedView.hidden = false;
      submittedView.querySelector('.see-review-btn').focus();

      updateCount();
    } catch (err) {
      submitError.textContent =
        err.message || 'Something went wrong while submitting your review.';
      submit.disabled = false;
      submit.textContent = originalLabel;
    }
  });
}

// Media upload (max 3 per card, real images & videos, with remove).
// Files are only staged client-side here — nothing is uploaded until the
// card's "Submit review" button is clicked. Files that can't be used are named
// with the reason, the others are kept. Returns the list of staged files, kept
// in sync with the thumbnails shown.
function setUpMedia(form) {
  const button = form.querySelector('.upload-btn');
  const fileInput = form.querySelector('.media-file-input');
  const thumbs = form.querySelector('.media-thumbs');
  const count = form.querySelector('.media-count');
  const error = form.querySelector('.media-error');
  const files = [];

  // What the page allows (see pages/review.php)
  const allowedTypes = fileInput.accept.split(',');
  const maxMegabytes = Number(fileInput.dataset.maxMb);

  // Why a file can't be part of the review ('' when it can)
  const findProblem = (file) => {
    if (!allowedTypes.includes(file.type)) {
      return file.type.startsWith('video/')
        ? 'Videos must be MP4.'
        : 'Photos must be JPG, PNG, GIF or WEBP.';
    }
    if (file.size > maxMegabytes * 1024 * 1024) {
      return `Files must be ${maxMegabytes}MB or smaller.`;
    }
    return files.length < MAX_MEDIA
      ? ''
      : `A review can have up to ${MAX_MEDIA} files.`;
  };

  const refresh = () => {
    count.textContent = `${files.length}/${MAX_MEDIA}`;
    button.disabled = files.length >= MAX_MEDIA;
  };

  button.addEventListener('click', () => fileInput.click());

  fileInput.addEventListener('change', () => {
    const refused = {}; // names of the files that can't be used, by reason

    [...fileInput.files].forEach((file) => {
      const problem = findProblem(file);
      if (problem) {
        refused[problem] = [...(refused[problem] ?? []), file.name];
        return;
      }

      const thumb = fileToThumb(file);

      const remove = document.createElement('button');
      remove.type = 'button';
      remove.setAttribute('aria-label', `Remove ${file.name}`);
      remove.textContent = '×';
      remove.addEventListener('click', () => {
        URL.revokeObjectURL(thumb.firstChild.src);
        files.splice(files.indexOf(file), 1);
        thumb.remove();
        error.textContent = '';
        refresh();
        button.focus();
      });

      thumb.append(remove);
      thumbs.append(thumb);
      files.push(file);
    });

    // One line for each reason; a long list of names is only counted
    error.textContent = Object.entries(refused)
      .map(([problem, names]) => {
        const which =
          names.length > MAX_MEDIA ? `${names.length} files` : names.join(', ');
        return `${which} can’t be used. ${problem}`;
      })
      .join('\n');

    fileInput.value = ''; // allow re-selecting the same file later
    refresh();
  });

  return files;
}

// Fills the read-only summary with what the server actually saved
function showSubmitted(submittedView, data) {
  const stars = submittedView.querySelector('.stars');
  stars.style.setProperty('--rating', data.rating);
  stars.setAttribute('aria-label', `${data.rating}.0 out of 5`);

  submittedView.querySelector('.summary-tags').replaceChildren(
    ...(data.tags || []).map((tag) => {
      const item = document.createElement('li');
      item.textContent = tag;
      return item;
    }),
  );

  submittedView.querySelector('.summary-text').textContent = data.comment;

  submittedView
    .querySelector('.summary-media')
    .replaceChildren(...(data.media || []).map(fileToThumb));

  // "25 Dec 2026", as pages/review.php writes it
  const postedOn = new Date(data.review_date).toLocaleDateString('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
  submittedView.querySelector('.review-date').textContent =
    `Reviewed on ${postedOn}`;
}
