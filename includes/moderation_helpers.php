<?php
// includes/moderation_helpers.php
// Shared authorization, account-status enforcement, and audit-logging helpers
// for Student Management & Content Moderation.

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Fetches the live user record (role, account_status, permissions) from MySQL
 * so suspended/removed accounts or revoked permissions take effect immediately.
 */
function moderation_current_user(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $cached = null;
    static $cachedUid = null;
    $uid = (int)$_SESSION['user_id'];
    if ($cached !== null && $cachedUid === $uid) {
        return $cached;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT user_id, full_name, email, role,
                    COALESCE(account_status, "active") AS account_status,
                    status_reason,
                    COALESCE(can_manage_accounts, 0) AS can_manage_accounts
             FROM users
             WHERE user_id = ?
             LIMIT 1'
        );
        $stmt->execute([$uid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $cached = $row ?: null;
        $cachedUid = $uid;
        return $cached;
    } catch (PDOException $e) {
        // Fallback if moderation_update.sql has not been run yet
        try {
            $stmt = $pdo->prepare('SELECT user_id, full_name, email, role FROM users WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['account_status'] = 'active';
                $row['status_reason'] = null;
                $row['can_manage_accounts'] = 0;
            }
            $cached = $row ?: null;
            $cachedUid = $uid;
            return $cached;
        } catch (PDOException $e2) {
            return null;
        }
    }
}

/**
 * Terminates the current session and redirects to login if the user's account
 * is suspended or permanently removed. Call from auth_check.php and moderation pages.
 */
function enforce_active_account(PDO $pdo, bool $jsonResponse = false): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }

    $user = moderation_current_user($pdo);
    if (!$user) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Session invalid. Please log in again.']);
            exit();
        }
        header('Location: login.php');
        exit();
    }

    // Keep session role/name synchronized with DB
    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];

    $status = strtolower((string)($user['account_status'] ?? 'active'));
    if ($status !== 'active') {
        $reason = trim((string)($user['status_reason'] ?? ''));
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => $status === 'removed'
                    ? 'Your account has been permanently removed.'
                    : 'Your account is currently suspended.'
            ]);
            exit();
        }
        $query = 'blocked=' . urlencode($status);
        if ($reason !== '') {
            $query .= '&reason=' . urlencode(mb_substr($reason, 0, 200));
        }
        header('Location: login.php?' . $query);
        exit();
    }
}

/**
 * True when logged-in active user is an Administrator or Teacher.
 */
function is_staff(PDO $pdo): bool
{
    $user = moderation_current_user($pdo);
    if (!$user || ($user['account_status'] ?? 'active') !== 'active') {
        return false;
    }
    return in_array($user['role'] ?? '', ['admin', 'teacher'], true);
}

/**
 * True ONLY when logged-in active user is an Administrator (role === 'admin')
 * or a Teacher explicitly granted account-management authorization (can_manage_accounts === 1).
 */
function is_account_admin(PDO $pdo): bool
{
    $user = moderation_current_user($pdo);
    if (!$user || ($user['account_status'] ?? 'active') !== 'active') {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    if (($user['role'] ?? '') === 'teacher' && (int)($user['can_manage_accounts'] ?? 0) === 1) {
        return true;
    }
    return false;
}

/**
 * Enforces that the caller is an active Administrator or Teacher.
 * Students are blocked and redirected to dashboard.php.
 */
function require_staff(PDO $pdo, bool $jsonResponse = false): array
{
    enforce_active_account($pdo, $jsonResponse);
    $user = moderation_current_user($pdo);

    if (!$user || !in_array($user['role'] ?? '', ['admin', 'teacher'], true)) {
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Access denied. Staff authorization required.']);
            exit();
        }
        if (function_exists('flash_set')) {
            flash_set('error', 'Access denied. Only authorized teachers and administrators can open this page.');
        }
        header('Location: dashboard.php');
        exit();
    }
    return $user;
}

/**
 * Enforces administrator-only authorization (blocks students and non-authorized teachers).
 */
function require_account_admin(PDO $pdo, bool $jsonResponse = false): array
{
    $user = require_staff($pdo, $jsonResponse);
    if (!is_account_admin($pdo)) {
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Administrator authorization required for this action.']);
            exit();
        }
        if (function_exists('flash_set')) {
            flash_set('error', 'This action requires administrator authorization.');
        }
        header('Location: teacher_dashboard.php');
        exit();
    }
    return $user;
}

