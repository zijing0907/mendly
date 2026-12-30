/* ==========================================================================
   REQUEST A REPAIR (submit-request.js, after forms.js)
   1. What the form needs   2. The service and the handover   3. Photos
   4. Sending the form without leaving the page
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const form = get('requestForm');

  // ----------------------------------------------------------------------
  // 1. WHAT THE FORM NEEDS
  // ----------------------------------------------------------------------
  // The server checks this again, and everything else (includes/requests.php)
  checkForm(form, {
    item_name: needed('Please name the item.'),
    repair_description: needed('Please describe what needs fixing.'),
  });

  // How much room is left, once there isn't much
  const description = get('repair_description');
  const left = get('description_left');

  function countLetters() {
    const letters = description.maxLength - description.textLength;
    left.hidden = letters > 100;
    left.textContent = `${letters} characters left`;
    if (letters === 0) spoken.textContent = 'There is no room for more words.';
  }

  description.addEventListener('input', countLetters);
  window.addEventListener('pageshow', countLetters);
  countLetters();

  // ----------------------------------------------------------------------
  // 2. THE SERVICE AND THE HANDOVER
  // ----------------------------------------------------------------------
  // On small screens an arrow shows the rest about the service
  get('showService').addEventListener('click', ({ currentTarget }) => {
    const isOpen = currentTarget.getAttribute('aria-expanded') === 'true';
    currentTarget.setAttribute('aria-expanded', String(!isOpen));
  });

  // The last step of "What happens next?" fits the choice
  function showStep() {
    const choice = form.querySelector('[name="handover_method"]:checked');
    if (choice) get('handoverStep').textContent = choice.dataset.step;
  }

  form.addEventListener('change', showStep);
  window.addEventListener('pageshow', showStep); // the browser may have kept a choice

  // ----------------------------------------------------------------------
  // 3. PHOTOS
  // ----------------------------------------------------------------------
  const field = get('reference_images');
  const area = get('photoField');
  const tiles = get('photoTiles');
  const addTile = field.closest('li');
  const problem = get('reference_images_error');
  const { maxPhotos, maxMb, maxTotal } = field.dataset;
  const ROOM_FOR_WORDS = 64 * 1024; // the other fields are sent with the photos

  // Chrome on Android 13 and later only opens the gallery for a field that takes nothing but
  // pictures. With one more type in its list, any type, it offers the camera as well.
  if (navigator.userAgent.includes('Android'))
    field.accept += ',android/camera';

  let photos = []; // what will be sent, in this order: { file, tile }
  let adding = Promise.resolve(); // photos are looked at one after the other

  const sizeOf = (list) => list.reduce((sum, { size }) => sum + size, 0);

  // The same photo can have two names
  async function isSame(file, other) {
    if (file.size !== other.size) return false;
    const [a, b] = await Promise.all(
      [file, other].map(async (one) => new Uint8Array(await one.arrayBuffer()))
    );
    return a.every((byte, i) => byte === b[i]);
  }

  // A file can be called .jpg and still not be a photo. Opening it is the only way to know.
  function openPicture(file) {
    return new Promise((resolve) => {
      const picture = new Image();
      picture.onload = () => resolve(picture);
      picture.onerror = () => {
        URL.revokeObjectURL(picture.src);
        resolve(null);
      };
      picture.src = URL.createObjectURL(file);
    });
  }

  // Adds a file. Returns what is wrong with it, or ''.
  async function addPhoto(file) {
    if (photos.length >= maxPhotos)
      return `You can add up to ${maxPhotos} photos.`;

    const name = `“${file.name}”`;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      return `${name} isn’t a JPG, PNG or WebP photo.`;
    }
    if (file.size > maxMb * 1024 * 1024)
      return `${name} is larger than ${maxMb} MB.`;

    const files = photos.map((photo) => photo.file);
    if (sizeOf([...files, file]) + ROOM_FOR_WORDS > maxTotal) {
      return `${name} is too large to send together with the other photos.`;
    }
    try {
      for (const other of files) {
        if (await isSame(file, other)) return `${name} is already added.`;
      }
    } catch {
      return `${name} can’t be opened.`;
    }
    const picture = await openPicture(file);
    if (!picture)
      return `${name} can’t be opened. Please choose another photo.`;

    const photo = { file, tile: document.createElement('li') };
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.innerHTML = get('closeCalendar').innerHTML; // the X
    remove.addEventListener('click', () => removePhoto(photo));
    photo.tile.append(picture, remove);
    addTile.before(photo.tile);
    photos.push(photo);
    showPhotos();
    return '';
  }

  // Puts the photos into the form, and their number everywhere it is said
  function showPhotos() {
    const files = new DataTransfer();
    photos.forEach(({ file, tile }, i) => {
      files.items.add(file);
      const [picture, remove] = tile.children;
      picture.alt = `Photo ${i + 1}: ${file.name}`;
      remove.setAttribute('aria-label', `Remove photo ${i + 1}`);
    });
    field.files = files.files;

    addTile.hidden = photos.length >= maxPhotos;
    get('photoCount').children[1].textContent = photos.length;
  }

  function removePhoto(photo) {
    const place = photos.indexOf(photo);
    photos = photos.filter((other) => other !== photo);
    URL.revokeObjectURL(photo.tile.firstChild.src);
    photo.tile.remove();
    problem.textContent = '';
    showPhotos();
    spoken.textContent = `Photo removed. ${photos.length} of ${maxPhotos} photos added.`;
    (photos[place]?.tile.lastChild ?? field).focus(); // the next X, or "Add photos"
  }

  function addPhotos(files) {
    if (!files.length) return;
    adding = adding.then(async () => {
      const before = photos.length;
      const problems = new Set();
      for (const file of files) problems.add(await addPhoto(file));
      problems.delete('');
      problem.textContent = [...problems].slice(0, 3).join(' ');
      if (photos.length > before) {
        spoken.textContent = `${photos.length} of ${maxPhotos} photos added.`;
      }
    });
  }

  // The field only knows the files that were chosen last, so the earlier ones go back in.
  // Closing its window without choosing any would empty it as well.
  field.addEventListener('change', () => {
    const chosen = [...field.files];
    showPhotos();
    addPhotos(chosen);
  });

  // Photos can be dropped anywhere between the heading and the line below the tiles. Beside
  // that, the browser would open them in place of this page.
  const hasFiles = ({ dataTransfer }) => dataTransfer.types.includes('Files');

  document.addEventListener('dragover', (event) => {
    if (!hasFiles(event)) return;
    const isOver = area.contains(event.target);
    event.preventDefault();
    event.dataTransfer.dropEffect = isOver ? 'copy' : 'none';
    area.classList.toggle('is-over', isOver);
  });
  document.addEventListener('dragleave', ({ relatedTarget }) => {
    if (!relatedTarget) area.classList.remove('is-over'); // out of the window
  });
  document.addEventListener('drop', (event) => {
    if (!hasFiles(event)) return;
    event.preventDefault();
    area.classList.remove('is-over');
    if (area.contains(event.target)) addPhotos([...event.dataTransfer.files]);
  });

  get('photoCount').hidden = false;
  addPhotos([...field.files]); // after a reload the browser may have kept some

  // ----------------------------------------------------------------------
  // 4. SENDING THE FORM WITHOUT LEAVING THE PAGE
  // ----------------------------------------------------------------------
  // If the server finds a mistake, everything is still here, also the photos, which no
  // browser fills in again
  async function send() {
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        body: new FormData(form),
      });
      return await response.json();
    } catch {
      return {
        error:
          'We couldn’t send your request. Please check your connection and try again.',
      };
    }
  }

  // On window, so it comes last: by now forms.js has said if this may go out, and the
  // button is busy
  window.addEventListener('submit', async (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    event.preventDefault();
    get('form_error').textContent = '';

    await adding; // a photo that is still being looked at
    const { next, error = '', errors = {} } = await send();
    if (next) {
      window.location.replace(next); // "Back" leads to the service, not to a sent form
      return;
    }

    form.dispatchEvent(new Event('answered')); // see section 8 of forms.js
    get('form_error').textContent = errors.form ?? error;
    Object.entries(errors).forEach(([name, message]) => {
      get(`${name}_error`).textContent = message;
    });

    // forms.js marks the fields first
    setTimeout(() => {
      const mistake = form.querySelector('[aria-invalid="true"]');
      mistake?.focus({ preventScroll: true });
      mistake
        ?.closest('.form-field')
        .scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
  });
});
