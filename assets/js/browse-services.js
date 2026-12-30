/* ==========================================================================
   BROWSE SERVICES (browse-services.js)
   The controls, the services and the address always say the same. A change asks
   api/browse-services.php for the services and doesn't load the page again.
   1. What is chosen   2. Showing the services   3. The filters   4. Links and the search
   5. The sheet of filters on small screens   6. Back, forward, and the place on the page
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
  const get = (id) => document.getElementById(id);
  const form = get("searchForm"); // all controls belong to it, wherever they are
  const input = get("heroSearch");
  const place = get("heroLocation");
  const groups = get("filterGroups");
  const categories = groups.querySelector("details"); // folded until one is chosen
  const boxes = categories.querySelectorAll("input");
  const prices = [get("minPrice"), get("maxPrice")];
  const ends = prices.map((field) => Number(field.placeholder)); // the lowest and the highest price there is
  const slider = get("priceSlider"); // there is none while all services cost the same
  const handles = [...(slider?.querySelectorAll("input") ?? [])]; // one for each field
  const clear = get("clearPrice");
  const order = get("sortOrder");
  const results = get("browseResults");
  const found = get("browseFound");
  const status = get("browseStatus");
  const problem = get("browseProblem");
  const retry = get("retry");
  const sheet = get("filterSheet");
  const column = document.querySelector(".filter-column");
  const wide = window.matchMedia("(min-width: 961px)"); // the filters have a column, see browse-services.css

  const PRICE_PAUSE = 500; // ms without a new figure before a price counts
  const PULL_PAUSE = 200; // ms that a finger rests on the slider before the sheet counts again
  const SLOW = 150; // ms before there is a sign that something is loading
  const inWords = (count) =>
    `${count.toLocaleString("en")} ${count === 1 ? "service" : "services"}`;
  const address = () => new URLSearchParams(window.location.search);

  let applied = address(); // what the services on the page are for
  let total = Number(found.dataset.count); // how many there are
  let pause; // while a price is being typed

  // ----------------------------------------------------------------------
  // 1. WHAT IS CHOSEN
  // ----------------------------------------------------------------------
  // The controls as a query, without the empty ones (search.js). While the prices can't
  // be right, the earlier ones count.
  function chosen() {
    const query = new URLSearchParams(new FormData(form));
    if (priceMistake()) {
      prices.forEach(({ name }) => {
        query.delete(name);
        if (applied.has(name)) query.set(name, applied.get(name));
      });
    }
    return query;
  }

  function priceMistake() {
    const [min, max] = prices.map((field) => Number(field.value));
    if (Number.isNaN(min + max)) return "Please use figures only.";
    return max > 0 && min > max ? "Min can’t be more than Max." : "";
  }

  function markPrices() {
    const mistake = priceMistake();
    get("priceHint").textContent = mistake;
    prices.forEach((field) => field.setAttribute("aria-invalid", String(mistake !== "")));
    drawSlider();
  }

  // The slider shows what the fields say. Without a price the handle is at its end.
  function drawSlider() {
    clear.hidden = !prices.some((field) => field.value);
    if (!slider) return;
    const [lowest, highest] = ends;
    const [min, to] = prices.map((field, i) =>
      Math.min(Math.max(Number(field.value) || ends[i], lowest), highest)
    );
    const from = Math.min(min, to); // also while the fields are the wrong way round
    const share = (price) => (price - lowest) / (highest - lowest);

    // Each handle takes the half of the way to the other one. Where both are at the same
    // end, only one of them can still move, and it takes all.
    let middle = (share(from) + share(to)) / 2;
    if (from === highest) middle = 2;
    if (to === lowest) middle = -1;
    slider.style.setProperty("--from", share(from));
    slider.style.setProperty("--to", share(to));
    slider.style.setProperty("--middle", middle);

    // A handle has whole prices, which stay on the right side of one with cents
    [Math.ceil(from), Math.floor(to)].forEach((price, i) => {
      if (Number(handles[i].value) !== price) handles[i].value = price;
      handles[i].setAttribute("aria-valuetext", `RM ${price}`);
    });
  }

  // Sets the controls to what the services on the page are for. Words that somebody is
  // still typing stay.
  function setControls() {
    const value = (name) => applied.get(name) ?? "";
    boxes.forEach((box) => {
      const chosen = applied.getAll(box.name).includes(box.value);
      if (chosen && !box.checked) categories.open = true; // so that it is in sight
      box.checked = chosen;
    });
    setRating(value("rating"));
    prices.forEach((field) => (field.value = value(field.name)));
    markPrices();
    get("expertFilter").value = value("expert");
    if (![...place.options].some((option) => option.value === value("location"))) {
      place.add(new Option(value("location"))); // a state without experts, from an address
    }
    place.value = value("location");
    setOrders();
  }

  function setRating(stars) {
    groups.querySelector(`input[type=radio][value="${stars}"]`).checked = true; // "" is any rating
  }

  function setWords(text) {
    input.value = text;
    input.dispatchEvent(new Event("change")); // for the button that clears it
  }

  // "Relevance" is offered only for a search. Then it is the usual order, which has no
  // value and isn't part of the address.
  function setOrders() {
    const newest = [...order.options].find((option) => option.value === "newest");
    order.options[0].text = applied.has("search") ? "Relevance" : "Newest";
    if (applied.has("search") && !newest) order.options[0].after(new Option("Newest", "newest"));
    if (!applied.has("search")) newest?.remove();
    order.value = applied.get("sort") ?? "";
  }

  // ----------------------------------------------------------------------
  // 2. SHOWING THE SERVICES
  // ----------------------------------------------------------------------
  let asking; // the AbortController of the question that is under way
  let again; // what "Try again" does

  async function ask(query, signal) {
    const response = await fetch(`api/browse-services.php?${query}`, { signal });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    return response.json();
  }

  // The present services stay until the new ones are there. Options:
  //   push:   a new step for the Back button (false when it is one already)
  //   follow: the query comes from a link or the address, so the controls follow it
  //   scroll: "results" for the start of the services, or a number of pixels
  async function show(query, { push = true, follow = false, scroll } = {}) {
    asking?.abort(); // its answer would come too late
    clearTimeout(pause);
    const mine = (asking = new AbortController());
    const slow = setTimeout(() => results.setAttribute("aria-busy", "true"), SLOW);
    status.textContent = "";
    retry.textContent = "Trying again…";

    let answer;
    try {
      answer = await ask(query, mine.signal);
    } catch {
      if (!mine.signal.aborted) {
        again = () => show(query, { push, follow, scroll });
        retry.textContent = "Try again";
        problem.hidden = false;
      }
    }
    clearTimeout(slow);
    if (asking !== mine) return;
    asking = null;
    results.removeAttribute("aria-busy");
    if (answer && !mine.signal.aborted) draw(answer, { push, follow, scroll });
  }

  function draw({ url, count, filters, html }, { push, follow, scroll }) {
    // The address, and the controls
    if (push) {
      keepScroll(); // of the step that is left
      if (new URL(url, document.baseURI).href !== window.location.href) {
        window.history.pushState(null, "", url);
      }
    }
    const searched = applied.get("search");
    applied = address();
    if (follow) {
      setControls();
      if (applied.get("search") !== searched) setWords(applied.get("search") ?? "");
    } else {
      setOrders();
    }
    get("filterCount").textContent = filters ? ` (${filters})` : "";

    // The services
    const focused = document.activeElement;
    const chip = [...found.querySelectorAll(".chip")].indexOf(focused);
    const loses = found.contains(focused) || problem.contains(focused);
    const { top } = column.getBoundingClientRect();
    found.innerHTML = html;
    problem.hidden = true;
    total = count;
    status.textContent = count ? inWords(count) : get("resultCount").textContent;

    if (loses) {
      const chips = found.querySelectorAll(".chip");
      const next = chips[Math.min(chip, chips.length - 1)];
      (next ?? get("resultCount")).focus({ preventScroll: true });
    }
    if (scroll === "results") results.scrollIntoView();
    else if (scroll !== undefined) window.scrollTo(0, scroll);
    else stayInPlace(top);
    keepScroll();
  }

  // The page stays where it is, unless there are too few services for that now. Then it
  // moves just as far as the filters beside them need to stay in their place.
  function stayInPlace(before) {
    const { top } = column.getBoundingClientRect();
    const held = parseFloat(getComputedStyle(column).top); // below the header, while the page scrolls
    if (wide.matches && top !== before) window.scrollBy(0, top - Math.max(before, held));
  }

  retry.addEventListener("click", () => again());

  // ----------------------------------------------------------------------
  // 3. THE FILTERS: in the column every change counts at once, in the sheet it is a draft
  // ----------------------------------------------------------------------
  const changed = () => (sheet.open ? countDraft() : show(chosen()));

  groups.addEventListener("change", (e) => {
    if (e.target.matches("[type=checkbox], [type=radio]")) changed();
  });
  order.addEventListener("change", () => show(chosen()));

  // A price counts after a pause, so it can be typed to its end
  function later(ms) {
    clearTimeout(pause);
    pause = setTimeout(() => {
      markPrices();
      if (sheet.open || !priceMistake()) changed();
    }, ms);
  }

  prices.forEach((field) => {
    field.addEventListener("input", () => {
      const figures = field.value.replace(/[^\d.]/g, "");
      if (figures !== field.value) field.value = figures;
      if (priceMistake()) drawSlider();
      else markPrices(); // a hint goes at once, but comes only after the pause
      later(PRICE_PAUSE);
    });
  });

  // The slider writes into the fields. That counts when it is let go or, step by step with
  // the arrow keys, after a pause as well.
  let byKey = false;
  let moved = false;
  let before; // the prices when it was taken hold of
  handles.forEach((handle, i) => {
    handle.addEventListener("keydown", () => (byKey = true));
    handle.addEventListener("pointerdown", () => {
      byKey = moved = false;
      before = prices.map((field) => field.value);
    });
    handle.addEventListener("input", () => {
      moved = true;
      const other = Number(handles[1 - i].value); // they can't pass each other
      if (priceMistake()) prices[1 - i].value = other;
      const price = i ? Math.max(handle.value, other) : Math.min(handle.value, other);
      prices[i].value = price === ends[i] ? "" : price; // at its end there is no limit
      markPrices();
      if (sheet.open) later(PULL_PAUSE);
    });
    const done = () => {
      if (moved) later(byKey ? PRICE_PAUSE : 0);
      moved = false;
    };
    handle.addEventListener("change", done);
    handle.addEventListener("pointerup", done); // there is no "change" when it is back where it was
    handle.addEventListener("pointercancel", () => {
      if (!moved) return;
      moved = false; // the finger only scrolls
      prices.forEach((field, n) => (field.value = before[n]));
      markPrices();
      if (sheet.open) later(PULL_PAUSE);
    });
  });

  clear.addEventListener("click", () => {
    prices.forEach((field) => (field.value = ""));
    markPrices();
    (handles[0] ?? prices[0]).focus({ preventScroll: true }); // "Clear" goes
    later(0);
  });

  // ----------------------------------------------------------------------
  // 4. LINKS AND THE SEARCH
  // ----------------------------------------------------------------------
  // The filters in use, the pages, and the ways on when nothing was found
  found.addEventListener("click", (e) => {
    const link = e.target.closest('a[href^="pages/browse-services.php"]');
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return; // for a new tab or window
    e.preventDefault();
    show(new URL(link.href).searchParams, {
      follow: true,
      scroll: link.closest(".chips") ? undefined : "results",
    });
  });

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    if (sheet.open) return; // Enter in the sheet: only its button takes the draft over
    if (window.matchMedia("(pointer: coarse)").matches) input.blur(); // the phone's keyboard goes
    markPrices();
    show(chosen());
  });
  place.addEventListener("change", () => form.requestSubmit());
  get("searchClear").addEventListener("click", () => {
    if (applied.has("search")) show(chosen());
  });
  // A suggestion is searched for. The name of a craft chooses its category instead.
  form.addEventListener("suggestion", (e) => {
    e.preventDefault();
    const { kind, label } = e.detail;
    if (kind === "category") {
      boxes.forEach((box) => (box.checked = box.parentElement.textContent.trim() === label));
      categories.open = true;
      setWords("");
    }
    form.requestSubmit();
  });

  // ----------------------------------------------------------------------
  // 5. THE SHEET OF FILTERS on small screens
  // ----------------------------------------------------------------------
  const APPLY = "apply";
  const head = get("sheetHead");
  const body = get("sheetBody");
  const note = get("sheetNote");
  const reset = get("resetFilters");
  const applyButton = get("showServices");
  let counting; // the AbortController of the count that is under way

  // There is one set of filters: in the column, or in the sheet, where only the categories
  // can be folded
  const after = groups.nextElementSibling;
  function placeFilters() {
    if (wide.matches) {
      sheet.close();
      column.insertBefore(groups, after);
    } else {
      groups.querySelectorAll("details:not(:first-child)").forEach((group) => (group.open = true));
      body.append(groups);
    }
  }
  wide.addEventListener("change", placeFilters);
  placeFilters();
  drawSlider();

  function drawDraft(count) {
    applyButton.textContent = count === undefined ? "Show services" : `Show ${inWords(count)}`;
    note.textContent = "";
    if (count > 0) note.textContent = `${inWords(count)} found`; // the button says it to the eye
    if (count === 0)
      note.textContent = "Nothing matches these filters. Try fewer, or a wider price range.";
    note.classList.toggle("visually-hidden", count !== 0);
    const used = groups.querySelector('input:checked:not([value=""])');
    reset.hidden = !used && !prices.some((field) => field.value);
  }

  // How many services the draft would find
  async function countDraft() {
    counting?.abort();
    if (priceMistake()) return drawDraft();
    const mine = (counting = new AbortController());
    const slow = setTimeout(() => applyButton.setAttribute("aria-busy", "true"), SLOW);
    const { count } = await ask(`only=count&${chosen()}`, mine.signal).catch(() => ({})); // then the button has no number
    clearTimeout(slow);
    if (mine.signal.aborted) return;
    applyButton.removeAttribute("aria-busy");
    drawDraft(count);
  }

  get("openFilters").addEventListener("click", () => {
    drawDraft(total);
    countDraft(); // also with words that are typed, but not searched for yet
    document.documentElement.classList.add("drawer-open"); // the page behind stays put
    sheet.returnValue = "";
    sheet.showModal();
    get("sheetTitle").focus();
    body.scrollTop = 0;
  });

  // Only the button takes the draft over. Closing in any other way (the X, Escape, the
  // shade, pulling the sheet down) leaves everything as it was.
  applyButton.addEventListener("click", () => {
    markPrices();
    if (priceMistake()) return prices[0].focus();
    sheet.close(APPLY);
    show(chosen());
  });
  sheet.addEventListener("close", () => {
    counting?.abort();
    applyButton.removeAttribute("aria-busy");
    document.documentElement.classList.remove("drawer-open");
    get("openFilters").focus({ preventScroll: true });
    if (sheet.returnValue === APPLY) return;
    clearTimeout(pause);
    setControls();
  });
  get("closeFilters").addEventListener("click", () => sheet.close());

  reset.addEventListener("click", () => {
    boxes.forEach((box) => (box.checked = false));
    setRating("");
    prices.forEach((field) => (field.value = ""));
    clearTimeout(pause);
    markPrices();
    applyButton.focus({ preventScroll: true }); // "Reset" goes
    countDraft();
  });

  // A phone's Enter key only puts the keyboard away
  body.addEventListener("keydown", (e) => {
    if (e.key === "Enter" && prices.includes(e.target)) e.target.blur();
  });

  // The shade: pressed and let go there, not after selecting something in the sheet
  let onShade = false;
  sheet.addEventListener("pointerdown", (e) => (onShade = e.target === sheet));
  sheet.addEventListener("click", (e) => {
    if (onShade && e.target === sheet) sheet.close();
  });

  // Pulling the sheet down by its head
  let from = null;
  head.addEventListener("pointerdown", (e) => {
    if (e.button || e.target.closest("button")) return;
    from = e.clientY;
    head.setPointerCapture(e.pointerId);
    sheet.classList.add("pulled");
  });
  head.addEventListener("pointermove", (e) => {
    if (from !== null) sheet.style.translate = `0 ${Math.max(0, e.clientY - from)}px`;
  });
  function letGo(e) {
    if (from === null) return;
    const pulled = e.clientY - from;
    from = null;
    sheet.classList.remove("pulled");
    sheet.style.translate = "";
    if (e.type === "pointerup" && pulled > 80) sheet.close();
  }
  head.addEventListener("pointerup", letGo);
  head.addEventListener("pointercancel", letGo);

  // Its buttons stay above a phone's keyboard
  const view = window.visualViewport;
  function aboveKeyboard() {
    const covered = Math.max(0, Math.round(window.innerHeight - view.height - view.offsetTop));
    sheet.style.setProperty("--keyboard", `${view.scale > 1 ? 0 : covered}px`);
  }
  view?.addEventListener("resize", aboveKeyboard);
  view?.addEventListener("scroll", aboveKeyboard);

  // ----------------------------------------------------------------------
  // 6. BACK, FORWARD, AND THE PLACE ON THE PAGE
  // ----------------------------------------------------------------------
  // The browser would scroll before the services are there, so this page does it itself.
  // Every step in the history keeps its place, also for coming back from a service.
  const LAST = "mendly-browse"; // for the way back over the link on Service Details
  let scrolling;
  window.history.scrollRestoration = "manual";

  function keepScroll() {
    clearTimeout(scrolling);
    const scroll = Math.round(window.scrollY);
    try {
      window.history.replaceState({ scroll }, "");
      window.sessionStorage.setItem(LAST, JSON.stringify([window.location.search, scroll]));
    } catch {
      // Without storage only the browser's own Back finds the place again
    }
  }

  function keptScroll() {
    if (window.history.state) return window.history.state.scroll;
    if (!document.referrer.includes("/pages/service-details.php")) return 0;
    try {
      const [search, scroll] = JSON.parse(window.sessionStorage.getItem(LAST));
      return search === window.location.search ? scroll : 0;
    } catch {
      return 0;
    }
  }

  // The address as this page writes it: without what is empty or can't be
  window.history.replaceState(window.history.state, "", found.dataset.url + window.location.hash);
  applied = address();
  if (keptScroll()) window.scrollTo(0, keptScroll());

  window.addEventListener(
    "scroll",
    () => {
      clearTimeout(scrolling);
      scrolling = setTimeout(keepScroll, 150);
    },
    { passive: true }
  );
  document.addEventListener("click", keepScroll, true); // before a link leads away

  window.addEventListener("popstate", ({ state }) => {
    clearTimeout(scrolling);
    asking?.abort();
    problem.hidden = true;
    if (sheet.open) sheet.close();
    if (String(address()) === String(applied)) {
      setControls(); // only "#main-content" came or went
      if (state) window.scrollTo(0, state.scroll);
      return;
    }
    show(address(), { push: false, follow: true, scroll: state?.scroll ?? 0 });
  });

  // The browser may have filled in what was chosen earlier. A page that it has kept
  // shows the hearts as they were then.
  window.addEventListener("pageshow", async ({ persisted }) => {
    if (!asking) setControls();
    if (!persisted) return;
    const { html = "" } = await ask(applied).catch(() => ({}));
    const now = Object.assign(document.createElement("template"), { innerHTML: html });
    now.content.querySelectorAll(".wishlist-heart").forEach((heart) => {
      found.querySelector(`[data-service-id="${heart.dataset.serviceId}"]`)?.replaceWith(heart);
    });
  });
});
