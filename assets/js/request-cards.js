/* ==========================================================================
   A REPAIR IN ITS CONVERSATION (request-cards.js)
   How a message looks that is about a quotation, a collection or another step of a repair, and
   what an expert can do next. What a card says is read from the request each time, so an old
   one never offers what can't be done any more. A button has what it does in data-act, and the
   number of the quotation or arrangement in data-number (messages.js). After
   request-dialogs.js, which says what became of a quotation (fateOf) or arrangement (stateOf).
   ========================================================================== */
const talkCard = (kind, symbol, title, ...content) =>
  make(
    'article',
    { class: `talk-card is-${kind}` },
    make('h3', {}, icon(symbol), title),
    content
  );

const cardButton = (act, number, words, symbol, look = 'btn btn-main') =>
  make(
    'button',
    { type: 'button', class: look, 'data-act': act, 'data-number': number },
    make('span', {}, words),
    icon(symbol)
  );

const cardLink = (act, number, words) =>
  cardButton(act, number, words, 'chevron-right', 'card-link');

// "RM 45" and how long it takes
const amount = ({ total, time }) =>
  make(
    'p',
    { class: 'card-amount' },
    make('strong', {}, total),
    time && make('span', {}, icon('clock'), time)
  );

// Five stars, filled up to the rating (starRating() in includes/icons.php)
const starsOf = (rating) =>
  make('span', {
    class: 'stars',
    role: 'img',
    'aria-label': `${rating} out of 5`,
    style: `--rating: ${rating}`,
  });

// For a message about a repair (conversation.js): the bubble or card in its place. Without
// one, a line says what has happened.
function requestCard(message, { role, person, request }) {
  if (!request) return null;
  const quote = request.quotations[message.quotation];
  const plan = request.arrangements[message.arrangement];
  const isCustomer = role === 'customer';
  const { first } = person;

  const kinds = {
    // What the customer sent with the form
    request: () =>
      (request.words || request.photos.length > 0) && {
        text: request.words,
        pictures: request.photos,
      },

    quotation: () =>
      quote && {
        build: () => quoteCard(quote, isCustomer, first),
        about: [quote, isCustomer],
      },

    // The agreement is for both of them, so it stands on the left for both
    accepted: () =>
      quote && {
        side: 'theirs',
        state: '',
        build: () =>
          talkCard(
            'accepted',
            'check-circle',
            'Quote accepted',
            amount(quote),
            cardLink('quote', quote.id, 'View details')
          ),
        about: quote,
      },

    declined: () => quote?.reason && { text: quote.reason },

    // The expert has declined the request or cancelled the repair, and says why
    cancelled: () =>
      message.text && {
        build: () =>
          talkCard(
            'over',
            'circle-x',
            message.line,
            make('p', { class: 'card-text' }, message.text)
          ),
      },

    ready: () => ({
      build: () => readyCard(request, isCustomer, first),
      about: [request.state, request.arrangement],
    }),

    collection: () =>
      plan && {
        build: () => planCard(plan, message.text, request),
        about: [plan, request.state, request.arrangement],
      },

    dispatched: () =>
      plan && {
        build: () =>
          talkCard(
            'sent',
            'package',
            'On its way',
            facts([
              ['Courier', plan.courier],
              ['Tracking number', plan.number],
            ]),
            cardLink('plan', plan.id, 'View arrangement')
          ),
        about: plan,
      },

    completed: () => ({
      side: 'theirs',
      state: '',
      build: () =>
        talkCard(
          'accepted',
          'check-circle',
          'Repair completed',
          make(
            'p',
            {},
            isCustomer
              ? `How was it with ${first}?`
              : request.review
                ? `${first} has written a review.`
                : `${first} can write a review now.`
          ),
          isCustomer &&
            make(
              'a',
              {
                class: 'btn btn-quiet',
                href: `pages/my-requests.php?review=${request.id}`,
              },
              request.review ? 'View your review' : 'Write a review'
            )
        ),
      about: request.review,
    }),

    // The customer has written it, so for them the line says enough
    reviewed: () =>
      request.review &&
      !isCustomer && {
        build: () =>
          talkCard(
            'review',
            'star',
            `${first}’s review`,
            starsOf(request.review.rating),
            make(
              'a',
              { class: 'btn btn-quiet', href: request.review.href },
              'Read review'
            )
          ),
        about: request.review,
      },

    // It is below the review, where everybody can read it
    replied: () =>
      request.review?.reply &&
      isCustomer && {
        build: () =>
          talkCard(
            'review',
            'message',
            `${first}’s reply`,
            make('p', {}, request.review.reply.text),
            make(
              'a',
              { class: 'btn btn-quiet', href: request.review.reply.href },
              'Read reply'
            )
          ),
        about: request.review.reply,
      },
  };
  return kinds[message.type]?.() || null;
}

