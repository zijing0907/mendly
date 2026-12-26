// A login only has to be complete. Whether it's the right one is for the server
// to say (actions/process-login.php).
checkForm(document.getElementById("loginForm"), {
    email: emailMistake,
    password: passwordNeeded("Password is required."),
});
