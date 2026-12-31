/* ==========================================================================
   SERVICE DETAILS (gallery.js)
   1. Back to results   2. Photos   3. Reviews
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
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
  // 2. PHOTOS, in the page and in full screen (lightbox.js)
  // ----------------------------------------------------------------------
  const gallery = photoRow(document.getElementById("gallery"));
  const lightbox = document.querySelector(".lightbox");

  if (lightbox) {
    const openLarge = fullScreen(lightbox, (photo) => gallery.show(photo, "instant"));
    const open = () => openLarge(gallery.current());

    document.getElementById("openLightbox").addEventListener("click", open);
    gallery.track.addEventListener("click", open);
  }

  // ----------------------------------------------------------------------
  // 3. REVIEWS: the first four, and the others with a button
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
