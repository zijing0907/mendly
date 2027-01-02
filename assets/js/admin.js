/* ==========================================================================
   THE ADMIN MENU (admin.js), on every admin page (includes/admin-nav.php). On small windows the
   links are in a menu below the bar. While it is open, nothing behind it can be used.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const bar = document.querySelector('.admin-bar');
  const button = document.getElementById('adminMenuButton');
  const isOpen = () => button.getAttribute('aria-expanded') === 'true';

  function setMenu(open) {
    button.setAttribute('aria-expanded', String(open));
    bar.classList.toggle('is-open', open);
    document.querySelector('main').inert = open;
    document.documentElement.classList.toggle('drawer-open', open);
  }

  button.addEventListener('click', () => setMenu(!isOpen()));

  document.addEventListener('click', ({ target }) => {
    if (isOpen() && !target.closest('.admin-menu, #adminMenuButton')) {
      setMenu(false);
    }
  });

  document.addEventListener('keydown', ({ key }) => {
    if (key !== 'Escape' || !isOpen()) return;
    setMenu(false);
    button.focus();
  });

  // In a wider window the links are in the bar again (admin.css)
  window
    .matchMedia('(min-width: 1025px)')
    .addEventListener('change', () => setMenu(false));
});
