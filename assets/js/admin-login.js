checkForm(document.querySelector('.admin-login form'), {
  username: needed('Username is required.'),
  password: passwordNeeded('Password is required.'),
});
