document.addEventListener('DOMContentLoaded', () => {
  checkForm(document.querySelector('.request-form'), {
    item_name: needed('Item name is required.'),
    repair_description: needed('Repair description is required.'),
  });

  const fileInput = document.getElementById('reference_images');
  const previewContainer = document.getElementById('image-preview');
  const counter = document.getElementById('image-count');
  const error = document.getElementById('image-error');

  if (!fileInput || !previewContainer || !counter || !error) return;

  // The same limits as pages/submit-request.php
  const MAX_FILES = 5;
  const MAX_BYTES = 5 * 1024 * 1024;
  const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

  // What is wrong with the chosen photos ('' when nothing is)
  function findProblem(files) {
    if (files.length > MAX_FILES) {
      return 'You can upload a maximum of 5 images.';
    }

    const unsupported = files.find(
      (file) => !ALLOWED_TYPES.includes(file.type),
    );
    if (unsupported) return unsupported.name + ' is not a supported image.';

    if (files.some((file) => file.size > MAX_BYTES)) {
      return 'Each image must not exceed 5MB.';
    }

    return '';
  }

  fileInput.addEventListener('change', () => {
    const problem = findProblem([...fileInput.files]);

    error.textContent = problem;
    if (problem) fileInput.value = '';

    const files = [...fileInput.files];

    counter.textContent = `${files.length} / ${MAX_FILES} images selected`;

    previewContainer.replaceChildren(
      ...files.map((file) => {
        const image = document.createElement('img');
        image.src = URL.createObjectURL(file);
        image.alt = file.name;
        image.onload = () => URL.revokeObjectURL(image.src);
        return image;
      }),
    );
  });
});
