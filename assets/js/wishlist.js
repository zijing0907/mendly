document.addEventListener('DOMContentLoaded', () => {
  const controls = document.getElementById('wishlistControls');
  const categoryFilter = document.getElementById('categoryFilter');
  const toast = document.getElementById('wishlistToast');
  const emptyState = document.getElementById('wishlistEmpty');
  const noMatch = document.getElementById('wishlistNoMatch');
  const serviceGrid = document.getElementById('serviceGrid');
  const savedCount = document.getElementById('savedCount');
  const savedWords = document.getElementById('savedWords');

  let toastTimer = null;

  const allCards = () => [...serviceGrid.querySelectorAll('[data-card]')];
  const shownCards = () => allCards().filter((card) => !card.hidden);

  // 1. Category filtering
  categoryFilter.addEventListener('change', () => {
    allCards().forEach((card) => {
      card.hidden =
        categoryFilter.value !== 'all' &&
        card.dataset.category !== categoryFilter.value;
    });

    checkEmptyState();
  });

  // 2. Remove from wishlist (heart)
  serviceGrid.querySelectorAll('.wishlist-heart').forEach((heart) => {
    heart.addEventListener('click', () => {
      const card = heart.closest('[data-card]');
      const serviceId = heart.dataset.serviceId;

      if (!card || !serviceId) return;

      heart.disabled = true;

      fetch('api/toggle-favorite.php', {
        method: 'POST',
        headers: csrfHeaders({
          'Content-Type': 'application/x-www-form-urlencoded',
        }),
        body: 'service_id=' + encodeURIComponent(serviceId),
      })
        .then((response) => {
          if (response.status === 401) {
            window.location.href = 'pages/login.php';
            return null;
          }
          return response.json();
        })
        .then((data) => {
          if (!data) return;

          // On the wishlist page, removing is the only action —
          // once it's unfavorited server-side, fade the card out
          if (!data.favorited) {
            showToast();
            removeCard(card);
          }
        })
        .catch(() => {
          heart.disabled = false;
        });
    });
  });

  // Fades the card out, then takes it off the page
  async function removeCard(card) {
    const cards = shownCards();
    const place = cards.indexOf(card);
    const neighbour = cards[place + 1] || cards[place - 1];

    card.classList.add('removing');
    await Promise.all(card.getAnimations().map((fade) => fade.finished));
    card.remove();

    updateSavedCount();
    checkEmptyState();

    // The heart that was pressed is gone; the keyboard goes on from the card
    // beside it, or from the way to more services
    const next = neighbour || emptyState;
    next.querySelector('a, .wishlist-heart')?.focus({ preventScroll: true });
  }

  function showToast() {
    if (!toast) return;

    toast.classList.add('show');

    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toast.classList.remove('show');
    }, 2200);
  }

  function updateSavedCount() {
    const count = allCards().length;

    savedCount.textContent = count;
    savedWords.textContent = count === 1 ? 'saved service' : 'saved services';
    controls.hidden = count === 0;
  }

  function checkEmptyState() {
    const nothingSaved = allCards().length === 0;

    emptyState.hidden = !nothingSaved;
    noMatch.hidden = nothingSaved || shownCards().length > 0;
  }
});
