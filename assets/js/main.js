/* ==========================================================================
   HOMEPAGE SPECIFIC LOGIC (main.js)
   1. "How it works"   2. The featured services on a phone
   Its search is in search.js, its menus are in header.js.
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
  const calm = window.matchMedia("(prefers-reduced-motion: reduce)");
  const pace = () => (calm.matches ? "auto" : "smooth");

  // ----------------------------------------------------------------------
  // 1. "HOW IT WORKS" in the menus and the footer: a section further down this page
  // ----------------------------------------------------------------------
  const how = document.getElementById("how-it-works");
  document.querySelectorAll('a[href$="#how-it-works"]').forEach((link) => {
    link.addEventListener("click", (e) => {
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return; // for a new tab or window
      e.preventDefault();
      const { pathname, search, hash } = window.location;
      if (hash !== "#how-it-works") {
        window.history.pushState(null, "", `${pathname}${search}#how-it-works`);
      }
      how.scrollIntoView({ behavior: pace() });
      how.querySelector("h2").focus({ preventScroll: true });
    });
  });

  // ----------------------------------------------------------------------
  // 2. FEATURED SERVICES: on a phone a row to swipe, with a dot for each view
  // ----------------------------------------------------------------------
  const row = document.getElementById("featuredList");
  const dots = document.getElementById("featuredDots");

  if (row && dots) {
    const cards = [...row.children];
    const inView = () => Math.max(1, Math.round(row.clientWidth / cards[0].offsetWidth));

    const showDot = () => {
      const room = row.scrollWidth - row.clientWidth;
      const now = room > 1 ? Math.round((row.scrollLeft / room) * (dots.children.length - 1)) : 0;
      [...dots.children].forEach((dot, i) => dot.setAttribute("aria-current", String(i === now)));
    };

    const drawDots = () => {
      const size = inView();
      const views = Math.ceil(cards.length / size);
      if (views !== dots.children.length) {
        const buttons = Array.from({ length: views }, (_, i) => {
          const dot = document.createElement("button");
          const first = i * size + 1;
          const last = Math.min(cards.length, first + size - 1);
          dot.type = "button";
          dot.setAttribute(
            "aria-label",
            last > first ? `Services ${first} and ${last}` : `Service ${first}`
          );
          dot.addEventListener("click", () => {
            const left = cards[i * size].offsetLeft - cards[0].offsetLeft;
            row.scrollTo({ left, behavior: pace() });
          });
          return dot;
        });
        dots.replaceChildren(...(views > 1 ? buttons : []));
      }
      showDot();
    };

    row.addEventListener("scroll", showDot, { passive: true });
    new ResizeObserver(drawDots).observe(row);
  }
});
