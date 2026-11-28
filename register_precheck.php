<?php
// auth/register_precheck.php - runs BEFORE the Firebase account is created.
// Only checks the teacher/admin invite code so we never create a Firebase account for a bad code.
require_once '../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 400);
}

$role = ($_POST['role'] ?? 'student') === 'admin' ? 'admin' : 'student';
if ($role === 'admin' && !hash_equals(ADMIN_SIGNUP_CODE, trim($_POST['adminCode'] ?? ''))) {
    json_out(['ok' => false, 'error' => 'Invalid teacher/admin invite code.']);
}
json_out(['ok' => true]);
