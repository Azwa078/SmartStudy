// Bootstrap Form Validation & Password Match Check
document.addEventListener('DOMContentLoaded', () => {
  const forms = document.querySelectorAll('.needs-validation');

  Array.from(forms).forEach((form) => {
    form.addEventListener(
      'submit',
      (event) => {
        const password = document.getElementById('password');
        const confirmPassword = document.getElementById('confirmPassword');

        if (confirmPassword && password.value !== confirmPassword.value) {
          confirmPassword.setCustomValidity('Passwords do not match');
        } else if (confirmPassword) {
          confirmPassword.setCustomValidity('');
        }

        if (!form.checkValidity()) {
          event.preventDefault();
          event.stopPropagation();
        }

        form.classList.add('was-validated');
      },
      false
    );
  });
});
