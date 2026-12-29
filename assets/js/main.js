/* ==========================================================================
   HOMEPAGE SPECIFIC LOGIC (main.js)
   1. "Repair services", the menu of crafts   2. "How it works"
   3. The featured services on a phone   4. The search with its suggestions
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
  const calm = window.matchMedia("(prefers-reduced-motion: reduce)");
  const pace = () => (calm.matches ? "auto" : "smooth");

  // ----------------------------------------------------------------------
  // 1. THE CRAFTS, in the header and in the phone's menu
  // ----------------------------------------------------------------------
  const isOpen = (button) => button.getAttribute("aria-expanded") === "true";

  function setMenu(button, open) {
    button.setAttribute("aria-expanded", String(open));
    document.getElementById(button.getAttribute("aria-controls")).hidden = !open;
  }

  const craftsButton = document.getElementById("craftsButton");
  const drawerCraftsButton = document.getElementById("drawerCraftsButton");
  [craftsButton, drawerCraftsButton].forEach((button) => {
    button?.addEventListener("click", () => setMenu(button, !isOpen(button)));
  });

  // The one in the header closes when somebody goes on elsewhere, or with Escape
  if (craftsButton) {
    const menu = craftsButton.parentElement;
    const leave = (e) => {
      if (isOpen(craftsButton) && !menu.contains(e.target)) setMenu(craftsButton, false);
    };
    document.addEventListener("click", leave, true);
    document.addEventListener("focusin", leave);
    document.addEventListener("keydown", (e) => {
      if (e.key !== "Escape" || !isOpen(craftsButton)) return;
      setMenu(craftsButton, false);
      craftsButton.focus();
    });
  }

  // ----------------------------------------------------------------------
  // 2. "HOW IT WORKS" in the menus and the footer: a section further down this page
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
  // 3. FEATURED SERVICES: on a phone a row to swipe, with a dot for each view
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

  // ----------------------------------------------------------------------
  // 4. THE SEARCH
  // ----------------------------------------------------------------------
  const form = document.querySelector(".hero-search");
  const input = document.getElementById("heroSearch");
  const place = document.getElementById("heroLocation");
  const clear = document.getElementById("searchClear");
  const panel = document.getElementById("searchPanel");
  const list = document.getElementById("searchOptions");
  const note = document.getElementById("searchNote");
  const status = document.getElementById("searchStatus");
  if (!form || !input) return;

  const PAUSE = 250; // ms without a new letter before the server is asked
  const KINDS = { service: "Service", category: "Category" };
  const answers = new Map(); // earlier ones, so that going back a letter is instant
  let timer;
  let question; // the AbortController of the question that is under way
  let current = -1; // the suggestion chosen with the arrow keys

  // --- What the panel shows: suggestions, or one line of text ---
  function openPanel(suggestions, text = "") {
    list.replaceChildren(...suggestions.map(option));
    list.hidden = !suggestions.length;
    note.textContent = text;
    note.hidden = !text;
    panel.hidden = false;
    input.setAttribute("aria-expanded", String(suggestions.length > 0));
    mark(-1);
    say(
      text ||
        `${suggestions.length} ${suggestions.length === 1 ? "suggestion" : "suggestions"}. Use the arrow keys to choose one.`
    );
    if (place.getBoundingClientRect().bottom > visibleHeight()) moveUp();
  }

  function closePanel() {
    clearTimeout(timer);
    question?.abort();
    panel.hidden = true;
    input.setAttribute("aria-expanded", "false");
    mark(-1);
    say("");
  }

  // For screen readers
  function say(text) {
    status.textContent = text;
  }

  // Everything from the server is set as text, never as HTML
  function option(suggestion, index) {
    const item = document.createElement("li");
    item.id = `searchOption${index}`;
    item.setAttribute("role", "option");
    item.setAttribute("aria-selected", "false");
    item.append(
      form.querySelector(".icon-search").cloneNode(true),
      Object.assign(document.createElement("span"), { textContent: suggestion.label })
    );
    if (KINDS[suggestion.kind]) {
      item.append(
        Object.assign(document.createElement("small"), { textContent: KINDS[suggestion.kind] })
      );
    }
    item.addEventListener("click", () => choose(suggestion));
    item.suggestion = suggestion;
    return item;
  }

  function mark(index) {
    current = index;
    [...list.children].forEach((item, i) =>
      item.setAttribute("aria-selected", String(i === index))
    );
    if (index < 0) return input.removeAttribute("aria-activedescendant");
    input.setAttribute("aria-activedescendant", list.children[index].id);
    list.children[index].scrollIntoView({ block: "nearest" });
  }

  function choose(suggestion) {
    if (suggestion.kind !== "category") input.value = suggestion.label;
    closePanel();
    window.location.href = suggestion.url;
  }

  // --- Asking the server ---
  async function suggest() {
    clearTimeout(timer);
    question?.abort(); // an answer to earlier letters would come too late
    const typed = input.value.trim();
    if (typed.length < 2) return closePanel();

    const query = new URLSearchParams({ q: typed, location: place.value }).toString();
    if (answers.has(query)) return answer(typed, answers.get(query));

    const mine = (question = new AbortController());
    // A quick answer needs no word about it, and earlier suggestions stay until it is there
    const slow = setTimeout(() => {
      if (panel.hidden || list.hidden) openPanel([], "Searching…");
    }, 200);
    try {
      const response = await fetch(`api/search-suggestions.php?${query}`, { signal: mine.signal });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const { suggestions } = await response.json();
      clearTimeout(slow);
      if (mine.signal.aborted) return;
      answers.set(query, suggestions);
      answer(typed, suggestions);
    } catch (error) {
      clearTimeout(slow);
      if (mine.signal.aborted) return;
      openPanel([], "Suggestions aren’t available right now, but you can still press Search.");
    }
  }

  function answer(typed, suggestions) {
    const where = place.value ? ` in ${place.value}` : "";
    openPanel(
      suggestions,
      suggestions.length
        ? ""
        : `No suggestions for “${typed}”${where}. Try another word, or clear it and press Search to see all services.`
    );
  }

  // --- Typing, clearing, and the arrow keys ---
  function showClear() {
    clear.hidden = input.value === "";
  }

  input.addEventListener("input", () => {
    showClear();
    clearTimeout(timer);
    question?.abort();
    if (input.value.trim().length < 2) return closePanel();
    mark(-1);
    timer = setTimeout(suggest, PAUSE);
  });

  clear.addEventListener("click", () => {
    input.value = "";
    showClear();
    closePanel();
    input.focus();
  });

  input.addEventListener("keydown", (e) => {
    if (e.isComposing) return; // Enter that ends a word in Chinese or Japanese
    const count = panel.hidden ? 0 : list.children.length;

    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      if (!count) return void suggest();
      // Past the last one it goes back to what was typed, and then to the first
      const step = e.key === "ArrowDown" ? 1 : -1;
      mark(((current + 1 + step + count + 1) % (count + 1)) - 1);
    } else if (e.key === "Enter" && current >= 0) {
      e.preventDefault();
      choose(list.children[current].suggestion);
    }
  });

  // --- Closing: Escape, a click outside, or the Tab key out of the search ---
  form.addEventListener("keydown", (e) => {
    if (e.key !== "Escape") return;
    if (!panel.hidden) input.focus();
    closePanel(); // also while the server is still being asked
  });
  // Pressing on a suggestion leaves the cursor in the field
  panel.addEventListener("mousedown", (e) => e.preventDefault());
  const outside = (e) => {
    if (!panel.hidden && !form.contains(e.target)) closePanel();
  };
  document.addEventListener("click", outside);
  document.querySelector("main").addEventListener("click", outside); // an iPhone reports a tap on plain text only here
  // On a phone the panel pushes the page down. It closes only after a click, or the
  // thing under the finger would move away.
  let pressed = false;
  document.addEventListener("pointerdown", () => (pressed = true), true);
  document.addEventListener("keydown", () => (pressed = false), true);
  document.addEventListener("focusin", (e) => {
    if (!pressed && !panel.hidden && e.target !== input && e.target !== clear) closePanel();
  });

  // --- The location is "All Malaysia", or the one chosen on the last visit ---
  const PLACE = "mendly-location";
  try {
    const kept = window.localStorage.getItem(PLACE);
    if ([...place.options].some((option) => option.value === kept)) place.value = kept;
  } catch {
    // Without storage it is just not remembered
  }

  // --- It goes with every search from here ---
  const popular = [...document.querySelectorAll(".hero-popular a")];
  function keepPlace() {
    popular.forEach((link) => {
      const url = new URL(link.href);
      if (place.value) url.searchParams.set("location", place.value);
      else url.searchParams.delete("location");
      link.href = url;
    });
  }
  place.addEventListener("change", () => {
    try {
      window.localStorage.setItem(PLACE, place.value);
    } catch {
      // See above
    }
    keepPlace();
    if (!panel.hidden) suggest();
  });

  // An empty field or "All Malaysia" isn't part of the address
  form.addEventListener("formdata", (e) => {
    ["search", "location"].forEach((name) => {
      const value = String(e.formData.get(name) ?? "").trim();
      if (value) e.formData.set(name, value);
      else e.formData.delete(name);
    });
  });
  form.addEventListener("submit", closePanel);

  // Coming back to this page, the browser may have filled the fields in again
  window.addEventListener("pageshow", () => {
    showClear();
    keepPlace();
  });

  // --- A phone's keyboard covers half of the page: move the search up to the
  //     header, and give the panel the room above the keyboard ---
  const phone = window.matchMedia("(max-width: 640px)");
  const visibleHeight = () => window.visualViewport?.height ?? window.innerHeight;
  let height = visibleHeight();

  function moveUp() {
    if (phone.matches && document.activeElement === input) {
      form.scrollIntoView({ block: "start", behavior: pace() });
    }
  }
  function measure() {
    const before = height;
    height = visibleHeight();
    form.style.setProperty("--room", `${Math.round(height)}px`);
    if (height < before - 120) moveUp(); // a keyboard, not just the browser's address bar
  }
  input.addEventListener("focus", moveUp);
  (window.visualViewport ?? window).addEventListener("resize", measure);
  measure();
});
