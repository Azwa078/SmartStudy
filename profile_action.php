<?php
// profile_action.php - saves the logged-in user's own profile (name, student id, department, picture)
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';

function back(string $type, string $msg, bool $edit = false): void
{
    flash_set($type, $msg);
    header('Location: profile.php' . ($edit ? '?edit=1' : ''));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: profile.php');
    exit();
}
if (!csrf_valid()) {
    back('error', 'Your session expired. Please try again.');
}

// The user id ALWAYS comes from the session, never from the form, so nobody can edit another profile.
$me = (int)$_SESSION['user_id'];

$fullName   = trim($_POST['full_name'] ?? '');
$studentId  = trim($_POST['student_id'] ?? '');
$department = trim($_POST['department'] ?? '');

if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
    back('error', 'Full name must be between 2 and 100 characters.', true);
}
if (mb_strlen($studentId) > 50 || ($studentId !== '' && !preg_match('/^[A-Za-z0-9\-_\/ ]+$/', $studentId))) {
    back('error', 'Student ID may contain only letters, numbers, spaces, - _ / (max 50 characters).', true);
}
if (mb_strlen($department) > 50) {
    back('error', 'Department can be at most 50 characters.', true);
}

try {
    $cur = $pdo->prepare('SELECT profile_image FROM users WHERE user_id = ?');
    $cur->execute([$me]);
    $oldImage = $cur->fetchColumn();
    $newImage = $oldImage ?: null;

    // ---- optional profile picture ----
    $file = $_FILES['profile_image'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            back('error', 'The picture could not be uploaded (error code ' . (int)$file['error'] . ').', true);
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            back('error', 'The picture is too large. Maximum size is 2 MB.', true);
        }
        $info = @getimagesize($file['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) {
            back('error', 'Please choose a real JPG, PNG, GIF or WEBP image.', true);
        }
        $dir = __DIR__ . '/assets/avatars';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            back('error', 'Could not store the picture on the server.', true);
        }
        $name = 'u' . $me . '_' . bin2hex(random_bytes(8)) . '.' . $types[$info[2]];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            back('error', 'Could not store the picture on the server.', true);
        }
        $newImage = 'assets/avatars/' . $name;
    } elseif (!empty($_POST['remove_image'])) {
        $newImage = null;
    }

    $pdo->prepare('UPDATE users SET full_name = ?, student_id = ?, department = ?, profile_image = ? WHERE user_id = ?')
        ->execute([$fullName, $studentId, $department, $newImage, $me]);

    // delete the replaced picture (only files inside assets/avatars)
    if ($oldImage && $oldImage !== $newImage && preg_match('#^assets/avatars/[A-Za-z0-9_.-]+$#', $oldImage)) {
        @unlink(__DIR__ . '/' . $oldImage);
    }

    $_SESSION['full_name']     = $fullName;
    $_SESSION['profile_image'] = $newImage;
    back('success', 'Your profile has been updated.');
} catch (PDOException $e) {
    app_log('profile_action: ' . $e->getMessage());
    back('error', 'Database error while saving your profile (details in logs/app_error.log).', true);
}
