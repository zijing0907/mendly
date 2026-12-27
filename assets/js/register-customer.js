const customerRegistrationForm =
    document.getElementById("customerRegistrationForm");

/* What the form needs. The server has the last word (actions/save-customer.php). */

checkForm(customerRegistrationForm, {
    fullName: nameMistake,
    email: (field) =>
        isTaken(field) ? "This email is already registered." : emailMistake(field),
    phone: phoneMistake,
    state: needed("Please select your state."),
    city: cityMistake,
    password: newPasswordNeeded("Password is required."),
    confirmPassword: sameAs("password", "Please confirm your password."),
    terms: (box) =>
        box.checked ? "" : "Please agree to the terms and the privacy policy.",
});

/* The server came back with this address: it has an account already */

function isTaken({ value, dataset }) {
    return (
        dataset.taken !== "" &&
        value.trim().toLowerCase() === dataset.taken.toLowerCase()
    );
}

/* Personal details first, then the password */

takeSteps(customerRegistrationForm);
