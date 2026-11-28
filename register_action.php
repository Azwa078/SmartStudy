<?php
// auth/register_action.php - called after the Firebase account has been created.
// Saves the person in MySQL with their role. Called with fetch() from register.php.
require_once '../config/db.php';
require_once '../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 400);
}

$fb = firebase_lookup($_POST['idToken'] ?? '');
if (!$fb) {
    json_out(['ok' => false, 'error' => 'Could not verify your account with Firebase. Check the internet connection of the server (see logs/app_error.log).'], 401);
}

$fullName  = trim($_POST['fullName'] ?? '') ?: $fb['name'];
$role      = ($_POST['role'] ?? 'student') === 'admin' ? 'admin' : 'student';
$adminCode = trim($_POST['adminCode'] ?? '');

if ($fullName === '') {
    json_out(['ok' => false, 'error' => 'Full name is required.']);
}
if ($role === 'admin' && !hash_equals(ADMIN_SIGNUP_CODE, $adminCode)) {
    json_out(['ok' => false, 'error' => 'Invalid teacher/admin invite code.']);
}

try {
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ?');
    $stmt->execute([$fb['email']]);

    // An account already in MySQL keeps its current role (nobody can change a role by registering again).
    if (!$stmt->fetch()) {
        // Passwords live in Firebase now, so MySQL only stores an unusable random value.
        $dummy = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (full_name, email, password, student_id, department, role, email_verified)
                       VALUES (?, ?, ?, '', '', ?, 0)")
            ->execute([$fullName, $fb['email'], $dummy, $role]);
    }
    json_out(['ok' => true]);
} catch (PDOException $e) {
    app_log('register_action: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Database error. Did you run database_update.sql?'], 500);
}
