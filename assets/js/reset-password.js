const resetPasswordForm = document.getElementById("resetPasswordForm");

// Not there when the link is too old
if (resetPasswordForm) {
    checkForm(resetPasswordForm, {
        newPassword: newPasswordNeeded("Password is required."),
        confirmNewPassword: sameAs("newPassword", "Please confirm your new password."),
    });
}
