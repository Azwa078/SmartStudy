<?php
// change_password.php - change the password through Firebase Authentication (no PHP passwords involved).
// Flow (Firebase's supported way): re-authenticate with the CURRENT password, then updatePassword().
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/page_shell.php';

$email = (string)($_SESSION['email'] ?? '');
shell_head('Change Password', 'profile');
?>
<script src="https://www.gstatic.com/firebasejs/9.22.0/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/9.22.0/firebase-auth-compat.js"></script>

<div class="mb-4">
  <h2 class="fw-bold text-dark mb-1">Change Password</h2>
  <p class="text-muted small mb-0">Your password is managed by Firebase Authentication. Confirm your current password first, then choose a new one.</p>
</div>

<div class="panel-card" style="max-width: 560px;">
  <div id="msgBox" class="alert rounded-3 small py-2" style="display:none;" role="alert"></div>
  <form id="pwForm" autocomplete="off">
    <div class="mb-3">
      <label class="form-label fw-semibold small">Account</label>
      <input type="text" class="form-control rounded-3 bg-light" value="<?php echo e($email); ?>" readonly>
    </div>
    <div class="mb-3">
      <label class="form-label fw-semibold small" for="currentPassword">Current password *</label>
      <input type="password" class="form-control rounded-3" id="currentPassword" required autocomplete="current-password">
    </div>
    <div class="mb-3">
      <label class="form-label fw-semibold small" for="newPassword">New password * (min. 8 characters)</label>
      <input type="password" class="form-control rounded-3" id="newPassword" minlength="8" required autocomplete="new-password">
    </div>
    <div class="mb-4">
      <label class="form-label fw-semibold small" for="confirmPassword">Confirm new password *</label>
      <input type="password" class="form-control rounded-3" id="confirmPassword" minlength="8" required autocomplete="new-password">
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <button type="submit" id="pwBtn" class="btn btn-brand rounded-pill px-4 fw-semibold">Update password</button>
      <a href="profile.php" class="btn btn-light border rounded-pill px-4 fw-semibold">Back to profile</a>
    </div>
    <p class="small text-muted mt-3 mb-0">Forgot your current password? <a href="#" id="resetLink" class="text-decoration-none fw-semibold" style="color: var(--primary-color);">Email me a reset link</a></p>
  </form>
</div>

<script>
  var firebaseConfig = <?php echo FIREBASE_CONFIG_JSON; ?>;
  firebase.initializeApp(firebaseConfig);
  var auth = firebase.auth();
  var ACCOUNT_EMAIL = <?php echo json_encode($email); ?>;

  function showMsg(type, text) {
    var box = document.getElementById('msgBox');
    box.className = 'alert alert-' + type + ' rounded-3 small py-2';
    box.textContent = text;
    box.style.display = 'block';
  }
  function fbError(err) {
    var map = {
      'auth/invalid-credential': 'Your current password is wrong.',
      'auth/invalid-login-credentials': 'Your current password is wrong.',
      'auth/wrong-password': 'Your current password is wrong.',
      'auth/user-not-found': 'This account was not found in Firebase.',
      'auth/weak-password': 'The new password is too weak. Use at least 8 characters.',
      'auth/requires-recent-login': 'For security, please confirm your current password again.',
      'auth/too-many-requests': 'Too many attempts. Please wait a few minutes and try again.',
      'auth/network-request-failed': 'Network error. Check your internet connection.'
    };
    return map[err.code] || ('Error: ' + (err.message || err));
  }

  document.getElementById('pwForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var current = document.getElementById('currentPassword').value;
    var next = document.getElementById('newPassword').value;
    var again = document.getElementById('confirmPassword').value;
    var btn = document.getElementById('pwBtn');
    document.getElementById('msgBox').style.display = 'none';

    if (next.length < 8) { showMsg('danger', 'The new password must be at least 8 characters.'); return; }
    if (next !== again) { showMsg('danger', 'The new passwords do not match.'); return; }
    if (next === current) { showMsg('danger', 'The new password must be different from the current one.'); return; }

    btn.disabled = true;
    // 1) sign in / re-authenticate with the current password (Firebase checks it)
    auth.signInWithEmailAndPassword(ACCOUNT_EMAIL, current)
      .then(function (cred) {
        var credential = firebase.auth.EmailAuthProvider.credential(ACCOUNT_EMAIL, current);
        return cred.user.reauthenticateWithCredential(credential).then(function () {
          // 2) update the password in Firebase
          return cred.user.updatePassword(next);
        });
      })
      .then(function () {
        document.getElementById('pwForm').reset();
        showMsg('success', 'Your password was changed. Use the new password the next time you log in.');
        return auth.signOut();   // the browser Firebase session is only needed for this change
      })
      .catch(function (err) { showMsg('danger', fbError(err)); auth.signOut().catch(function () {}); })
      .then(function () { btn.disabled = false; });
  });

  document.getElementById('resetLink').addEventListener('click', function (e) {
    e.preventDefault();
    auth.sendPasswordResetEmail(ACCOUNT_EMAIL)
      .then(function () { showMsg('success', 'A password reset email was sent to ' + ACCOUNT_EMAIL + '.'); })
      .catch(function (err) { showMsg('danger', fbError(err)); });
  });
</script>
<?php shell_foot();
