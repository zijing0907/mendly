/* ==========================================================================
   PHOTOS, LARGE (lightbox.js)
   For Service Details (gallery.js) and My requests: a row of photos to swipe, with small
   pictures to choose from and the arrow keys, and the same in full screen
   (includes/lightbox.php). The photos of a chat or a review get their full screen here.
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
    number.textContent = photo + 1;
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
  const last = lightbox.querySelectorAll("[data-photo]").length - 1;
  const setSteps = (photo) =>
    steps.forEach((step) =>
      step.setAttribute("aria-disabled", String(photo === (step.dataset.step < 0 ? 0 : last)))
    );
  const large = photoRow(lightbox, setSteps);
  setSteps(0);

  lightbox.querySelector("[data-close]").addEventListener("click", () => lightbox.close());
  steps.forEach((step) =>
    step.addEventListener("click", () => large.show(large.current() + Number(step.dataset.step)))
  );
  lightbox.addEventListener("close", () => onClose(large.current()));

  return (photo) => {
    lightbox.showModal();
    large.show(photo, "instant");
  };
}

// The same for photos without a dialog of their own (includes/lightbox.php): those of a chat
// or a review. Each has its address in src, and a caption if there is something to say. After
// tools.js, and the page has the icons of the three buttons: close, chevron-left and -right.
function enlarge(pictures, at) {
  document.getElementById("largePhotos")?.remove();
  const count = pictures.length;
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

  const lightbox = make(
    "dialog",
    { class: "lightbox", id: "largePhotos", "aria-label": count > 1 ? "Photos" : "Photo" },
    make(
      "div",
      { class: "lightbox-top" },
      make("button", { type: "button", "data-close": true, "aria-label": "Close" }, icon("close")),
      count > 1 &&
        make(
          "p",
          { role: "status" },
          make("span", { class: "visually-hidden" }, "Photo "),
          make("span", { "data-number": true }, "1"),
          ` / ${count}`
        )
    ),
    make(
      "div",
      {
        class: "lightbox-track",
        "data-track": true,
        ...(count > 1 && { tabindex: 0, role: "group", "aria-label": "Photos" }),
      },
      pictures.map((picture, i) =>
        make(
          "figure",
          {},
          make("img", { src: picture.src, alt: nameOf(picture, i) }),
          picture.caption && make("figcaption", { "aria-hidden": "true" }, picture.caption)
        )
      )
    ),
    count > 1 && [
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
    ]
  );
  document.body.append(lightbox);
  fullScreen(lightbox)(at);
}

// The photos of a review, wherever one is shown (includes/review-body.php)
document.addEventListener("click", (event) => {
  const photo = event.target.closest(".review-photos a");
  if (!photo || !isPlainClick(event)) return;
  event.preventDefault();
  const all = [...photo.closest(".review-photos").querySelectorAll("a")];
  const pictures = all.map(({ href, dataset }) => ({ src: href, caption: dataset.caption }));
  enlarge(pictures, all.indexOf(photo));
});
