<?php
require_once 'includes/helpers.php';
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . home_for_role($_SESSION['role'] ?? 'student'));
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register – SmartStudy</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body { background-color:#f8fafc; font-family:'Inter',system-ui,-apple-system,sans-serif; color:#1e293b; }
    .navbar-brand { font-weight:700; color:#0f172a; }
    .btn-purple { background-color:#6366f1; color:#fff; border:none; }
    .btn-purple:hover { background-color:#4f46e5; color:#fff; }
    .card-custom { border:none; border-radius:1.5rem; box-shadow:0 10px 25px -5px rgba(0,0,0,.05),0 8px 10px -6px rgba(0,0,0,.05); }
    .form-control,.input-group-text,.form-select { background-color:#f8fafc; border-color:#e2e8f0; }
    .form-control:focus,.form-select:focus { background-color:#fff; border-color:#6366f1; box-shadow:0 0 0 .25rem rgba(99,102,241,.15); }
    .role-option { cursor:pointer; border:1px solid #e2e8f0; border-radius:.75rem; padding:.75rem 1rem; background:#f8fafc; }
    .role-option:has(input:checked) { border-color:#6366f1; background:#eef2ff; }
  </style>
  <script src="https://www.gstatic.com/firebasejs/9.22.0/firebase-app-compat.js"></script>
  <script src="https://www.gstatic.com/firebasejs/9.22.0/firebase-auth-compat.js"></script>
</head>
<body>
  <nav class="navbar navbar-expand-lg navbar-light bg-white py-3 border-bottom">
    <div class="container">
      <a class="navbar-brand d-flex align-items-center gap-2" href="index.html">
        <span class="rounded-circle p-1 d-inline-flex text-white" style="background:#6366f1;width:28px;height:28px;align-items:center;justify-content:center;"><i class="bi bi-book-fill fs-6"></i></span>
        SmartStudy
      </a>
      <div class="d-flex align-items-center gap-3">
        <a href="login.php" class="text-decoration-none text-dark fw-semibold small">Login</a>
        <a href="register.php" class="btn btn-purple rounded-pill px-4 small fw-semibold">Get Started</a>
      </div>
    </div>
  </nav>

  <div class="container my-5">
    <div class="row justify-content-center">
      <div class="col-md-9 col-lg-7">
        <div class="card card-custom bg-white p-4 p-md-5">
          <div class="mb-4">
            <span class="small fw-bold text-uppercase" style="color:#6366f1;"><i class="bi bi-mortarboard me-1"></i> Join The Collective</span>
            <h2 class="fw-bold text-dark mt-1">Create Your Account</h2>
            <p class="text-muted small">We will email you a verification link. Open it once, then you can log in.</p>
          </div>

          <div id="msgBox" style="display:none;"></div>

          <form id="registerForm">

            <div class="mb-3">
              <label class="form-label small fw-semibold text-dark">I am registering as *</label>
              <div class="row g-2">
                <div class="col-6">
                  <label class="role-option d-flex align-items-center gap-2 w-100">
                    <input type="radio" name="role" value="student" checked>
                    <span><i class="bi bi-mortarboard me-1"></i> Student</span>
                  </label>
                </div>
                <div class="col-6">
                  <label class="role-option d-flex align-items-center gap-2 w-100">
                    <input type="radio" name="role" value="admin">
                    <span><i class="bi bi-person-workspace me-1"></i> Teacher / Admin</span>
                  </label>
                </div>
              </div>
            </div>

            <div class="mb-3" id="adminCodeBox" style="display:none;">
              <label class="form-label small fw-semibold text-dark">Teacher / Admin invite code *</label>
              <div class="input-group">
                <span class="input-group-text text-muted"><i class="bi bi-key"></i></span>
                <input type="password" id="adminCode" class="form-control" placeholder="Given to you by the administrator" autocomplete="off">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold text-dark">Full Name *</label>
              <div class="input-group">
                <span class="input-group-text text-muted"><i class="bi bi-person"></i></span>
                <input type="text" id="fullName" class="form-control" placeholder="Alex Johnson" required>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold text-dark">Email *</label>
              <div class="input-group">
                <span class="input-group-text text-muted"><i class="bi bi-envelope"></i></span>
                <input type="email" id="email" class="form-control" placeholder="alex.johnson@university.edu" required>
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label small fw-semibold text-dark">Password *</label>
                <div class="input-group">
                  <span class="input-group-text text-muted"><i class="bi bi-lock"></i></span>
                  <input type="password" id="password" class="form-control" placeholder="Min 8 characters" required minlength="8">
                </div>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label small fw-semibold text-dark">Confirm Password *</label>
                <div class="input-group">
                  <span class="input-group-text text-muted"><i class="bi bi-lock-fill"></i></span>
                  <input type="password" id="confirmPassword" class="form-control" placeholder="Repeat password" required minlength="8">
                </div>
              </div>
            </div>

            <div class="mb-4 form-check">
              <input type="checkbox" class="form-check-input" id="termsCheck" required>
              <label class="form-check-label text-muted small" for="termsCheck">
                I agree to the <a href="#" class="text-decoration-none" style="color:#6366f1;">Terms of Service</a> and <a href="#" class="text-decoration-none" style="color:#6366f1;">Academic Honor Code</a>.
              </label>
            </div>

            <button type="submit" id="regBtn" class="btn btn-purple w-100 py-3 rounded-pill fw-semibold shadow-sm">
              Create Account <i class="bi bi-arrow-right ms-1"></i>
            </button>
          </form>

          <div class="text-center mt-4">
            <p class="text-muted small mb-0">Already have an account? <a href="login.php" class="text-decoration-none fw-semibold" style="color:#6366f1;">Login here</a></p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    var firebaseConfig = <?php echo FIREBASE_CONFIG_JSON; ?>;
    firebase.initializeApp(firebaseConfig);
    var auth = firebase.auth();
    var CSRF = <?php echo json_encode(csrf_token()); ?>;

    function post(url, data) {
      var body = new URLSearchParams(Object.assign({ csrf: CSRF }, data));
      return fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { return r.json(); });
    }
    function showMsg(type, text, html) {
      var box = document.getElementById('msgBox');
      box.className = 'alert alert-' + type + ' rounded-3 small py-2';
      if (html) { box.innerHTML = text; } else { box.textContent = text; }
      box.style.display = 'block';
    }
    function fbError(err) {
      var map = {
        'auth/email-already-in-use': 'This email already has an account. Go to Login (use "Resend verification email" there if you never verified it).',
        'auth/invalid-email': 'Please enter a valid email address.',
        'auth/weak-password': 'Password is too weak (minimum 8 characters here).',
        'auth/invalid-credential': 'Wrong email or password.',
        'auth/invalid-login-credentials': 'Wrong email or password.',
        'auth/wrong-password': 'Wrong email or password.',
        'auth/user-not-found': 'Wrong email or password.',
        'auth/too-many-requests': 'Too many attempts. Please wait a few minutes and try again.',
        'auth/network-request-failed': 'Network error. Check your internet connection.',
        'auth/operation-not-allowed': 'Email/Password sign-in is not enabled in your Firebase console.'
      };
      return map[err.code] || ('Error: ' + (err.message || err));
    }

    var roles = document.querySelectorAll('input[name="role"]');
    var box = document.getElementById('adminCodeBox');
    var code = document.getElementById('adminCode');
    function currentRole() { return document.querySelector('input[name="role"]:checked').value; }
    function syncRole() {
      var isAdmin = currentRole() === 'admin';
      box.style.display = isAdmin ? 'block' : 'none';
      code.required = isAdmin;
    }
    roles.forEach(function (r) { r.addEventListener('change', syncRole); });
    syncRole();

    var form = document.getElementById('registerForm');
    var btn = document.getElementById('regBtn');

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      document.getElementById('msgBox').style.display = 'none';
      var p = document.getElementById('password'), c = document.getElementById('confirmPassword');
      c.setCustomValidity(p.value !== c.value ? 'Passwords do not match' : '');
      if (!form.checkValidity()) { form.reportValidity(); return; }

      var fullName = document.getElementById('fullName').value.trim();
      var email = document.getElementById('email').value.trim();
      var role = currentRole();
      var adminCode = code.value.trim();
      btn.disabled = true;
      var fbUser = null;

      // 1) check the teacher invite code on the server BEFORE creating the account
      post('auth/register_precheck.php', { role: role, adminCode: adminCode })
        .then(function (pre) {
          if (!pre.ok) { throw { custom: pre.error }; }
          return auth.createUserWithEmailAndPassword(email, p.value);
        })
        .then(function (cred) {
          fbUser = cred.user;
          return fbUser.updateProfile({ displayName: fullName });
        })
        .then(function () { return fbUser.getIdToken(true); })
        // 2) save the person + role in MySQL
        .then(function (token) {
          return post('auth/register_action.php', { idToken: token, fullName: fullName, role: role, adminCode: adminCode });
        })
        .then(function (res) {
          if (!res.ok) {
            return fbUser.delete().catch(function () {}).then(function () { throw { custom: res.error }; });
          }
          // 3) Firebase sends the verification link
          return fbUser.sendEmailVerification();
        })
        .then(function () { return auth.signOut(); })
        .then(function () { window.location.href = 'login.php?verify=1'; })
        .catch(function (err) {
          showMsg('danger', err && err.custom ? err.custom : fbError(err));
          btn.disabled = false;
        });
    });
  </script>
</body>
</html>
