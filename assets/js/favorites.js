document.addEventListener('DOMContentLoaded', () => {
  const favoriteButtons = document.querySelectorAll('.wishlist-heart, .favorite-btn');

  favoriteButtons.forEach((button) => {
    button.addEventListener('click', async () => {
      const serviceId = button.dataset.serviceId;

      if (!serviceId) {
        return;
      }

      button.disabled = true;

      try {
        const response = await fetch('api/toggle-favorite.php', {
          method: 'POST',
          headers: csrfHeaders({
            'Content-Type': 'application/x-www-form-urlencoded',
          }),
          body: 'service_id=' + encodeURIComponent(serviceId),
        });

        if (response.status === 401) {
          window.location.href = 'pages/login.php';
          return;
        }

        if (!response.ok) {
          throw new Error('Failed to update favorite.');
        }

        const data = await response.json();

        if (!data) {
          return;
        }

        const isFavorited = Boolean(data.favorited);

        // The heart fills in (service-card.css, service-details.css) and the
        // Service Details button also changes its words
        button.classList.toggle('active', isFavorited);
        button.setAttribute('aria-pressed', isFavorited ? 'true' : 'false');
        button.setAttribute('aria-label', isFavorited ? 'Remove from favorites' : 'Save to favorites');

        const words = button.querySelector('.favorite-text');

        if (words) {
          words.textContent = isFavorited ? 'Saved to Favorites' : 'Save to Favorites';
        }
      } catch (error) {
        console.error('Favorite error:', error);
      } finally {
        button.disabled = false;
      }
    });
  });
});
