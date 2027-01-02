/* ==========================================================================
   A FORM IN STEPS (stepper.js, after forms.js)
   Shows one .step of a form at a time and marks it in the circles above
   (includes/stepper.php). For two steps, three or more:

     checkForm(form, { ... });   // each step's button waits for its fields
     const openStep = takeSteps(form);

   Every step ends in a submit button. Only the last one sends the form; the
   others go on to the next step. A button with the class "step-back" goes back,
   and so does the circle of an earlier step.
   All steps stay on the page, so nothing that was filled in gets lost.

   takeSteps(form, isRight) asks isRight(step) before it goes on from a step, for what only the
   server knows. It can take a moment. If the answer is no, checkForm has to know by then what is
   wrong: the form is sent once more, and shows it.

   openStep(field) shows the step with that field: the server may still find a
   mistake that the page didn't.
   ========================================================================== */
function takeSteps(form, isRight = () => true) {
  const steps = [...form.querySelectorAll('.step')];
  const circles = [...document.querySelectorAll('.stepper li')];
  const last = steps.length - 1;
  let now = 0;
  let reached = 0; // the furthest that somebody has been

  // Each step has its own place in the browser's history, so the browser's Back
  // and Forward buttons go from step to step as well
  const remembered = () => history.state?.step ?? 0;

  function remember(from, to) {
    for (let i = from + 1; i <= to; i++) history.pushState({ step: i }, '');
  }

  // checkForm turns a step's button grey as long as something is missing there
  // or before. Nobody gets past such a step.
  function furthest() {
    const unfinished = steps.findIndex((step) =>
      step.querySelector('[type="submit"][aria-disabled="true"]'),
    );
    return unfinished === -1 ? last : unfinished;
  }

  const findStep = (selector) =>
    steps.findIndex((step) => step.querySelector(selector));

  function show(index) {
    now = index;
    reached = Math.max(reached, now);
    steps.forEach((step, i) => {
      step.hidden = i !== now;
    });

    // Somebody who goes back keeps the ticks of the later steps they finished
    const finished = Math.max(now, Math.min(reached, furthest()));

    circles.forEach((circle, i) => {
      const isDone = i < finished && i !== now;
      circle.classList.toggle('is-done', isDone);
      circle.querySelector('.visually-hidden').textContent = isDone
        ? 'Done:'
        : '';

      if (i === now) circle.setAttribute('aria-current', 'step');
      else circle.removeAttribute('aria-current');
      circle.querySelector('button').disabled = i === now || i > reached;
    });
  }

  // Like show, for somebody who is on the way: the new step slides in, and they
  // start at its heading
  function goTo(index) {
    steps[index].dataset.from = index < now ? 'left' : 'right';
    show(index);
    window.scrollTo(0, 0);
    steps[index].querySelector('h2').focus({ preventScroll: true });
  }

  function open(index) {
    if (index < now) history.go(index - now);
    else remember(now, index);
    goTo(index);
  }

  // On to a later step. Another click in the meantime does nothing. The button only shows that
  // it is busy if the answer takes longer than usual.
  let isAsking = false;

  async function goOn(index) {
    if (isAsking) return;
    isAsking = true;
    const from = now;
    const button = steps[from].querySelector('[type="submit"]');
    const slow = setTimeout(() => button.classList.add('is-busy'), 300);

    const isFine = await isRight(steps[from]);

    clearTimeout(slow);
    button.classList.remove('is-busy');
    isAsking = false;
    if (now !== from) return; // somebody has gone back
    if (isFine) open(index);
    else form.requestSubmit();
  }

  form.addEventListener('submit', (event) => {
    if (event.defaultPrevented) {
      // checkForm found a mistake. It can be in an earlier step.
      const wrong = findStep('.field-error:not(:empty)');
      if (wrong !== -1 && wrong < now) open(wrong);
      return;
    }

    if (now === last) return; // this one goes to the server
    event.preventDefault();
    goOn(now + 1);
  });

  form.querySelectorAll('.step-back').forEach((button) => {
    button.addEventListener('click', () => history.back());
  });

  // A step that was open before. The way to a later one is the same as with
  // "Continue": something may be wrong here by now.
  circles.forEach((circle, i) => {
    circle.querySelector('button').addEventListener('click', () => {
      if (i < now) open(i);
      else if (i <= furthest()) goOn(i);
      else form.requestSubmit();
    });
  });

  window.addEventListener('popstate', () => {
    const step = remembered();
    if (step > furthest()) history.go(furthest() - step);
    else if (step !== now) goTo(step);
  });

  // On the way back to this page, the browser fills in the answers again when
  // the page has loaded. After a reload they can be gone: then it's step 1.
  window.addEventListener('pageshow', () => {
    const step = Math.min(remembered(), furthest());
    if (step < remembered()) history.go(step - remembered());
    show(step);
  });

  // The page came back from the server: a message opens the step it is in
  if (!history.state) {
    remember(0, Math.min(findStep('.message-error:not(:empty)'), furthest()));
  }

  history.scrollRestoration = 'manual'; // a step starts at its top
  form.classList.add('has-steps');
  show(Math.min(remembered(), furthest()));

  return (field) => open(steps.indexOf(field.closest('.step')));
}
