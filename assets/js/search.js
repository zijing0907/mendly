/* ==========================================================================
   THE SEARCH FOR SERVICES (search.js), on the home page and on Browse Services
   The field with its suggestions, and the place (includes/home-search.php)
   ========================================================================== */
document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("searchForm");
  const input = document.getElementById("heroSearch");
  const place = document.getElementById("heroLocation");
  const clear = document.getElementById("searchClear");
  const panel = document.getElementById("searchPanel");
  const list = document.getElementById("searchOptions");
  const note = document.getElementById("searchNote");
  const status = document.getElementById("searchStatus");
  if (!form) return;

  // Browse Services has the results on the same page (browse-services.js)
  const hasResults = "results" in form.dataset;
  const calm = window.matchMedia("(prefers-reduced-motion: reduce)");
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
    if (place.parentElement.getBoundingClientRect().bottom > visibleHeight()) moveUp();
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
  function make(tag, text) {
    return Object.assign(document.createElement(tag), { textContent: text });
  }

  function option(suggestion, index) {
    const { label, kind, photo, place: where } = suggestion;
    const item = document.createElement("li");
    item.id = `searchOption${index}`;
    item.dataset.kind = kind;
    item.setAttribute("role", "option");
    item.setAttribute("aria-selected", "false");
    if (hasResults && kind === "service") {
      const picture = Object.assign(new Image(96, 72), { src: photo, alt: "" });
      const words = document.createElement("span");
      const line = document.createElement("span");
      line.append(form.querySelector(".icon-map-pin").cloneNode(true), where);
      words.append(make("strong", label), " ", line);
      item.append(picture, words);
    } else {
      item.append(form.querySelector(".icon-search").cloneNode(true), make("span", label));
      if (KINDS[kind]) item.append(make("small", KINDS[kind]));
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
    showClear();
    closePanel();
    // Browse Services shows the services for it without leaving the page
    const chosen = new CustomEvent("suggestion", { detail: suggestion, cancelable: true });
    if (form.dispatchEvent(chosen)) window.location.href = suggestion.url;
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
  input.addEventListener("change", showClear);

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

  // --- The location is "All Malaysia", or the one chosen on the last visit. On Browse
  //     Services it is the one of the results. ---
  const PLACE = "mendly-location";
  try {
    const kept = hasResults ? null : window.localStorage.getItem(PLACE);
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
    for (const [name, value] of [...e.formData]) {
      const text = value.trim();
      if (!text) e.formData.delete(name);
      else if (text !== value) e.formData.set(name, text);
    }
  });
  form.addEventListener("submit", closePanel);

  // Coming back to this page, the browser may have filled the fields in again
  window.addEventListener("pageshow", () => {
    showClear();
    keepPlace();
  });
  showClear();

  // --- A phone's keyboard covers half of the page: move the search up to the
  //     header, and give the panel the room above the keyboard ---
  const phone = window.matchMedia("(max-width: 640px)");
  const visibleHeight = () => window.visualViewport?.height ?? window.innerHeight;
  let height = visibleHeight();

  function moveUp() {
    if (phone.matches && document.activeElement === input) {
      form.scrollIntoView({ block: "start", behavior: calm.matches ? "auto" : "smooth" });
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
