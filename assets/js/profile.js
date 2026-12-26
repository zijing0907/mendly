document.addEventListener("DOMContentLoaded", () => {

    /* ==========================================================
       After saving, the page loads again at the top. Go to the
       message, which can be further down.
       ========================================================== */

    document.querySelector(".account .message")?.scrollIntoView({ block: "center" });

    /* ==========================================================
       Live preview when a new photo is selected — updates both the
       inline "Replace Photo" preview circle and the profile summary
       avatar at the top of the page, before Save Changes is even
       clicked.
       ========================================================== */

    const photoInputs = [
        { inputId: "businessPhoto", previewId: "businessPhotoPreview" },
        { inputId: "avatar", previewId: "avatarPreview" },
    ];

    const profileSummaryAvatar = document.getElementById("profileSummaryAvatar");

    // Remember what each preview looked like before any edits, so
    // clicking "Cancel" can put back the saved photo if the user picked
    // a new one but didn't actually save.
    const originalPreviewHtml = {};

    if (profileSummaryAvatar) {
        originalPreviewHtml.profileSummaryAvatar = profileSummaryAvatar.innerHTML;
    }

    photoInputs.forEach(({ previewId }) => {
        const preview = document.getElementById(previewId);
        if (preview) originalPreviewHtml[previewId] = preview.innerHTML;
    });

    photoInputs.forEach(({ inputId, previewId }) => {
        const input   = document.getElementById(inputId);
        const preview = document.getElementById(previewId);

        if (!input || !preview) return;

        input.addEventListener("change", () => {
            const file = input.files[0];

            if (!file) return;

            const reader = new FileReader();

            reader.onload = (event) => {
                const imageHtml =
                    '<img src="' + event.target.result + '" alt="New photo preview">';

                preview.innerHTML = imageHtml;

                if (profileSummaryAvatar) {
                    profileSummaryAvatar.innerHTML = imageHtml;
                }
            };

            reader.readAsDataURL(file);
        });
    });

    /* ==========================================================
       Toggle between read-only Account Details view and edit form
       ========================================================== */

    const accountDetailsView = document.getElementById("accountDetailsView");
    const accountDetailsFormEl = document.getElementById("accountDetailsForm");
    const editDetailsBtn = document.getElementById("editDetailsBtn");
    const cancelEditBtn = document.getElementById("cancelEditBtn");

    if (editDetailsBtn && accountDetailsView && accountDetailsFormEl) {
        editDetailsBtn.addEventListener("click", () => {
            accountDetailsView.hidden = true;
            accountDetailsFormEl.hidden = false;
            document.getElementById("fullName").focus();
        });
    }

    if (cancelEditBtn && accountDetailsView && accountDetailsFormEl) {
        cancelEditBtn.addEventListener("click", () => {
            accountDetailsFormEl.hidden = true;
            accountDetailsView.hidden = false;
            editDetailsBtn.focus();

            // Undo any unsaved photo selection — put the previews back to
            // what was actually saved, and clear the file inputs so a
            // future edit doesn't still show the old selection.
            photoInputs.forEach(({ inputId, previewId }) => {
                const input   = document.getElementById(inputId);
                const preview = document.getElementById(previewId);

                if (input) input.value = "";
                if (preview && originalPreviewHtml[previewId] !== undefined) {
                    preview.innerHTML = originalPreviewHtml[previewId];
                }
            });

            if (profileSummaryAvatar && originalPreviewHtml.profileSummaryAvatar !== undefined) {
                profileSummaryAvatar.innerHTML = originalPreviewHtml.profileSummaryAvatar;
            }
        });
    }

    /* ==========================================================
       Account Details form
       ========================================================== */

    const accountDetailsForm = document.getElementById("accountDetailsForm");

    if (accountDetailsForm) {
        const rules = {
            fullName: nameMistake,
            email: emailMistake,
            phone: phoneMistake,
            state: needed("Please select your state."),
            city: cityMistake,
        };

        // Only experts have a business
        if (accountDetailsForm.elements.businessName) {
            rules.businessName = needed("Business name is required.");
        }

        checkForm(accountDetailsForm, rules);
    }

    function nameMistake(field) {
        const name = field.value.trim();
        if (!name) return "Full name is required.";

        // Letters of any script, spaces, and the signs real names have:
        // Siti O’Neil, Tan Ah-Kow, Muthu A/L Raman, Lim Mei @ May.
        return /^[\p{L}\p{M}\s'’.\-\/@]+$/u.test(name)
            ? ""
            : "Full name can only contain letters, spaces, hyphens and apostrophes.";
    }

    /* ==========================================================
       Change Password form
       ========================================================== */

    const changePasswordForm = document.getElementById("changePasswordForm");

    if (changePasswordForm) {
        checkForm(changePasswordForm, {
            currentPassword: passwordNeeded("Current password is required."),
            newPassword: newPasswordNeeded("New password is required."),
            confirmNewPassword: sameAs("newPassword", "Please confirm your new password."),
        });
    }

    /* ==========================================================
       Delete Account form
       ========================================================== */

    const deleteAccountView = document.getElementById("deleteAccountView");
    const deleteAccountBtn = document.getElementById("deleteAccountBtn");
    const cancelDeleteBtn = document.getElementById("cancelDeleteBtn");
    const deleteAccountForm = document.getElementById("deleteAccountForm");

    if (deleteAccountBtn && deleteAccountView && deleteAccountForm) {
        deleteAccountBtn.addEventListener("click", () => {
            deleteAccountView.hidden = true;
            deleteAccountForm.hidden = false;
            document.getElementById("deletePassword").focus();
        });
    }

    if (cancelDeleteBtn && deleteAccountView && deleteAccountForm) {
        cancelDeleteBtn.addEventListener("click", () => {
            deleteAccountForm.hidden = true;
            deleteAccountView.hidden = false;
            deleteAccountBtn.focus();
        });
    }

    if (deleteAccountForm) {
        checkForm(deleteAccountForm, {
            deletePassword: passwordNeeded("Please enter your password to confirm."),
        });

        deleteAccountForm.addEventListener("submit", function (event) {
            if (event.defaultPrevented) return; // the password is still missing

            const confirmed = window.confirm(
                "Are you sure you want to permanently delete your account? This cannot be undone."
            );

            if (!confirmed) {
                event.preventDefault();
            }
            // If confirmed, let the form submit normally to actions/delete-account.php
        });
    }
});
