/* ==========================================================================
   PHOTOS, LARGE (lightbox.js)
   For Service Details (gallery.js) and My requests: a row of photos to swipe, with small
   pictures to choose from and the arrow keys, and the same in full screen
   (includes/lightbox.php). The photos of a chat or a review get their full screen here. Those of
   a public review say what it is about, and can be compared and made larger.
   ========================================================================== */
function photoRow(box, onChange = () => {}) {
  const track = box.querySelector("[data-track]");
  const slides = [...track.children];
  const thumbs = [...box.querySelectorAll("[data-photo]")];
  const strip = box.querySelector(".photo-strip");
  const number = box.querySelector("[data-number]");
  let now = 0;
  let aim = null; // the photo somebody has chosen, while the row is still on its way

  const place = (slide) => slides[slide].offsetLeft - slides[0].offsetLeft;

  function mark(photo) {
    if (photo === now) return;
    now = photo;
    if (number) number.textContent = photo + 1;
    thumbs.forEach((thumb, i) => thumb.setAttribute("aria-current", String(i === photo)));
    showThumb();
    onChange(photo);
  }

  // Only the strip moves for it, never the page
  function showThumb() {
    if (!strip) return;
    const { offsetLeft, offsetWidth } = thumbs[now].parentElement;
    strip.scrollTo({
      left: offsetLeft - (strip.clientWidth - offsetWidth) / 2,
      behavior: pace(),
    });
  }

  const calm = window.matchMedia("(prefers-reduced-motion: reduce)");
  const pace = () => (calm.matches ? "instant" : "smooth");

  function show(photo, behavior = pace()) {
    const next = Math.max(0, Math.min(slides.length - 1, photo));
    aim = Math.abs(track.scrollLeft - place(next)) > 1 ? next : null;
    mark(next);
    track.scrollTo({ left: place(next), behavior });
  }

  track.addEventListener(
    "scroll",
    () => {
      if (slides.length < 2) return;
      const seen = Math.round(track.scrollLeft / place(1));
      if (aim === null) mark(Math.min(slides.length - 1, seen));
      else if (Math.abs(track.scrollLeft - place(aim)) < 2) aim = null;
    },
    { passive: true }
  );

  // A finger or a wheel takes over
  ["pointerdown", "wheel"].forEach((type) =>
    track.addEventListener(type, () => (aim = null), { passive: true })
  );

  thumbs.forEach((thumb, i) => thumb.addEventListener("click", () => show(i)));

  box.addEventListener("keydown", (e) => {
    const next = { ArrowLeft: now - 1, ArrowRight: now + 1, Home: 0, End: slides.length - 1 }[
      e.key
    ];
    if (next === undefined || slides.length < 2 || e.altKey || e.ctrlKey || e.metaKey) return;
    if (box.querySelector(".is-large")) return; // the keys move the large photo
    e.preventDefault();
    show(next);
    if (thumbs.includes(document.activeElement)) thumbs[now].focus({ preventScroll: true });
  });

  // The same photo after a phone was turned, and when the full screen opens
  new ResizeObserver(() => track.clientWidth && show(now, "instant")).observe(track);

  return { track, show, current: () => now };
}

// Full screen: the browser keeps the keyboard inside, closes it with Escape, and gives the
// focus back. Returns how to open it at a photo. onClose gets the photo it was closed at.
function fullScreen(lightbox, onClose = () => {}) {
  const steps = [...lightbox.querySelectorAll("[data-step]")];
  const sides = [...lightbox.querySelectorAll("[data-side]")]; // "Before" and "After"
  const last = lightbox.querySelector("[data-track]").children.length - 1;
  const setSteps = (photo) => {
    steps.forEach((step) =>
      step.setAttribute("aria-disabled", String(photo === (step.dataset.step < 0 ? 0 : last)))
    );
    sides.forEach((side, i) => side.setAttribute("aria-pressed", String(i === Math.min(photo, 1))));
    lightbox.querySelectorAll(".is-large").forEach((frame) => frame.classList.remove("is-large"));
  };
  const large = photoRow(lightbox, setSteps);
  setSteps(0);

  lightbox.querySelector("[data-close]").addEventListener("click", () => lightbox.close());
  steps.forEach((step) =>
    step.addEventListener("click", () => large.show(large.current() + Number(step.dataset.step)))
  );
  sides.forEach((side, i) => side.addEventListener("click", () => large.show(i)));
  lightbox.addEventListener("close", () => onClose(large.current()));

  return (photo) => {
    lightbox.showModal();
    large.show(photo, "instant");
  };
}

