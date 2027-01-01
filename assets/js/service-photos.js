/* ==========================================================================
   THE PHOTOS OF A SERVICE (service-photos.js), on the form of an expert (pages/add-service.php)
   A photo is made smaller and uploaded as soon as somebody chooses it. So saving is quick, and
   what is wrong with a photo is said right away. The first one is the cover. Nothing that is
   saved already goes before the form is saved.
   1. Opening a photo, and making it smaller   2. On its way to the server   3. The tiles
   4. New photos   5. What the form asks
   My account of an expert uses the first part for the photo of the workshop (public-profile.js).
   After forms.js and tools.js.
   ========================================================================== */
// ----------------------------------------------------------------------
// 1. OPENING A PHOTO, AND MAKING IT SMALLER
// ----------------------------------------------------------------------
const LONGEST_SIDE = 2000; // in pixels: enough for a whole screen
const LARGE_FILE = 1024 * 1024;

// A file can be called .jpg and still not be a photo. Opening it is the only way to know.
function openPhoto(file) {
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

// A small photo stays as it is, and so does one that wouldn't get any smaller
async function makeSmaller(
  file,
  picture,
  longestSide = LONGEST_SIDE,
  largeFile = LARGE_FILE
) {
  const { naturalWidth, naturalHeight } = picture;
  const scale = longestSide / Math.max(naturalWidth, naturalHeight);
  if (scale >= 1 && file.size <= largeFile) return file;

  const size = (side) => Math.max(1, Math.round(side * Math.min(1, scale)));
  const canvas = make('canvas', {
    width: size(naturalWidth),
    height: size(naturalHeight),
  });
  const pen = canvas.getContext('2d');
  pen.fillStyle = 'white'; // a JPG can't be see-through
  pen.fillRect(0, 0, canvas.width, canvas.height);
  pen.drawImage(picture, 0, 0, canvas.width, canvas.height);
  const smaller = await new Promise((resolve) => {
    canvas.toBlob(resolve, 'image/jpeg', 0.85);
  });
  return smaller && smaller.size < file.size ? smaller : file;
}

// ----------------------------------------------------------------------
// 2. ON ITS WAY TO THE SERVER
// ----------------------------------------------------------------------
// Like ask() in tools.js, but it says how far it is (onProgress, from 0 to 1) and can be
// stopped (onStart gets the request)
function sendFile(address, fields, onStart, onProgress) {
  return new Promise((resolve) => {
    const request = new XMLHttpRequest();
    request.open('POST', address);
    Object.entries(csrfHeaders({ Accept: 'application/json' })).forEach(
      ([name, value]) => request.setRequestHeader(name, value)
    );
    request.responseType = 'json';
    request.timeout = 180000;
    request.upload.onprogress = ({ loaded, total }) =>
      onProgress(loaded / total);
    request.onloadend = () =>
      resolve({ ...request.response, status: request.status });
    onStart(request);
    request.send(fields);
  });
}

// field is the file field, and onChange hears of every change
function servicePhotos(field, onChange) {
  const list = field.closest('ul');
  const addTile = field.closest('li');
  const news = document.getElementById('photoNews');
  const types = field.accept.split(',');
  const most = Number(field.dataset.most);
  const maxMB = Number(field.dataset.max); // as it is chosen
  const takes = Number(field.dataset.takes) * 1024 * 1024; // as the server gets it

  // In this order. Each has a key, a picture, and how far it is: 'ready' with the name that the
  // server knows it by, 'uploading', 'failed' (it can be tried again), or 'refused'.
  let photos = [...list.querySelectorAll('[data-photo]')].map((tile) => ({
    key: tile.dataset.photo,
    name: tile.dataset.photo,
    picture: tile.querySelector('img'),
    state: 'ready',
  }));
  list.replaceChildren(addTile); // from here on the tiles are built below
  // An older service that never had any can stay like that
  const isNeeded = field.required || photos.length > 0;
  let problem = ''; // what was wrong with the last ones
  let opening = Promise.resolve(); // large photos are opened one after the other

  // ----------------------------------------------------------------------
  // 3. THE TILES
  // ----------------------------------------------------------------------
  const isThere = ({ state }) => state !== 'refused';
  const cover = () => photos.find((photo) => isThere(photo) && photo.picture);

  // The X is on every photo. Below it is which one is the cover, or a way to make it that.
  function tileFor(photo) {
    const { key, state, picture, bar } = photo;
    const isCover = photo === cover();
    const number = photos.filter(isThere).indexOf(photo) + 1;
    const button = (name, words, label) =>
      make(
        'button',
        { type: 'button', class: name, 'data-key': key, 'aria-label': label },
        words
      );
    return {
      key,
      state: [state, isCover, number, !!picture],
      build() {
        if (state === 'refused') {
          return make(
            'li',
            { class: 'photo-refused' },
            icon('image-off'),
            make('strong', {}, 'Not added')
          );
        }
        if (picture) {
          picture.alt = `Photo ${number}${isCover ? ', the cover' : ''}`;
        }
        return make(
          'li',
          { class: state === 'ready' ? '' : 'is-waiting' },
          picture,
          button('photo-remove', icon('close'), `Remove photo ${number}`),
          state === 'uploading' && bar,
          state === 'failed' &&
            button('photo-pill', 'Try again', `Try again: photo ${number}`),
          state === 'ready' &&
            (isCover
              ? make('span', { class: 'photo-pill' }, 'Cover')
              : button(
                  'photo-pill',
                  'Make cover',
                  `Make cover: photo ${number}`
                ))
        );
      },
    };
  }

  function show() {
    settle(list, [
      ...photos.map(tileFor),
      { key: 'add', state: 0, build: () => addTile },
    ]);
    addTile.hidden = photos.filter(isThere).length >= most;
  }

  // After a change, forms.js looks at the field again. What keeps the form from being saved
  // stands there. Everything else is news.
  function showChange() {
    show();
    onChange();
    const isBlocked = mistake() !== '';
    const isUploading = photos.some(({ state }) => state === 'uploading');
    news.classList.toggle('is-wrong', !isBlocked && problem !== '');
    news.textContent = isBlocked
      ? ''
      : problem ||
        (isUploading ? 'Uploading. We make large photos smaller.' : '');
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  list.addEventListener('click', ({ target }) => {
    const button = target.closest('button');
    const photo = photos.find(({ key }) => key === button?.dataset.key);
    if (!photo) return;
    if (button.classList.contains('photo-remove')) remove(photo);
    else if (photo.state === 'failed') photo.done = upload(photo);
    else makeCover(photo);
  });

  function makeCover(photo) {
    photos = [photo, ...photos.filter((other) => other !== photo)];
    problem = '';
    showChange();
    spoken.textContent = 'This photo is the cover now.'; // forms.js
  }

  function remove(photo) {
    const place = photos.filter(isThere).indexOf(photo);
    photos = photos.filter((other) => other !== photo && isThere(other));
    photo.request?.abort();
    problem = '';
    showChange();
    if (photo.file) URL.revokeObjectURL(photo.picture?.src);
    spoken.textContent = 'Photo removed.';
    // The next X, or "Add photo"
    (list.querySelectorAll('.photo-remove')[place] ?? field).focus();
  }

  function refuse(photo, why) {
    photo.state = 'refused';
    problem = why;
    showChange();
  }

  // ----------------------------------------------------------------------
  // 4. NEW PHOTOS
  // ----------------------------------------------------------------------
  // Chrome on Android 13 and later only opens the gallery for a field that takes nothing but
  // pictures. With one more type in its list, any type, it offers the camera as well.
  if (navigator.userAgent.includes('Android')) {
    field.accept += ',android/camera';
  }

  field.addEventListener('change', () => {
    const files = [...field.files];
    field.value = ''; // the same file can be chosen again, and the form doesn't send it twice
    if (files.length) add(files);
  });

  function add(files) {
    photos = photos.filter(isThere);
    const room = most - photos.length;
    problem = files.length > room ? `You can add up to ${most} photos.` : '';
    files.slice(0, room).forEach((file) => {
      const photo = {
        key: newSendKey(),
        file,
        state: 'uploading',
        bar: make('progress', { max: 1, 'aria-label': 'Uploading' }),
      };
      photo.bar.value = 0;
      photos.push(photo);
      opening = opening.then(() => open(photo));
      photo.done = opening.then(() => upload(photo));
    });
    showChange();
  }

  async function open(photo) {
    const { file } = photo;
    if (!photos.includes(photo)) return;
    if (types.includes(file.type) && file.size > maxMB * 1024 * 1024) {
      refuse(photo, `That photo is over ${maxMB} MB. Try a smaller one.`);
      return;
    }
    const picture = types.includes(file.type) && (await openPhoto(file));
    if (!picture) {
      refuse(photo, 'We couldn’t open that file. Try a JPG or PNG.');
      return;
    }
    photo.picture = picture;
    showChange();
    photo.small = await makeSmaller(file, picture);
    if (photo.small.size > takes) {
      const most = Math.floor(takes / 1024 / 1024);
      refuse(photo, `That photo is over ${most} MB. Try a smaller one.`);
    }
  }

  async function upload(photo) {
    if (!photos.includes(photo) || !isThere(photo)) return;
    if (photo.state === 'failed') {
      photo.state = 'uploading';
      problem = '';
      showChange();
      list.querySelector(`.photo-remove[data-key="${photo.key}"]`).focus();
    }
    photo.bar.value = 0;
    const fields = new FormData();
    fields.append('photo[]', photo.small, photo.file.name);
    const answer = await askWriting(
      'api/service-photo.php',
      fields,
      (address) =>
        sendFile(
          address,
          fields,
          (request) => {
            photo.request = request;
          },
          (part) => {
            photo.bar.value = part;
          }
        )
    );
    if (!photos.includes(photo)) return; // somebody has taken it out meanwhile

    if (answer.success) {
      photo.name = answer.photo;
      photo.state = 'ready';
      showChange();
    } else if (answer.status === 422) {
      refuse(photo, answer.error); // the server has looked at it, and doesn't take it
    } else {
      photo.state = 'failed';
      photo.why = answer.way
        ? 'You’ve been logged out. Log in in a new tab, then try again.'
        : 'That photo didn’t upload. Check your connection, then try again.';
      showChange();
    }
  }

  // ----------------------------------------------------------------------
  // 5. WHAT THE FORM ASKS
  // ----------------------------------------------------------------------
  // What keeps it from being saved, or ''
  function mistake() {
    const failed = photos.find(({ state }) => state === 'failed');
    if (failed) return failed.why;
    return isNeeded && !photos.some(isThere)
      ? problem || 'Add at least one photo.'
      : '';
  }

  show();

  return {
    mistake,
    cover: () => cover()?.picture.src ?? '',
    // In which order they are, to see if anything has changed
    order: () => photos.filter(isThere).map(({ key }) => key),
    // What the server knows them by, the cover first
    names: () =>
      photos.filter(({ state }) => state === 'ready').map(({ name }) => name),
    // Waits until none is on its way any more
    async ready() {
      while (photos.some(({ state }) => state === 'uploading')) {
        await Promise.all(photos.map(({ done }) => done));
      }
    },
    // The server doesn't have it any more
    lose(name, why) {
      const photo = photos.find((one) => one.name === name);
      if (photo) refuse(photo, why);
    },
  };
}
