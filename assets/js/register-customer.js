const customerRegistrationForm =
    document.getElementById("customerRegistrationForm");

const avatarInput =
    document.getElementById("avatar");

const avatarError =
    document.getElementById("avatarError");

const avatarSuccess =
    document.getElementById("avatarSuccess");

const avatarUploadLabel =
    document.getElementById("avatarUploadLabel");

const removeAvatarBtn =
    document.getElementById("removeAvatarBtn");

const photoPlaceholder =
    document.getElementById("photoPlaceholder");

// Shows the chosen photo in place of the icon
const photoPreviewImage = new Image();
photoPreviewImage.alt = "";
photoPreviewImage.hidden = true;
photoPlaceholder.after(photoPreviewImage);

/* Preview uploaded avatar */

avatarInput.addEventListener("change", function () {
    avatarError.textContent = "";
    avatarSuccess.textContent = "";

    const file = avatarInput.files[0];

    if (!file) {
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        avatarError.textContent =
            "Photo must be smaller than 5MB.";

        avatarInput.value = "";

        return;
    }

    const reader = new FileReader();

    reader.onload = function (event) {
        photoPreviewImage.src = event.target.result;
        photoPreviewImage.hidden = false;
        photoPlaceholder.hidden = true;

        avatarSuccess.textContent = "Photo added successfully!";
        avatarUploadLabel.textContent = "Change Photo";
        removeAvatarBtn.hidden = false;
    };

    reader.readAsDataURL(file);
});

/* Remove the selected avatar and reset back to the placeholder */

removeAvatarBtn.addEventListener("click", function () {
    avatarInput.value = "";
    avatarError.textContent = "";
    avatarSuccess.textContent = "";

    photoPreviewImage.hidden = true;
    photoPreviewImage.removeAttribute("src");
    photoPlaceholder.hidden = false;

    avatarUploadLabel.textContent = "Upload Photo";
    removeAvatarBtn.hidden = true;

    // This button is gone now; keep the keyboard at the upload button
    avatarInput.focus();
});

/* What the form needs. The server has the last word (actions/save-customer.php). */

checkForm(customerRegistrationForm, {
    fullName: needed("Full name is required."),
    email: emailMistake,
    phone: phoneMistake,
    state: needed("Please select your state."),
    city: cityMistake,
    password: newPasswordNeeded("Password is required."),
    confirmPassword: sameAs("password", "Please confirm your password."),
    terms: (box) => (box.checked ? "" : "You must agree to the terms and conditions."),
});
