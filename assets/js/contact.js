checkForm(document.querySelector('.inquiry-form'), {
  full_name: nameMistake,
  email: emailMistake,
  subject_type: needed('Please select a category.'),
  message: needed('Message is required.'),
});
