const customerRegistrationForm =
    document.getElementById("customerRegistrationForm");

/* What the form needs. The server has the last word (actions/save-customer.php). */

checkForm(customerRegistrationForm, {
    fullName: nameMistake,
    email: newEmailMistake,
    phone: phoneMistake,
    state: stateMistake,
    city: cityMistake,
    password: newPasswordNeeded("Password is required."),
    confirmPassword: sameAs("password", "Please confirm your password."),
    terms: ticked("Please agree to the terms and the privacy policy."),
});

/* Personal details first, then the password */

takeSteps(customerRegistrationForm);
