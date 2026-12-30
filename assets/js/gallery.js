/* ==========================================================================
   SERVICE DETAILS (gallery.js)
   1. Back to results   2. Photos   3. Full screen   4. Reviews
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
  const calm = window.matchMedia("(prefers-reduced-motion: reduce)");

  // ----------------------------------------------------------------------
  // 1. BACK TO RESULTS, as they were: Browse Services has noted its address, and scrolls
  //    to the same place (browse-services.js). The server knows the way only for somebody
  //    who comes straight from there, not after a login or from another service.
  // ----------------------------------------------------------------------
  const back = document.getElementById("backToResults");

  if (!document.referrer.includes("/pages/browse-services.php")) {
    try {
      const [search] = JSON.parse(sessionStorage.getItem("mendly-browse"));
      back.href = `pages/browse-services.php${search}`;
    } catch {
      // Nothing noted: the link leads to all services
    }
  }

  // ----------------------------------------------------------------------
  // 2. PHOTOS: a row to swipe, small pictures to choose from, and the arrow keys
  // ----------------------------------------------------------------------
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

  // ----------------------------------------------------------------------
  // 3. FULL SCREEN: the browser keeps the keyboard inside, closes it with Escape, and
  //    gives the focus back
  // ----------------------------------------------------------------------
  const gallery = document.getElementById("gallery");
  const lightbox = document.getElementById("lightbox");
  const onPage = photoRow(gallery);

  if (lightbox) {
    const steps = [...lightbox.querySelectorAll("[data-step]")];
    const last = lightbox.querySelectorAll("[data-photo]").length - 1;
    const setSteps = (photo) =>
      steps.forEach((step) =>
        step.setAttribute("aria-disabled", String(photo === (step.dataset.step < 0 ? 0 : last)))
      );
    const large = photoRow(lightbox, setSteps);
    setSteps(0);

    const open = () => {
      lightbox.showModal();
      large.show(onPage.current(), "instant");
    };

    document.getElementById("openLightbox").addEventListener("click", open);
    onPage.track.addEventListener("click", open);
    document.getElementById("closeLightbox").addEventListener("click", () => lightbox.close());
    steps.forEach((step) =>
      step.addEventListener("click", () => large.show(large.current() + Number(step.dataset.step)))
    );
    lightbox.addEventListener("close", () => onPage.show(large.current(), "instant"));
  }

  // ----------------------------------------------------------------------
  // 4. REVIEWS: the first four, and the others with a button
  // ----------------------------------------------------------------------
  const more = document.getElementById("moreReviews");

  if (more) {
    const later = [...document.querySelectorAll("[data-later]")];
    later.forEach((review) => (review.hidden = true));
    more.hidden = false;
    more.addEventListener("click", () => {
      later.forEach((review) => (review.hidden = false));
      later[0].tabIndex = -1;
      later[0].focus({ preventScroll: true }); // the button goes
      more.remove();
    });
  }
});
