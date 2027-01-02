// About Us: the album. The print on top goes to the back of the pile, or the last one comes to
// the top. The stylesheet moves them, by their data-place.
const album = document.getElementById('album');
const pile = album.querySelector('.album-prints');
const prints = [...album.querySelectorAll('.print')];
const [position, caption] = album.querySelectorAll('[role="status"] span');
const [back, next] = album.querySelectorAll('button');
let shown = 0;

function turn(step) {
  const top = prints[shown];
  shown = (shown + step + prints.length) % prints.length;
  prints.forEach((print, number) => {
    const place = (number - shown + prints.length) % prints.length;
    print.dataset.place = place + 1;
    print.setAttribute('aria-hidden', place > 0);
    print.classList.remove('is-going', 'is-coming');
  });

  const moved = step > 0 ? top : prints[shown];
  void moved.offsetWidth; // so that the same print can move twice
  moved.classList.add(step > 0 ? 'is-going' : 'is-coming');

  position.textContent = `${shown + 1} of ${prints.length}`;
  caption.textContent = `: ${prints[shown].querySelector('figcaption').textContent}`;
}

back.addEventListener('click', () => turn(-1));
next.addEventListener('click', () => turn(1));
album.querySelector('.album-buttons').hidden = false;

album.addEventListener('keydown', (event) => {
  const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
  if (!step || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey)
    return;
  event.preventDefault();
  turn(step);
});

// A swipe to the side. Up and down still scrolls the page (touch-action), which cancels it.
let from = null;
pile.addEventListener('pointerdown', (event) => {
  from = event.isPrimary && event.pointerType !== 'mouse' ? event : null;
});
pile.addEventListener('pointercancel', () => (from = null));
pile.addEventListener('pointerup', (event) => {
  if (!from) return;
  const across = event.clientX - from.clientX;
  const down = event.clientY - from.clientY;
  from = null;
  if (Math.abs(across) > 36 && Math.abs(across) > Math.abs(down))
    turn(across < 0 ? 1 : -1);
});
