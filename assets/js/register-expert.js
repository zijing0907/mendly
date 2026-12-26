const expertRegistrationForm =
    document.getElementById("expertRegistrationForm");

const descriptionInput =
    document.getElementById("description");

const characterCount =
    document.getElementById("characterCount");

const businessPhotoInput =
    document.getElementById("businessPhoto");

const businessPhotoError =
    document.getElementById("businessPhotoError");

const businessPhotoSuccess =
    document.getElementById("businessPhotoSuccess");

const businessPhotoUploadLabel =
    document.getElementById("businessPhotoUploadLabel");

const removeBusinessPhotoBtn =
    document.getElementById("removeBusinessPhotoBtn");

const photoPlaceholder =
    document.getElementById("photoPlaceholder");

// Shows the chosen photo in place of the icon
const photoPreviewImage = new Image();
photoPreviewImage.alt = "";
photoPreviewImage.hidden = true;
photoPlaceholder.after(photoPreviewImage);

/* Preview uploaded business photo */

businessPhotoInput.addEventListener("change", function () {
    businessPhotoError.textContent = "";
    businessPhotoSuccess.textContent = "";

    const file = businessPhotoInput.files[0];

    if (!file) {
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        businessPhotoError.textContent =
            "Photo must be smaller than 5MB.";

        businessPhotoInput.value = "";

        return;
    }

    const reader = new FileReader();

    reader.onload = function (event) {
        photoPreviewImage.src = event.target.result;
        photoPreviewImage.hidden = false;
        photoPlaceholder.hidden = true;

        businessPhotoSuccess.textContent = "Photo added successfully!";
        businessPhotoUploadLabel.textContent = "Change Photo";
        removeBusinessPhotoBtn.hidden = false;
    };

    reader.readAsDataURL(file);
});

/* Remove the selected photo and reset back to the placeholder */

removeBusinessPhotoBtn.addEventListener("click", function () {
    businessPhotoInput.value = "";
    businessPhotoError.textContent = "";
    businessPhotoSuccess.textContent = "";

    photoPreviewImage.hidden = true;
    photoPreviewImage.removeAttribute("src");
    photoPlaceholder.hidden = false;

    businessPhotoUploadLabel.textContent = "Upload Photo";
    removeBusinessPhotoBtn.hidden = true;

    // This button is gone now; keep the keyboard at the upload button
    businessPhotoInput.focus();
});

/* Count description characters */

descriptionInput.addEventListener("input", function () {
    characterCount.textContent =
        descriptionInput.value.length;
});

/* What the form needs. The server has the last word (actions/save-expert.php). */

checkForm(expertRegistrationForm, {
    fullName: needed("Full name is required."),
    businessName: needed("Business or workshop name is required."),
    email: emailMistake,
    phone: phoneMistake,
    password: newPasswordNeeded("Password is required."),
    confirmPassword: sameAs("password", "Please confirm your password."),
    experience: needed("Please select your years of experience."),
    state: needed("Please select your state."),
    city: cityMistake,
    description: descriptionMistake,
    terms: (box) => (box.checked ? "" : "You must agree to the terms and conditions."),
});

function descriptionMistake(field) {
    const length = field.value.trim().length;

    if (length === 0) return "Professional description is required.";
    return length < 20 ? "Please provide at least 20 characters." : "";
}
