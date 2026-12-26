document.addEventListener("DOMContentLoaded", () => {
    const form = document.querySelector('form[action="actions/save-service.php"]');

    if (!form) return;

    const photoInput   = document.getElementById("servicePhotos");
    const photoPreview = document.getElementById("photoPreview");
    const MAX_PHOTOS   = 6;
    const MAX_BYTES    = 5 * 1024 * 1024;
    const PHOTO_TYPES  = ["image/jpeg", "image/png", "image/webp"];

    // How many photos the service will end up with after this save
    function photoTotal() {
        const existing = Number(photoInput.dataset.existing || 0);
        const removing = form.querySelectorAll('input[name="removePhotos[]"]:checked').length;
        return existing - removing + photoInput.files.length;
    }

    // Returns an error message for the chosen photos, or "" if they're fine
    function photoProblem() {
        for (const file of photoInput.files) {
            if (!PHOTO_TYPES.includes(file.type)) return `${file.name} isn’t a JPG, PNG or WEBP image.`;
            if (file.size > MAX_BYTES) return `${file.name} is bigger than 5MB.`;
        }
        if (photoTotal() > MAX_PHOTOS) return `A service can have up to ${MAX_PHOTOS} photos.`;
        return "";
    }

    // Show thumbnails of the newly chosen photos
    photoInput.addEventListener("change", () => {
        photoPreview.replaceChildren();
        for (const file of photoInput.files) {
            if (!PHOTO_TYPES.includes(file.type)) continue;
            const tile = document.createElement("div");
            tile.className = "photo-tile";
            const img = document.createElement("img");
            img.alt = file.name;
            img.src = URL.createObjectURL(file);
            img.onload = () => URL.revokeObjectURL(img.src);
            tile.appendChild(img);
            photoPreview.appendChild(tile);
        }
    });

    // What the form needs. The server has the last word (actions/save-service.php).
    checkForm(form, {
        categoryId: needed("Please select a category."),
        title: needed("Service title is required."),
        startingPrice: priceMistake,
        estimatedDuration: needed("Estimated duration is required."),
        servicePhotos: photoProblem,
    });

    function priceMistake(field) {
        const price = field.value.trim();

        if (price === "") return "Starting price is required.";
        return isNaN(price) || Number(price) <= 0 ? "Please enter a valid price." : "";
    }
});
