/* ==========================================================================
   THE CALENDAR (date-picker.js)
   For the preferred date of a request. The browser's own date field keeps the date, as
   2027-02-20. The button in its place shows it in words and opens the calendar: below the
   field, or as a sheet on a phone (section 9 of submit-request.css).
   Only "Apply" and "Clear" change the date. Closing in any other way changes nothing.
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
  const get = (id) => document.getElementById(id);
  const input = get('preferred_date');
  const button = get('openCalendar');
  const words = get('dateInWords');
  const calendar = get('calendar');
  const head = calendar.querySelector('.calendar-head');
  const body = calendar.querySelector('.calendar-body');
  const month = get('calendarMonth');
  const days = get('calendarDays');
  const earlier = get('earlierMonth');
  const apply = get('applyDate');
  const page = document.documentElement;

  const NOTHING = words.textContent;
  const GAP = 12; // between the field and the calendar
  const EDGE = 8; // between the calendar and the edge of the window

  let chosen; // the day marked in the calendar, or ''
  let current; // the day the keyboard is at. Its month is the one that is shown.
  let rows; // how many weeks the sheet has had room for since it was opened

  // ----------------------------------------------------------------------
  // 1. DAYS
  // ----------------------------------------------------------------------
  // A day is always written as 2027-02-20, so two days can be compared like words. All
  // sums are done in UTC, where no day is shorter than another.
  const written = (date) => date.toISOString().slice(0, 10);
  const inWords = (day, parts) =>
    new Date(day).toLocaleDateString('en-GB', { timeZone: 'UTC', ...parts });

  const addDays = (day, number) => {
    const date = new Date(day);
    return written(new Date(date.setUTCDate(date.getUTCDate() + number)));
  };

  // A month after 31 January is 28 or 29 February
  const addMonths = (day, number) => {
    const [year, thisMonth, date] = day.split('-').map(Number);
    const last = new Date(Date.UTC(year, thisMonth + number, 0));
    if (date < last.getUTCDate()) last.setUTCDate(date);
    return written(last);
  };

  // What day it is in Malaysia, wherever this browser is (Swedes write dates like this).
  // The page came with the day on our server, in case the clock here is slow.
  const today = () => {
    const here = new Date().toLocaleDateString('sv-SE', {
      timeZone: 'Asia/Kuala_Lumpur',
    });
    return here > input.min ? here : input.min;
  };

  // ----------------------------------------------------------------------
  // 2. THE FIELD
  // ----------------------------------------------------------------------
  function showDate() {
    words.textContent = input.value
      ? inWords(input.value, { day: 'numeric', month: 'long', year: 'numeric' })
      : NOTHING;
    button.classList.toggle('is-empty', !input.value);
  }

  function setDate(day) {
    input.value = day;
    input.dispatchEvent(new Event('input', { bubbles: true })); // a message goes away
    showDate();
    calendar.close();
  }

  button.hidden = false;
  get('dateLabel').htmlFor = button.id;
  input.tabIndex = -1;
  input.setAttribute('aria-hidden', 'true');
  input.addEventListener('focus', () => button.focus()); // forms.js goes to a mistake
  window.addEventListener('pageshow', showDate); // the browser may have kept a date
  showDate();

  // ----------------------------------------------------------------------
  // 3. THE MONTH
  // ----------------------------------------------------------------------
  // The marks move without drawing the days again, so they can fade
  function markDays() {
    days.querySelectorAll('button').forEach((day) => {
      const { day: date } = day.dataset;
      const isChosen = date === chosen;
      day.parentElement.setAttribute('aria-selected', String(isChosen));
      day.tabIndex = date === current ? 0 : -1;
      day.setAttribute(
        'aria-label',
        inWords(date, {
          weekday: 'long',
          day: 'numeric',
          month: 'long',
          year: 'numeric',
        }) + (isChosen ? ', selected' : '')
      );
    });
    apply.disabled = !chosen;
  }

  function drawMonth() {
    const now = today();
    const first = `${current.slice(0, 8)}01`;
    const blanks = new Date(first).getUTCDay(); // Sunday is 0
    const next = addMonths(first, 1);

    // A sheet that got lower again would put its X where a finger has just pressed an
    // arrow. So it keeps its height while it is open.
    const length = Number(addDays(next, -1).slice(8));
    rows = Math.max(isSheet() ? rows : 5, Math.ceil((blanks + length) / 7));

    const weeks = Array.from({ length: rows }, (_, week) => {
      const row = document.createElement('tr');
      for (let weekday = 0; weekday < 7; weekday += 1) {
        const cell = row.insertCell();
        const date = addDays(first, week * 7 + weekday - blanks);
        if (date < first || date >= next) continue;

        const day = document.createElement('button');
        day.type = 'button';
        day.textContent = Number(date.slice(8));
        day.dataset.day = date;
        day.disabled = date < now;
        if (date === now) day.setAttribute('aria-current', 'date');
        cell.append(day);
      }
      return row;
    });
    days.replaceChildren(...weeks);

    month.textContent = inWords(first, { month: 'long', year: 'numeric' });
    earlier.setAttribute('aria-disabled', String(first <= now));
    markDays();
  }

  // Shows the month of a day. Days that are over can't be reached.
  function goTo(day) {
    const now = today();
    current = day < now ? now : day;
    drawMonth();
  }

  // In a low window only the days scroll, never the page behind them
  function focusDay() {
    const day = days.querySelector('[tabindex="0"]');
    day.focus({ preventScroll: true });
    const { top, bottom } = day.getBoundingClientRect();
    const view = body.getBoundingClientRect();
    body.scrollTop +=
      Math.min(0, top - view.top) + Math.max(0, bottom - view.bottom);
  }

  earlier.addEventListener('click', () => {
    if (earlier.getAttribute('aria-disabled') === 'false') {
      goTo(addMonths(current, -1));
    }
  });
  get('laterMonth').addEventListener('click', () =>
    goTo(addMonths(current, 1))
  );

  days.addEventListener('click', ({ target }) => {
    const { day } = target.dataset;
    if (!day) return;
    chosen = day;
    current = day;
    markDays();
  });

  days.addEventListener('keydown', (event) => {
    if (event.altKey || event.ctrlKey || event.metaKey) return;
    const weekday = new Date(current).getUTCDay();
    const year = event.shiftKey ? 12 : 1;
    const day = {
      ArrowLeft: () => addDays(current, -1),
      ArrowRight: () => addDays(current, 1),
      ArrowUp: () => addDays(current, -7),
      ArrowDown: () => addDays(current, 7),
      Home: () => addDays(current, -weekday),
      End: () => addDays(current, 6 - weekday),
      PageUp: () => addMonths(current, -year),
      PageDown: () => addMonths(current, year),
    }[event.key]?.();
    if (!day) return;

    event.preventDefault();
    goTo(day);
    focusDay();
  });

  // ----------------------------------------------------------------------
  // 4. OPENING AND CLOSING
  // ----------------------------------------------------------------------
  // The sheet has its place from the stylesheet, and the page behind it stays put. Anywhere
  // else the calendar is below the field, to the right. If there isn't enough room, it goes
  // above the field, or as far up as it has to.
  const isSheet = () => getComputedStyle(calendar).position === 'fixed';

  function placeCalendar() {
    page.classList.toggle('drawer-open', isSheet());
    calendar.style.inset = '';
    if (isSheet()) return;

    const field = button.getBoundingClientRect();
    const { offsetWidth: width, offsetHeight: height } = calendar;

    // It stays there for every month, so that the arrows don't move away. With a mouse every
    // month is equally high (see the stylesheet). With a finger, one of six weeks is higher
    // and has to fit in as well.
    const { length: weeks, [0]: week } = days.rows;
    const isMouse = window.matchMedia('(pointer: fine)').matches;
    const spare = isMouse ? 0 : (6 - weeks) * week.offsetHeight;
    const lowest = page.clientHeight - EDGE - height - spare;
    const above = field.top - GAP - height;
    let top = field.bottom + GAP;
    if (top > lowest) top = above >= EDGE ? above : lowest;
    top = Math.max(EDGE, Math.min(top, lowest));
    const left = Math.max(EDGE, field.right - width);
    calendar.style.inset = `${top + window.scrollY}px auto auto ${left + window.scrollX}px`;
  }

  button.addEventListener('click', () => {
    chosen = input.value >= today() ? input.value : '';
    rows = 5;
    // The browser focuses something in the calendar and scrolls the page to it, unless it is
    // well in view. Its real place comes right after that.
    if (!isSheet()) {
      const middle = window.scrollY + window.innerHeight / 2;
      calendar.style.inset = `${middle}px auto auto 0`;
    }
    calendar.showModal();
    button.setAttribute('aria-expanded', 'true');
    goTo(chosen);
    placeCalendar();
    focusDay();
  });

  calendar.addEventListener('close', () => {
    page.classList.remove('drawer-open');
    button.setAttribute('aria-expanded', 'false');
    button.focus({ preventScroll: true });
  });

  apply.addEventListener('click', () => setDate(chosen));
  get('clearDate').addEventListener('click', () => setDate(''));
  get('closeCalendar').addEventListener('click', () => calendar.close());
  window.addEventListener('resize', () => {
    if (calendar.open) placeCalendar();
  });

  // Beside the calendar: pressed and let go there
  let isBeside = false;
  calendar.addEventListener('pointerdown', ({ target }) => {
    isBeside = target === calendar;
  });
  calendar.addEventListener('click', ({ target }) => {
    if (isBeside && target === calendar) calendar.close();
  });

  // Pulling the sheet down by its head
  let from = null;
  head.addEventListener('pointerdown', (event) => {
    if (event.button || event.target.closest('button')) return;
    from = event.clientY;
    head.setPointerCapture(event.pointerId);
    calendar.classList.add('pulled');
  });
  head.addEventListener('pointermove', ({ clientY }) => {
    if (from === null) return;
    calendar.style.translate = `0 ${Math.max(0, clientY - from)}px`;
  });
  ['pointerup', 'pointercancel'].forEach((type) => {
    head.addEventListener(type, ({ clientY }) => {
      if (from === null) return;
      const pulled = clientY - from;
      from = null;
      calendar.classList.remove('pulled');
      calendar.style.translate = '';
      if (type === 'pointerup' && pulled > 80) calendar.close();
    });
  });
});
