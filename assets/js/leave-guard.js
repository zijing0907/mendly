/* ==========================================================================
   LEAVING WITHOUT SAVING (leave-guard.js): the form for a service of an expert (add-service.js),
   their public profile (public-profile.js), and the details of a customer (customer-details.js).
   Before something that was typed gets lost, the page asks (includes/leave-sheet.php). After
   tools.js and sheet.js.
   ========================================================================== */
// isChanged says whether there is something to lose, and otherwise is where Back leads when
// there is nothing before this page. Returns two functions. goTo() leaves without asking: the next
// page takes the place of this one, so Back leads to where somebody was before. askFirst() asks
// before something else than the page is left: a dialog, for example.
function guardLeaving(form, isChanged, otherwise) {
  const sheet = document.getElementById('leaveSheet');
  let isLeaving = false;
  let leave; // what happens then

  function askFirst(way) {
    leave = way;
    openDialog(sheet);
  }
  const askToGo = (way) =>
    askFirst(() => {
      isLeaving = true;
      way();
    });

  document.getElementById('leaveNow').addEventListener('click', () => leave());

  // A link of this page, also in the menu. In a new tab it takes nothing away, and neither does
  // one to another place on this page.
  window.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');
    if (!link || link.target || event.defaultPrevented) return;
    const isHere =
      link.hash &&
      link.href.split('#')[0] === window.location.href.split('#')[0];
    if (isHere || !isPlainClick(event) || !isChanged()) return;
    event.preventDefault();
    if (link.closest('.mobile-drawer')) {
      document.getElementById('closeDrawerBtn').click();
    }
    askToGo(() => window.location.assign(link.href));
  });

  // The Back button of the browser. After the first change it has one step more, which leads
  // here, so there is time to ask.
  const addStep = () => window.history.pushState({ isStep: true }, '');
  let hasStep = window.history.state?.isStep === true; // after loading the page again

  ['input', 'change'].forEach((type) => {
    form.addEventListener(type, () => {
      if (hasStep || !isChanged()) return;
      hasStep = true;
      addStep();
    });
  });

  function goBack(steps) {
    isLeaving = true;
    window.history.go(-steps);
    // There is nothing before this page in a new tab
    setTimeout(() => window.location.replace(otherwise), 600);
  }

  window.addEventListener('popstate', () => {
    if (isLeaving || !hasStep) return;
    if (!isChanged()) {
      goBack(1);
      return;
    }
    addStep();
    if (!sheet.open) askToGo(() => goBack(2));
  });

  // Closing the tab, or loading it again: the browser asks in its own words
  window.addEventListener('beforeunload', (event) => {
    if (!isLeaving && isChanged()) event.preventDefault();
  });

  // Back from another page: as it is saved now, not as it was left
  window.addEventListener('pageshow', ({ persisted }) => {
    if (persisted) window.location.reload();
  });

  function goTo(address) {
    isLeaving = true;
    const replace = () => window.location.replace(address);
    if (!hasStep) {
      replace();
      return;
    }
    window.addEventListener('popstate', replace, { once: true });
    window.history.back();
    setTimeout(replace, 600);
  }
  return { goTo, askFirst };
}
