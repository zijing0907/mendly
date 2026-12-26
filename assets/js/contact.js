checkForm(document.querySelector('.inquiry-form'), {
  full_name: needed('Full name is required.'),
  email: emailMistake,
  subject_type: needed('Please select a category.'),
  message: needed('Message is required.'),
});
