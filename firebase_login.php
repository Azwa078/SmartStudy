<?php
// auth/firebase_login.php - turns a verified Firebase login into a PHP session.
// The role (student / admin) always comes from MySQL, never from the browser.
require_once '../config/db.php';
require_once '../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 400);
}

$fb = firebase_lookup($_POST['idToken'] ?? '');
if (!$fb) {
    json_out(['ok' => false, 'error' => 'Could not verify your login with Firebase. Check the internet connection of the server (see logs/app_error.log).'], 401);
}
if (!$fb['emailVerified']) {
    json_out(['ok' => false, 'error' => 'Please verify your email first (check your inbox and spam folder).'], 403);
}

try {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$fb['email']]);
    $user = $stmt->fetch();

    if (!$user) {
        // Registered in Firebase earlier but missing in MySQL: create a normal STUDENT row.
        $name  = $fb['name'] !== '' ? $fb['name'] : explode('@', $fb['email'])[0];
        $dummy = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (full_name, email, password, student_id, department, role, email_verified)
                       VALUES (?, ?, ?, '', '', 'student', 1)")
            ->execute([$name, $fb['email'], $dummy]);
        $stmt->execute([$fb['email']]);
        $user = $stmt->fetch();
    } elseif ((int)$user['email_verified'] !== 1) {
        $pdo->prepare('UPDATE users SET email_verified = 1 WHERE user_id = ?')->execute([$user['user_id']]);
    }

    session_regenerate_id(true);
    $_SESSION['user_id']   = (int)$user['user_id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email']     = $user['email'];
    $_SESSION['role']      = $user['role'];
    $_SESSION['profile_image'] = $user['profile_image'] ?? null;
    csrf_token(); // fresh token for the new session

    // admin -> teacher dashboard, student -> student dashboard
    json_out(['ok' => true, 'redirect' => home_for_role($user['role'])]);
} catch (PDOException $e) {
    app_log('firebase_login: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Database error. Did you run database_update.sql?'], 500);
}
