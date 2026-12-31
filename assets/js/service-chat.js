/* ==========================================================================
   THE CHAT OF A SERVICE (service-chat.js)
   "Chat with Sarah" on Service Details, for customers. In a wide window the conversation
   (conversation.js) stands beside the service, on a small screen it lies over it. Only the
   first message starts it. The address says that it is open (#chat), so "Back" of the browser
   closes it, and somebody who had to log in first comes to it (includes/auth.php).
   After tools.js and conversation.js.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const page = document.querySelector('.details');
  const panel = document.getElementById('conversation');
  const opener = document.getElementById('chatWithExpert');
  const about = JSON.parse(page.dataset.chat);
  const isNarrow = window.matchMedia('(max-width: 899px)');
  const others = document.querySelectorAll(
    '.main-header, .home-footer, .details > :not(.details-top), .details-top > :not(.conversation)'
  );
  const here = window.location.pathname + window.location.search;
  let place = 0; // how far down the page was

  const talk = conversationIn(panel, {
    owner: page.dataset.owner,
    onNews(answer) {
      if (answer) showUnread(answer.unread); // unread.js
      now();
    },
  });

  // What is new, as long as it is open
  const now = keepAsking(async () => {
    const { key } = talk;
    if (!key) return null;
    const query = new URLSearchParams({ action: 'poll', ...talk.question() });
    const answer = await ask(`api/chat-fetch.php?${query}`);
    tellConnection(answer);
    if (answer.error) return false;
    showUnread(answer.unread);
    talk.take(key, answer);
    return true;
  });

  const cover = () => talk.cover(Boolean(talk.key) && isNarrow.matches, others);
  isNarrow.addEventListener('change', cover);

  async function show() {
    if (talk.key) return;
    place = window.scrollY;
    page.classList.add('has-chat');
    const isThere = talk.open(about.key, about);
    cover();
    if (!isNarrow.matches) window.scrollTo({ top: 0, behavior: 'instant' });
    talk.focus();
    await isThere;
    now();
  }

  // The page is as it was, and at the same place
  function hide() {
    if (!talk.key) return;
    talk.close();
    page.classList.remove('has-chat');
    cover();
    window.scrollTo({ top: place, behavior: 'instant' });
    opener.focus({ preventScroll: true });
  }

  function leave() {
    hide();
    if (history.state?.isChat) history.back();
    else history.replaceState(null, '', here);
  }

  opener.addEventListener('click', (event) => {
    if (!isPlainClick(event)) return;
    event.preventDefault();
    history.pushState({ isChat: true }, '', `${here}#chat`);
    show();
  });

  // The arrow, the X, and "View service": it is right behind the chat
  panel.addEventListener('click', (event) => {
    const isLink = event.target.closest('.about-link') && isPlainClick(event);
    if (isLink) event.preventDefault();
    if (isLink || event.target.closest('[data-leave]')) leave();
  });

  panel.addEventListener('keydown', ({ key, isComposing }) => {
    if (key === 'Escape' && !isComposing) leave();
  });

  const follow = () => (window.location.hash === '#chat' ? show() : hide());
  window.addEventListener('popstate', follow);
  follow();
});