/**
 * Detects the primary key column name of `group_messages` (`message_id` or `id`).
 */
function group_message_pk(PDO $pdo): string
{
    static $pk = null;
    if ($pk !== null) {
        return $pk;
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM `group_messages`')->fetchAll(PDO::FETCH_COLUMN);
        $pk = in_array('message_id', $cols, true) ? 'message_id' : 'id';
    } catch (PDOException $e) {
        $pk = 'message_id';
    }
    return $pk;
}

/**
 * Writes an immutable audit record to `moderation_history`.
 */
function log_moderation_action(PDO $pdo, array $data): void
{
    $actor = moderation_current_user($pdo);
    $actorId = (int)($data['performed_by'] ?? ($actor['user_id'] ?? $_SESSION['user_id'] ?? 0));
    $actorName = (string)($data['performed_by_name'] ?? ($actor['full_name'] ?? $_SESSION['full_name'] ?? 'Staff'));
    $actorRole = (string)($data['performed_by_role'] ?? ($actor['role'] ?? $_SESSION['role'] ?? 'admin'));

    $stmt = $pdo->prepare(
        'INSERT INTO moderation_history
            (target_user_id, target_user_name, action_type, reason,
             performed_by, performed_by_name, performed_by_role,
             content_type, related_content_id, related_report_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        !empty($data['target_user_id']) ? (int)$data['target_user_id'] : null,
        isset($data['target_user_name']) ? mb_substr((string)$data['target_user_name'], 0, 150) : null,
        mb_substr((string)$data['action_type'], 0, 60),
        mb_substr(trim((string)$data['reason']), 0, 500),
        $actorId,
        mb_substr($actorName, 0, 150),
        mb_substr($actorRole, 0, 30),
        isset($data['content_type']) ? mb_substr((string)$data['content_type'], 0, 40) : null,
        !empty($data['related_content_id']) ? (int)$data['related_content_id'] : null,
        !empty($data['related_report_id']) ? (int)$data['related_report_id'] : null,
    ]);
}

function account_status_badge(string $status): string
{
    switch (strtolower($status)) {
        case 'active':
            return '<span class="badge bg-success-subtle text-success rounded-pill px-3 py-1 fw-semibold">Active</span>';
        case 'suspended':
            return '<span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3 py-1 fw-semibold">Suspended</span>';
        case 'removed':
            return '<span class="badge bg-danger-subtle text-danger rounded-pill px-3 py-1 fw-semibold">Removed</span>';
        default:
            return '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-3 py-1 fw-semibold">' . e(ucfirst($status)) . '</span>';
    }
}

function report_status_badge(string $status): string
{
    switch (strtolower($status)) {
        case 'pending':
            return '<span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3 py-1 fw-semibold">Pending Review</span>';
        case 'action_taken':
            return '<span class="badge bg-success-subtle text-success rounded-pill px-3 py-1 fw-semibold">Action Taken</span>';
        case 'dismissed':
            return '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-3 py-1 fw-semibold">Dismissed</span>';
        default:
            return '<span class="badge bg-light text-dark rounded-pill px-3 py-1 fw-semibold">' . e(ucfirst($status)) . '</span>';
    }
}

function moderation_action_label(string $actionType): array
{
    $map = [
        'activate_student'      => ['Student Activated', 'bg-success-subtle text-success'],
        'suspend_student'       => ['Student Suspended', 'bg-warning-subtle text-warning-emphasis'],
        'remove_student'        => ['Account Removed', 'bg-danger-subtle text-danger'],
        'remove_note'           => ['Note Removed', 'bg-danger-subtle text-danger'],
        'remove_group_message'  => ['Message Removed', 'bg-danger-subtle text-danger'],
        'dismiss_report'        => ['Report Dismissed', 'bg-secondary-subtle text-secondary'],
        'resolve_report'        => ['Report Resolved', 'bg-primary-subtle text-primary'],
    ];
    return $map[$actionType] ?? [ucwords(str_replace('_', ' ', $actionType)), 'bg-light text-dark'];
}

function pending_reports_count(PDO $pdo): int
{
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM content_reports WHERE status = 'pending'")->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}
