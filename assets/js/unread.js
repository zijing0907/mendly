/* ==========================================================================
   HOW MANY CONVERSATIONS HAVE SOMETHING NEW (unread.js)
   For somebody who is logged in: beside "Messages" in the header and the menu, on the menu's
   button, and on the tab "Unread" of Messages. The server prints the number with the page
   (includes/nav-links.php). Then a page asks every 30 seconds while somebody sees it, unless
   it hears it anyway (messages.js, service-chat.js): they pass it on to showUnread().
   ========================================================================== */
const showUnread = (() => {
  const SECONDS = 30;
  let timer;

  function show(number) {
    document.querySelectorAll('[data-unread]').forEach((place) => {
      place.firstElementChild.textContent = number;
      place.hidden = !number;
    });
    const menu = document.getElementById('burger-menu');
    menu?.classList.toggle('has-unread', number > 0);
    clearTimeout(timer);
    timer = setTimeout(ask, SECONDS * 1000);
  }

  // Without an answer the number stays as it is until the next try
  async function ask() {
    clearTimeout(timer);
    if (document.hidden) return;
    timer = setTimeout(ask, SECONDS * 1000);
    try {
      const response = await fetch('api/chat-fetch.php?action=unread');
      const { unread } = await response.json();
      if (unread !== undefined) show(unread);
    } catch {
      // No connection
    }
  }

  document.addEventListener('visibilitychange', ask);
  document.addEventListener('DOMContentLoaded', () =>
    show(Number(document.querySelector('[data-unread] b').textContent))
  );
  return show;
})();
