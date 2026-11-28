<?php
require_once 'includes/helpers.php';
// already logged in? go straight to the right dashboard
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
  <title>Login – SmartStudy</title>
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
      <div class="col-md-8 col-lg-6">
        <div class="card card-custom bg-white p-4 p-md-5">
          <div class="mb-4">
            <span class="small fw-bold text-uppercase" style="color:#6366f1;"><i class="bi bi-shield-lock me-1"></i> Portal Access</span>
            <h2 class="fw-bold text-dark mt-1">Welcome Back</h2>
            <p class="text-muted small">Sign in to access your SmartStudy portal. You will be sent to the student or teacher dashboard automatically.</p>
          </div>

          <?php echo flash_html(); ?>
          <?php if (isset($_GET['verify'])): ?>
            <div class="alert alert-success rounded-3 small py-2">Account created! We sent a verification link to your email. Open it (check spam too), then log in here.</div>
          <?php endif; ?>
          <div id="msgBox" style="display:none;"></div>

          <form id="loginForm">
            <div class="mb-3">
              <label class="form-label small fw-semibold text-dark">Email *</label>
              <div class="input-group">
                <span class="input-group-text text-muted"><i class="bi bi-envelope"></i></span>
                <input type="email" id="email" class="form-control" placeholder="alex.johnson@university.edu" required autofocus>
              </div>
            </div>
            <div class="mb-3">
              <div class="d-flex justify-content-between align-items-center">
                <label class="form-label small fw-semibold text-dark mb-0">Password *</label>
                <a href="#" id="forgotPasswordLink" class="text-decoration-none small" style="color:#6366f1;">Forgot password?</a>
              </div>
              <div class="input-group mt-1">
                <span class="input-group-text text-muted"><i class="bi bi-lock"></i></span>
                <input type="password" id="password" class="form-control" placeholder="••••••••" required>
              </div>
            </div>
            <button type="submit" id="loginBtn" class="btn btn-purple w-100 py-3 rounded-pill fw-semibold shadow-sm mt-3">
              Sign In <i class="bi bi-arrow-right ms-1"></i>
            </button>
          </form>

          <div class="text-center mt-4">
            <p class="text-muted small mb-0">Don't have an account? <a href="register.php" class="text-decoration-none fw-semibold" style="color:#6366f1;">Create one here</a></p>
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

    var form = document.getElementById('loginForm');
    var btn = document.getElementById('loginBtn');

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      document.getElementById('msgBox').style.display = 'none';
      var email = document.getElementById('email').value.trim();
      var password = document.getElementById('password').value;
      btn.disabled = true;

      auth.signInWithEmailAndPassword(email, password)
        .then(function (cred) { return cred.user.reload().then(function () { return auth.currentUser; }); })
        .then(function (user) {
          if (!user.emailVerified) {
            showMsg('warning', 'Your email is not verified yet. Open the link we emailed you (check spam). <a href="#" id="resendLink">Resend verification email</a>', true);
            document.getElementById('resendLink').addEventListener('click', function (ev) {
              ev.preventDefault();
              user.sendEmailVerification()
                .then(function () { showMsg('success', 'Verification email sent again. Open the link, then log in.'); return auth.signOut(); })
                .catch(function (err) { showMsg('danger', fbError(err)); });
            });
            btn.disabled = false;
            return null;
          }
          return user.getIdToken(true).then(function (token) {
            return post('auth/firebase_login.php', { idToken: token });
          }).then(function (res) {
            return auth.signOut().then(function () {
              if (res.ok) { window.location.href = res.redirect; }
              else { showMsg('danger', res.error || 'Login failed.'); btn.disabled = false; }
            });
          });
        })
        .catch(function (err) { showMsg('danger', fbError(err)); btn.disabled = false; });
    });

    document.getElementById('forgotPasswordLink').addEventListener('click', function (e) {
      e.preventDefault();
      var email = document.getElementById('email').value.trim();
      if (!email) { showMsg('warning', "Type your email in the email field first, then click 'Forgot password?'."); return; }
      auth.sendPasswordResetEmail(email)
        .then(function () { showMsg('success', 'Password reset email sent to ' + email + '.'); })
        .catch(function (err) { showMsg('danger', fbError(err)); });
    });
  </script>
</body>
</html>
