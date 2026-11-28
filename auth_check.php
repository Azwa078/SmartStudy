<?php
// includes/auth_check.php
// Include this at the top of every protected page. It sends visitors who are
// not logged in to the login page. For admin-only pages call require_role('admin').
require_once __DIR__ . '/helpers.php';

function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        flash_set('warning', 'Please log in to continue.');
        header('Location: login.php');
        exit();
    }
}

/** Only allow the given role; anyone else is sent to their own home page. */
function require_role(string $role): void
{
    require_login();
    if (($_SESSION['role'] ?? 'student') !== $role) {
        header('Location: ' . home_for_role($_SESSION['role'] ?? 'student'));
        exit();
    }
}

require_login();