function quoteCard(quote, isCustomer, first) {
  const { id } = quote;
  const isOpen = quote.state === 'open';
  return talkCard(
    isOpen ? 'open' : 'over',
    'file-text',
    quote.revised ? 'Revised quote' : 'Repair quote',
    amount(quote),
    quote.previous &&
      isOpen &&
      make('p', { class: 'card-before' }, `Previous quote ${quote.previous}`),
    isOpen && isCustomer
      ? cardButton('quote', id, 'Review quote', 'chevron-right')
      : make(
          'div',
          { class: 'card-foot' },
          fateOf(quote, first),
          cardLink('quote', id, 'View details')
        ),
    isOpen &&
      !isCustomer &&
      cardButton('write', id, 'Change quote', 'pencil', 'btn btn-quiet')
  );
}

function readyCard({ state, arrangement }, isCustomer, first) {
  const isOver = state !== 'ready';
  const words = isCustomer
    ? `Choose pick up or courier with ${first}.`
    : `${first} can choose pick up or courier.`;
  return talkCard(
    isOver ? 'over' : 'open',
    'shopping-bag',
    'Ready for collection',
    make('p', {}, words),
    arrangement
      ? cardLink('plan', arrangement, 'View arrangement')
      : !isOver &&
          cardButton(
            'collect',
            null,
            isCustomer ? 'Arrange collection' : 'Suggest a collection',
            'arrow-right',
            isCustomer ? 'btn btn-main' : 'btn btn-quiet'
          )
  );
}

// Somebody's proposal. The other one confirms it, or suggests something else.
function planCard(plan, text, { state, arrangement }) {
  const isOpen = state === 'ready' && plan.id === arrangement;
  const isMyTurn = isOpen && plan.state === 'proposed' && !plan.mine;
  return talkCard(
    isOpen ? 'open' : 'over',
    plan.icon,
    plan.name,
    make('p', { class: 'card-day' }, plan.day ?? 'No date yet'),
    text && make('p', { class: 'card-text' }, text),
    make(
      'div',
      { class: 'card-foot' },
      stateOf(plan),
      !isMyTurn && cardLink('plan', plan.id, 'View arrangement')
    ),
    isMyTurn &&
      cardButton('plan', plan.id, 'Review arrangement', 'chevron-right')
  );
}

// What an expert can do next, above the field: the item of a list for settle() (tools.js). The
// words are the same as on Requests. A quotation that waits for its answer has that on its own
// card.
function expertStep({ role, request }) {
  if (role !== 'expert' || !request) return null;
  const { kind, step } = request;
  const symbols = {
    'In Progress': 'wrench',
    'Ready for Collection': 'shopping-bag',
    Completed: 'check-circle',
  };
  const [words, symbol, act] =
    {
      needs: ['Write quote', 'file-plus', 'write'],
      declined: ['Change quote', 'file-plus', 'write'],
      send: ['Mark as sent', 'package', 'send'],
    }[kind] ?? (step ? [step.button, symbols[step.status], 'step'] : []);
  if (!words) return null;

  const look = act === 'write' ? 'btn btn-main' : 'btn btn-quiet';
  return {
    key: 'step',
    state: words,
    build: () =>
      make(
        'button',
        { type: 'button', class: look, 'data-act': act },
        icon(symbol),
        words
      ),
  };
}