// The same for photos without a dialog of their own (includes/lightbox.php): those of a chat
// or a review. Each has its address in src, and a caption if there is something to say. After
// tools.js, and the page has the icons of the three buttons: close, chevron-left and -right.
// about is { title, by, text } for a public review: if it has a "Before", that stands beside
// the others, or on a phone two buttons change between them.
function enlarge(all, at, about = null) {
  const old = document.getElementById("largePhotos");
  old?.close();
  old?.remove();
  const isWide = window.matchMedia("(min-width: 641px)");
  const canCompare = about && all[0].caption === "Before";
  const before = canCompare && isWide.matches ? all[0] : null;
  const pictures = before ? all.slice(1) : all;
  const count = pictures.length;
  const hasSides = canCompare && !before;
  const hasStrip = count > 1 && !(hasSides && count === 2);
  const stepTo = (way, words, symbol) =>
    make(
      "button",
      {
        type: "button",
        class: `lightbox-step ${way < 0 ? "previous" : "next"}`,
        "data-step": way,
        "aria-label": words,
      },
      icon(symbol)
    );
  const nameOf = ({ caption }, i) =>
    (count > 1 ? `Photo ${i + 1} of ${count}` : "Photo") + (caption ? `: ${caption}` : "");

  // A press makes it larger, where it was pressed
  const frameOf = (picture, i) => {
    const photo = make("img", { src: picture.src, alt: nameOf(picture, i) });
    if (!about) return photo;
    const button = make("button", { type: "button", "data-zoom": true }, photo);
    const frame = make("div", { class: "lightbox-frame" }, button);
    button.addEventListener("click", ({ clientX, clientY }) => {
      const { left, top, width, height } = frame.getBoundingClientRect();
      const [x, y] = clientX || clientY ? [clientX - left, clientY - top] : [width / 2, height / 2];
      if (!frame.classList.toggle("is-large")) return;
      const scale = frame.scrollWidth / width;
      frame.scrollTo(x * scale - width / 2, y * scale - height / 2);
    });
    return frame;
  };
  const figure = (picture, i) =>
    make(
      "figure",
      { class: picture === before && "lightbox-before" },
      frameOf(picture, i),
      picture.caption && !hasSides && make("figcaption", { "aria-hidden": "true" }, picture.caption)
    );

  const lightbox = make(
    "dialog",
    {
      class: `lightbox${about ? " of-review" : ""}${before ? " has-before" : ""}`,
      id: "largePhotos",
      "aria-label": about ? `Photos of ${about.title}` : count > 1 ? "Photos" : "Photo",
    },
    make(
      "div",
      { class: "lightbox-top" },
      about && make("div", {}, make("h2", {}, about.title), make("p", {}, about.by)),
      make("button", { type: "button", "data-close": true, "aria-label": "Close" }, icon("close")),
      hasStrip &&
        make(
          "p",
          { role: "status" },
          make("span", { class: "visually-hidden" }, "Photo "),
          make("span", { "data-number": true }, "1"),
          ` / ${count}`
        )
    ),
    before && figure(before, 0),
    make(
      "div",
      {
        class: "lightbox-track",
        "data-track": true,
        ...(count > 1 && { tabindex: 0, role: "group", "aria-label": "Photos" }),
      },
      pictures.map(figure)
    ),
    hasSides &&
      make(
        "div",
        { class: "lightbox-sides", role: "group", "aria-label": "Photo" },
        ["Before", "After"].map((words) =>
          make("button", { type: "button", "data-side": true }, words)
        )
      ),
    hasStrip && [
      stepTo(-1, "Previous photo", "chevron-left"),
      stepTo(1, "Next photo", "chevron-right"),
      make(
        "ul",
        { class: "photo-strip", role: "list" },
        pictures.map(({ src, caption }, i) =>
          make(
            "li",
            {},
            make(
              "button",
              {
                type: "button",
                "data-photo": true,
                "aria-label": `Photo ${i + 1}${caption ? `: ${caption}` : ""}`,
                "aria-current": String(i === 0),
              },
              make("img", { src, alt: "" })
            )
          )
        )
      ),
    ],
    about?.text && make("p", { class: "lightbox-text" }, about.text)
  );
  document.body.append(lightbox);
  fullScreen(lightbox)(before ? Math.max(0, at - 1) : at);

  // A phone that is turned, or a window that gets narrower
  const again = () => lightbox.open && enlarge(all, at, about);
  if (canCompare) isWide.addEventListener("change", again, { once: true });
}

// The photos of a review, wherever one is shown (includes/review-body.php)
document.addEventListener("click", (event) => {
  const photo = event.target.closest(".review-photos a");
  if (!photo || !isPlainClick(event)) return;
  event.preventDefault();
  const all = [...photo.closest(".review-photos").querySelectorAll("a")];
  const pictures = all.map(({ href, dataset }) => ({ src: href, caption: dataset.caption }));
  const review = photo.closest(".review"); // as everybody sees it (includes/public-review.php)
  const words = (part) => review.querySelector(part)?.textContent.trim();
  enlarge(
    pictures,
    all.indexOf(photo),
    review && {
      title: words(".review-item"),
      by: `${words("h3")}, ${words(".review-head p")}`,
      text: words(".review-text"),
    }
  );
});
