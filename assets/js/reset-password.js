const resetPasswordForm = document.getElementById("resetPasswordForm");

if (resetPasswordForm) {
    const newPasswordInput = document.getElementById("newPassword");
    const confirmNewPasswordInput = document.getElementById("confirmNewPassword");

    const newPasswordError = document.getElementById("newPasswordError");
    const confirmNewPasswordError = document.getElementById("confirmNewPasswordError");

    resetPasswordForm.addEventListener("submit", function (event) {
        event.preventDefault();

        newPasswordError.textContent = "";
        confirmNewPasswordError.textContent = "";

        const newPassword = newPasswordInput.value;
        const confirmNewPassword = confirmNewPasswordInput.value;

        let isValid = true;

        if (newPassword === "") {
            newPasswordError.textContent = "Password is required.";
            isValid = false;
        } else if (newPasswordMistake(newPasswordInput)) {
            newPasswordError.textContent = newPasswordMistake(newPasswordInput);
            isValid = false;
        }

        if (confirmNewPassword === "") {
            confirmNewPasswordError.textContent = "Please confirm your new password.";
            isValid = false;
        } else if (confirmNewPassword !== newPassword) {
            confirmNewPasswordError.textContent = "Passwords do not match.";
            isValid = false;
        }

        if (isValid) {
            resetPasswordForm.submit();
        }
    });
}
