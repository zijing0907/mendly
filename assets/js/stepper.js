/* ==========================================================================
   A FORM IN STEPS (stepper.js, after forms.js)
   Shows one .step of a form at a time and marks it in the circles above
   (includes/stepper.php). For two steps, three or more:

     checkForm(form, { ... });   // each step's button waits for its fields
     takeSteps(form);

   Every step ends in a submit button. Only the last one sends the form; the
   others go on to the next step. A button with the class "step-back" goes back.
   All steps stay on the page, so nothing that was filled in gets lost.
   ========================================================================== */
function takeSteps(form) {
  const steps = [...form.querySelectorAll('.step')];
  const circles = document.querySelectorAll('.stepper li');
  let now = 0;

  // Each step has its own place in the browser's history, so the browser's Back
  // and Forward buttons go from step to step as well
  const remembered = () => history.state?.step ?? 0;

  // checkForm turns a step's button grey as long as something is missing there
  // or before. Nobody gets past such a step.
  function furthest() {
    const unfinished = steps.findIndex((step) =>
      step.querySelector('[type="submit"][aria-disabled="true"]'),
    );
    return unfinished === -1 ? steps.length - 1 : unfinished;
  }

  function show(index) {
    now = index;
    steps.forEach((step, i) => {
      step.hidden = i !== now;
    });

    circles.forEach((circle, i) => {
      const isDone = i < now;
      circle.classList.toggle('is-done', isDone);
      circle.querySelector('.visually-hidden').textContent = isDone
        ? 'Done:'
        : '';

      if (i === now) circle.setAttribute('aria-current', 'step');
      else circle.removeAttribute('aria-current');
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

  form.addEventListener('submit', (event) => {
    if (event.defaultPrevented) {
      // checkForm found a mistake. It can be in an earlier step.
      const wrong = steps.findIndex((step) =>
        step.querySelector('.field-error:not(:empty)'),
      );
      if (wrong === -1 || wrong >= now) return;
      history.go(wrong - now);
      goTo(wrong);
      return;
    }

    if (now === steps.length - 1) return; // this one goes to the server
    event.preventDefault();
    history.pushState({ step: now + 1 }, '');
    goTo(now + 1);
  });

  form.querySelectorAll('.step-back').forEach((button) => {
    button.addEventListener('click', () => history.back());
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

  history.scrollRestoration = 'manual'; // a step starts at its top
  form.classList.add('has-steps');
  show(Math.min(remembered(), furthest()));
}
