<?php
// student_action.php - Administrator-only student account activation, suspension, and safe permanent removal
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/moderation_helpers.php';

function student_action_redirect(string $type, string $message, string $q = '', string $status = 'all'): void
{
    if (function_exists('flash_set')) {
        flash_set($type, $message);
    }
    $params = [];
    if ($q !== '') {
        $params['q'] = $q;
    }
    if (in_array($status, ['active', 'suspended', 'removed'], true)) {
        $params['status'] = $status;
    }
    $url = 'manage_students.php' . ($params ? ('?' . http_build_query($params)) : '');
    header('Location: ' . $url);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage_students.php');
    exit();
}

// Enforce administrator-only authorization on the server
$admin = require_account_admin($pdo);

$returnQ = trim($_POST['return_q'] ?? '');
$returnStatus = trim($_POST['return_status'] ?? 'all');

if (!function_exists('csrf_valid') || !csrf_valid()) {
    student_action_redirect('error', 'Your session expired. Please try again.', $returnQ, $returnStatus);
}

$studentId = (int)($_POST['student_id'] ?? 0);
$action    = trim($_POST['action'] ?? '');
$reason    = trim($_POST['reason'] ?? '');
$confirmed = ($_POST['confirm_action'] ?? '') === '1';

if ($studentId <= 0 || !in_array($action, ['activate', 'suspend', 'remove'], true)) {
    student_action_redirect('error', 'Invalid student account action requested.', $returnQ, $returnStatus);
}

if ($studentId === (int)$admin['user_id']) {
    student_action_redirect('error', 'You cannot modify your own account from student management.', $returnQ, $returnStatus);
}

if (!$confirmed) {
    student_action_redirect('error', 'Confirmation is required before performing sensitive account actions.', $returnQ, $returnStatus);
}

if (in_array($action, ['suspend', 'remove'], true) && $reason === '') {
    student_action_redirect('error', 'A reason is required whenever suspending or removing a student account.', $returnQ, $returnStatus);
}

if (mb_strlen($reason) > 500) {
    student_action_redirect('error', 'Reason must be 500 characters or fewer.', $returnQ, $returnStatus);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT user_id, full_name, email, role, COALESCE(account_status, 'active') AS account_status
         FROM users
         WHERE user_id = ?
         FOR UPDATE"
    );
    $stmt->execute([$studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student || ($student['role'] ?? '') !== 'student') {
        $pdo->rollBack();
        student_action_redirect('error', 'Student account not found.', $returnQ, $returnStatus);
    }

    $currentStatus = strtolower((string)$student['account_status']);

    if ($action === 'activate') {
        if ($currentStatus === 'removed') {
            $pdo->rollBack();
            student_action_redirect('error', 'Permanently removed accounts cannot be reactivated.', $returnQ, $returnStatus);
        }
        if ($currentStatus === 'active') {
            $pdo->rollBack();
            student_action_redirect('warning', 'This student account is already active.', $returnQ, $returnStatus);
        }
        $auditReason = $reason !== '' ? $reason : 'Account reactivated by administrator.';
        $pdo->prepare(
            "UPDATE users
             SET account_status = 'active', status_reason = ?, status_updated_at = NOW(), status_updated_by = ?
             WHERE user_id = ?"
        )->execute([$auditReason, (int)$admin['user_id'], $studentId]);

        log_moderation_action($pdo, [
            'target_user_id'   => $studentId,
            'target_user_name' => $student['full_name'],
            'action_type'      => 'activate_student',
            'reason'           => $auditReason,
        ]);

        $pdo->commit();
        student_action_redirect('success', $student['full_name'] . '\'s account has been activated.', $returnQ, $returnStatus);
    }

    if ($action === 'suspend') {
        if ($currentStatus === 'removed') {
            $pdo->rollBack();
            student_action_redirect('error', 'This account has already been permanently removed.', $returnQ, $returnStatus);
        }
        if ($currentStatus === 'suspended') {
            $pdo->rollBack();
            student_action_redirect('warning', 'This student account is already suspended.', $returnQ, $returnStatus);
        }
        $pdo->prepare(
            "UPDATE users
             SET account_status = 'suspended', status_reason = ?, status_updated_at = NOW(), status_updated_by = ?
             WHERE user_id = ?"
        )->execute([$reason, (int)$admin['user_id'], $studentId]);

        log_moderation_action($pdo, [
            'target_user_id'   => $studentId,
            'target_user_name' => $student['full_name'],
            'action_type'      => 'suspend_student',
            'reason'           => $reason,
        ]);

        $pdo->commit();
        student_action_redirect('success', $student['full_name'] . '\'s account has been suspended. Academic records and uploaded content remain preserved.', $returnQ, $returnStatus);
    }

    if ($action === 'remove') {
        if ($currentStatus === 'removed') {
            $pdo->rollBack();
            student_action_redirect('warning', 'This student account is already permanently removed.', $returnQ, $returnStatus);
        }

        // Safe account-removal policy:
        // Disable the user row rather than DELETE FROM users, so quiz_results, notes,
        // shared group_messages, and moderation_history are preserved intact.
        $pdo->prepare(
            "UPDATE users
             SET account_status = 'removed', status_reason = ?, status_updated_at = NOW(), status_updated_by = ?
             WHERE user_id = ?"
        )->execute([$reason, (int)$admin['user_id'], $studentId]);

        // Remove active group memberships without touching shared group discussions or other students' records
        $pdo->prepare('DELETE FROM group_members WHERE user_id = ?')->execute([$studentId]);

        log_moderation_action($pdo, [
            'target_user_id'   => $studentId,
            'target_user_name' => $student['full_name'],
            'action_type'      => 'remove_student',
            'reason'           => $reason,
        ]);

        $pdo->commit();
        student_action_redirect('success', $student['full_name'] . '\'s account has been permanently disabled. Academic records, shared discussions, and moderation history have been preserved.', $returnQ, $returnStatus);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (function_exists('app_log')) {
        app_log('student_action: ' . $e->getMessage());
    }
    student_action_redirect('error', 'Database error while updating student account. Did you run moderation_update.sql?', $returnQ, $returnStatus);
}
