const forgotPasswordForm = document.getElementById("forgotPasswordForm");

// Once the link is sent there is nothing left to fill in
if (forgotPasswordForm.elements.email) {
    checkForm(forgotPasswordForm, { email: emailMistake });
}
