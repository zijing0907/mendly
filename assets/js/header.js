/* ==========================================================================
   HEADER & NAVIGATION INTERACTIVE LOGIC (header.js)
   Site-wide: mobile drawer open/close and the desktop profile dropdown.
   Pages with includes/home-header.php also have a menu of crafts.
   ========================================================================== */

// Headers for fetch() calls that change data. Adds this session's CSRF
// token (printed in a <meta> tag by every page); the server rejects POSTs
// without it. See includes/helpers.php.
function csrfHeaders(extra = {}) {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return Object.assign({}, extra, { "X-CSRF-Token": meta ? meta.content : "" });
}

// The page behind a menu or a dialog stays put. Where the scroll bar has room of its own (Windows),
// that room stays, so nothing moves sideways.
function holdPage(isHeld) {
  const page = document.documentElement;
  if (isHeld === page.classList.contains("drawer-open")) return;
  page.style.scrollbarGutter = isHeld && window.innerWidth > page.clientWidth ? "stable" : "";
  page.classList.toggle("drawer-open", isHeld);
}

document.addEventListener("DOMContentLoaded", () => {
  // ----------------------------------------------------------------------
  // 1. MOBILE DRAWER MENU INTERACTION (mobile / tablet)
  // ----------------------------------------------------------------------
  const burgerMenu = document.getElementById("burger-menu");
  const mobileDrawer = document.getElementById("mobileDrawer");
  const drawerOverlay = document.getElementById("drawerOverlay");
  const closeDrawerBtn = document.getElementById("closeDrawerBtn");

  // Show/hide the drawer and its overlay together
  function setDrawer(open, moveFocus = true) {
    if (!burgerMenu || !mobileDrawer || !drawerOverlay) return;
    mobileDrawer.classList.toggle("active", open);
    drawerOverlay.classList.toggle("active", open);
    holdPage(open);
    burgerMenu.setAttribute("aria-expanded", String(open));
    if (!moveFocus) return;
    // Keyboard users go into the drawer, then back to where they were
    if (open) closeDrawerBtn?.focus();
    else burgerMenu.focus();
  }

  const drawerIsOpen = () => mobileDrawer?.classList.contains("active");

  // Burger button toggles the drawer
  burgerMenu?.addEventListener("click", (e) => {
    e.stopPropagation();
    setDrawer(!drawerIsOpen());
  });

  // The drawer's X button and the dark overlay close it
  closeDrawerBtn?.addEventListener("click", () => setDrawer(false));
  drawerOverlay?.addEventListener("click", () => setDrawer(false));

  // "Ask Mendly" and "How it works" in the drawer: first close it, then
  // the help panel opens (assistant.js), or the page scrolls (main.js), with the focus
  mobileDrawer?.addEventListener(
    "click",
    (e) => {
      if (e.target.closest('[data-open-assistant], a[href*="#"]')) setDrawer(false);
    },
    true
  );

  // Tab stays inside the drawer while it is open: after the last link it
  // goes back to the first button, and the other way round
  mobileDrawer?.addEventListener("keydown", (e) => {
    if (e.key !== "Tab") return;
    // Not the links of a list that is folded away
    const stops = [...mobileDrawer.querySelectorAll("a, button")].filter((stop) => stop.offsetParent);
    const first = stops[0];
    const last = stops[stops.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });

  // Turning a tablet can bring the desktop menu back; don't leave the
  // drawer open on top of it
  window.matchMedia("(min-width: 1025px)").addEventListener("change", (e) => {
    if (e.matches && drawerIsOpen()) setDrawer(false);
  });

  // ----------------------------------------------------------------------
  // 2. DESKTOP PROFILE DROPDOWN LOGIC (desktop)
  // ----------------------------------------------------------------------
  const avatarBtn = document.getElementById("avatarBtn");
  const profileDropdown = document.getElementById("profileDropdown");

  function setDropdown(open) {
    if (!avatarBtn || !profileDropdown) return;
    profileDropdown.classList.toggle("show", open);
    avatarBtn.setAttribute("aria-expanded", String(open));
  }

  const dropdownIsOpen = () => profileDropdown?.classList.contains("show");

  // Clicking the avatar opens/closes the menu
  avatarBtn?.addEventListener("click", (e) => {
    e.stopPropagation(); // Don't let the window listener below close it straight away
    setDropdown(!dropdownIsOpen());
  });

  // ----------------------------------------------------------------------
  // 3. CLOSING THEM FROM ANYWHERE
  // ----------------------------------------------------------------------
  // Clicking anywhere outside the dropdown closes it
  window.addEventListener("click", (e) => {
    if (dropdownIsOpen() && !profileDropdown.contains(e.target)) setDropdown(false);
  });

  // So does going on with the Tab key
  document.addEventListener("focusin", (e) => {
    if (dropdownIsOpen() && !profileDropdown.parentElement.contains(e.target)) setDropdown(false);
  });

  // After "Back" the browser can show the page as it was left, with a menu still open
  window.addEventListener("pageshow", (e) => {
    if (!e.persisted) return;
    if (drawerIsOpen()) setDrawer(false, false);
    if (dropdownIsOpen()) setDropdown(false);
    if (craftsButton && isOpen(craftsButton)) setMenu(craftsButton, false);
  });

  // Escape closes whichever one is open
  document.addEventListener("keydown", (e) => {
    if (e.key !== "Escape") return;
    if (drawerIsOpen()) setDrawer(false);
    if (dropdownIsOpen()) {
      setDropdown(false);
      avatarBtn.focus();
    }
  });

  // ----------------------------------------------------------------------
  // 4. THE CRAFTS, in the header and in the phone's menu (includes/home-header.php)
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
  // 5. LOGGING OUT (includes/logout-dialog.php)
  // ----------------------------------------------------------------------
  // Every "Log out" of the page asks first
  const logoutDialog = document.getElementById("logoutDialog");

  if (logoutDialog?.showModal) {
    document.addEventListener("click", (e) => {
      const link = e.target.closest('a[href="actions/logout.php"]');
      if (!link) return;
      // Yes. On a page with something unsaved, its own question comes next (leave-guard.js).
      if (logoutDialog.contains(link)) {
        logoutDialog.close();
        return;
      }
      e.preventDefault();
      // The menu closes. After "Cancel" the keyboard is back at its button, or at the link.
      if (drawerIsOpen()) {
        setDrawer(false);
      } else if (dropdownIsOpen()) {
        setDropdown(false);
        avatarBtn.focus();
      } else {
        link.focus();
      }
      logoutDialog.showModal();
      holdPage(true);
    });

    // "Cancel", the X, and a press beside it. Escape is up to the browser.
    let isBeside = false;
    logoutDialog.addEventListener("pointerdown", (e) => {
      isBeside = e.target === logoutDialog;
    });
    logoutDialog.addEventListener("click", (e) => {
      if (e.target.closest("[data-close]") || (isBeside && e.target === logoutDialog)) logoutDialog.close();
    });
    logoutDialog.addEventListener("close", () => {
      if (!document.querySelector("dialog:modal")) holdPage(false);
    });
  }
});
