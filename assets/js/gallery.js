document.addEventListener('DOMContentLoaded', () => {
  const mainImage = document.querySelector('.main-image');
  const previousButton = document.querySelector('.gallery-control.previous');
  const nextButton = document.querySelector('.gallery-control.next');
  const thumbnails = document.querySelectorAll('.thumbnail');

  if (!mainImage || thumbnails.length === 0) {
    return;
  }

  const images = Array.from(thumbnails).map((thumbnail) => ({
    src: thumbnail.src,
    alt: thumbnail.alt,
  }));

  let currentIndex = 0;

  function showImage(index) {
    if (images.length === 0) {
      return;
    }

    currentIndex = (index + images.length) % images.length;

    mainImage.src = images[currentIndex].src;
    mainImage.alt = images[currentIndex].alt;

    thumbnails.forEach((thumbnail, thumbnailIndex) => {
      const isShown = thumbnailIndex === currentIndex;

      thumbnail.classList.toggle('active', isShown);
      thumbnail.closest('button').setAttribute('aria-current', String(isShown));
    });
  }

  previousButton?.addEventListener('click', () => {
    showImage(currentIndex - 1);
  });

  nextButton?.addEventListener('click', () => {
    showImage(currentIndex + 1);
  });

  // Each small photo sits in a button, so the keyboard can reach it too
  thumbnails.forEach((thumbnail, index) => {
    thumbnail.closest('button').addEventListener('click', () => {
      showImage(index);
    });
  });

  showImage(0);
});
