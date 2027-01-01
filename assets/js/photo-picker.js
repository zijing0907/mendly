/* ==========================================================================
   PHOTOS THAT GO WITH A FORM (photo-picker.js)
   On Request a repair and in a review. They are chosen, taken with the camera of a phone, or
   dropped, and shown in that order as tiles before "Add photo", each with an X. The file field
   always has those that will be sent. It also says how many there can be, which types, and how
   large one of them and all together can be (accept, data-max-photos, -mb and -total). The
   server looks at them again (sentPhotos() in includes/requests.php).
   After forms.js, which reads out what changes.
   ========================================================================== */
const PHOTO_TYPES = {
  'image/jpeg': 'JPG',
  'image/png': 'PNG',
  'image/webp': 'WebP',
};

// cross is the X of a tile, and onChange hears of every change. Returns what the page needs:
//   set(saved)   begin again, with those that the server has already: [{ id, file, video }]
//   saved()      the ids of those that are still in the form
//   keep(ids)    take out the saved ones that the server doesn't have any more
//   count()      how many there are, new ones included
//   isLooking()  whether one that was chosen is still being looked at
//   ready()      waits until that is done
function photoPicker(field, cross, onChange = () => {}) {
  const area = field.closest('.form-field');
  const addTile = field.closest('li');
  const problem = area.querySelector('.field-error');
  const number = area.querySelector('[data-chosen]');
  const { maxPhotos, maxMb, maxTotal } = field.dataset;
  const types = field.accept.split(',');
  const names = types.map((type) => PHOTO_TYPES[type]).join(', ');
  const ROOM_FOR_WORDS = 64 * 1024; // the other fields are sent with the photos

  // Chrome on Android 13 and later only opens the gallery for a field that takes nothing but
  // pictures. With one more type in its list, any type, it offers the camera as well.
  if (navigator.userAgent.includes('Android'))
    field.accept += ',android/camera';

  // In this order: { tile } with the file of a new one, or the id of one that is saved already
  let photos = [];
  let adding = Promise.resolve(); // photos are looked at one after the other
  let waiting = 0; // how many times some were chosen that haven't been looked at yet
  let turn = 0; // goes up when the form begins again

  const newFiles = () => photos.map(({ file }) => file).filter(Boolean);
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
  async function addPhoto(file, itsTurn) {
    if (photos.length >= maxPhotos)
      return `You can add up to ${maxPhotos} photos.`;

    const name = `“${file.name}”`;
    if (!types.includes(file.type)) {
      return `${name} isn’t a ${names.replace(/, (\w+)$/, ' or $1')} photo.`;
    }
    if (file.size > maxMb * 1024 * 1024)
      return `${name} is larger than ${maxMb} MB.`;

    const files = newFiles();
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
    if (itsTurn !== turn) return ''; // it was for another form
    if (!picture)
      return `${name} can’t be opened. Please choose another photo.`;

    photos.push({ file, tile: addTileFor(picture) });
    showPhotos();
    return '';
  }

  // Its place before "Add photo", with the X
  function addTileFor(picture) {
    const tile = document.createElement('li');
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.append(cross.cloneNode(true));
    remove.addEventListener('click', () =>
      removePhoto(photos.find((photo) => photo.tile === tile))
    );
    tile.append(picture, remove);
    addTile.before(tile);
    return tile;
  }

  // Puts the new photos into the form, and the number of all everywhere it is said
  function showPhotos() {
    const files = new DataTransfer();
    photos.forEach(({ file, tile }, i) => {
      if (file) files.items.add(file);
      const [picture, remove] = tile.children;
      const name = `Photo ${i + 1}${file ? `: ${file.name}` : ''}`;
      picture.setAttribute(
        picture.tagName === 'IMG' ? 'alt' : 'aria-label',
        name
      );
      remove.setAttribute('aria-label', `Remove photo ${i + 1}`);
    });
    field.files = files.files;

    addTile.hidden = photos.length >= maxPhotos;
    number.textContent = photos.length;
    onChange();
  }

  function takeOut({ file, tile }) {
    if (file) URL.revokeObjectURL(tile.firstChild.src);
    tile.remove();
  }

  function removePhoto(photo) {
    const place = photos.indexOf(photo);
    photos = photos.filter((other) => other !== photo);
    takeOut(photo);
    problem.textContent = '';
    showPhotos();
    spoken.textContent = `Photo removed. ${photos.length} of ${maxPhotos} photos added.`;
    (photos[place]?.tile.lastChild ?? field).focus(); // the next X, or "Add photo"
  }

  function addPhotos(files) {
    if (!files.length) return;
    const itsTurn = turn;
    waiting += 1;
    adding = adding.then(async () => {
      const before = photos.length;
      const problems = new Set();
      for (const file of files) {
        if (itsTurn === turn) problems.add(await addPhoto(file, itsTurn));
      }
      if (itsTurn !== turn) return;
      waiting -= 1;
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

  number.parentElement.hidden = false;
  addPhotos([...field.files]); // after a reload the browser may have kept some

  // A photo or video that the server has. It looks the same as a new one.
  function openSaved({ file, video }) {
    const picture = document.createElement(video ? 'video' : 'img');
    if (video) picture.playsInline = true;
    picture.src = video ? `${file}#t=0.1` : file; // its first picture, on a phone too
    return picture;
  }

  return {
    set(saved) {
      turn += 1;
      waiting = 0;
      photos.forEach(takeOut);
      photos = saved.map((one) => ({
        id: one.id,
        tile: addTileFor(openSaved(one)),
      }));
      problem.textContent = '';
      showPhotos();
    },
    saved: () => photos.map(({ id }) => id).filter(Boolean),
    keep(ids) {
      const isGone = ({ id }) => id && !ids.includes(id);
      photos.filter(isGone).forEach(takeOut);
      photos = photos.filter((photo) => !isGone(photo));
      showPhotos();
    },
    count: () => photos.length,
    isLooking: () => waiting > 0,
    ready: () => adding,
  };
}
