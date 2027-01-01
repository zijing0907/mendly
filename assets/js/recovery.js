/* ==========================================================================
   THE WAY BACK INTO AN ACCOUNT (recovery.js, after forms.js)
   What can be wrong with the email and with the new password, and when the email
   can be sent once more. Each page has only one of these forms.
   ========================================================================== */
const emailForm = document.getElementById("forgotPasswordForm");
const passwordForm = document.getElementById("resetPasswordForm");
const button = document.querySelector("[data-busy]");
const isResend = button !== null && "wait" in button.dataset;

if (emailForm) {
    checkForm(emailForm, {
        email: (field) => emailMistake(field) && "Enter a full email address, like name@email.com.",
    });
}

if (passwordForm) {
    checkForm(passwordForm, {
        newPassword: newPasswordNeeded("Password is required."),
        confirmNewPassword: sameAs(
            "newPassword",
            "Please confirm your new password.",
            "Passwords don’t match. Try typing it again."
        ),
    });
}

// ----------------------------------------------------------------------
// "RESEND EMAIL" COUNTS DOWN
// ----------------------------------------------------------------------
// The page says how many seconds the server will make somebody wait (resetWait in
// includes/login-guard.php). Asked too early, it sends nothing.
const waitUntil = isResend ? Date.now() + button.dataset.wait * 1000 : 0;
let nextCount;

function countDown() {
    clearTimeout(nextCount);
    const left = waitUntil - Date.now();
    const seconds = Math.ceil(left / 1000);
    const time = seconds > 60 ? `${Math.ceil(seconds / 60)} min` : `${seconds}s`;

    button.disabled = seconds > 0;
    button.lastElementChild.textContent = seconds > 0 ? `Resend email (${time})` : "Resend email";

    if (seconds > 0) {
        nextCount = setTimeout(() => {
            countDown();
            // Said once at the end, not every second
            if (!button.disabled) spoken.textContent = "You can resend the email now.";
        }, left % 1000 || 1000);
    }
}

if (isResend) {
    countDown();

    // Sent again, the page looks the same as before. A moment later, because a
    // screen reader is still busy with the page itself.
    setTimeout(() => {
        if (button.dataset.news) spoken.textContent = button.dataset.news;
    }, 1000);
}

// ----------------------------------------------------------------------
// NOTHING IS SENT TWICE
// ----------------------------------------------------------------------
// The button can't be pressed while its form is on the way
document.addEventListener("submit", (event) => {
    if (!event.defaultPrevented) button.disabled = true;
});

// After "Back" the page can be the same one as before
window.addEventListener("pageshow", () => {
    if (isResend) countDown();
    else if (button) button.disabled = false;
});

// ----------------------------------------------------------------------
// ON THE WAY TO ANOTHER PAGE
// ----------------------------------------------------------------------
// The bears only fade into each other (includes/recovery.php). Where the next page
// has none, Chrome would report the missing one as an error.
window.addEventListener("pageswap", ({ activation, viewTransition }) => {
    if (!/((forgot|reset)-password|confirm-email)\.php/.test(activation?.entry?.url)) viewTransition?.skipTransition();
});
