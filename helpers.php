<?php
// includes/helpers.php - shared helpers (sessions, flash messages, CSRF, Firebase token check)
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/../config/app_config.php';

/** Escape for HTML output */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Where each role lands after login (path relative to the project root) */
function home_for_role(string $role): string
{
    return $role === 'admin' ? 'teacher_dashboard.php' : 'dashboard.php';
}

/* ---------- flash messages ---------- */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/** Bootstrap alert for the current flash message (or empty string) */
function flash_html(): string
{
    $f = flash_get();
    if (!$f) {
        return '';
    }
    $cls = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'][$f['type']] ?? 'info';
    return '<div class="alert alert-' . $cls . ' rounded-3 small py-2" role="alert">' . e($f['message']) . '</div>';
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
}

/* ---------- JSON replies for the Firebase pages ---------- */
function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit();
}

function app_log(string $msg): void
{
    $dir = __DIR__ . '/../logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/app_error.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

/**
 * Ask Google whether a Firebase ID token is genuine.
 * Returns ['email' => ..., 'emailVerified' => bool, 'name' => ...] or null.
 */
function firebase_lookup(string $idToken): ?array
{
    if ($idToken === '') {
        return null;
    }
    $url     = 'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=' . urlencode(FIREBASE_API_KEY);
    $payload = json_encode(['idToken' => $idToken]);
    $body    = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => FIREBASE_VERIFY_SSL,
            CURLOPT_SSL_VERIFYHOST => FIREBASE_VERIFY_SSL ? 2 : 0,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            app_log('Firebase lookup (curl) failed: ' . curl_error($ch));
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $payload, 'timeout' => 15, 'ignore_errors' => true],
            'ssl'  => ['verify_peer' => FIREBASE_VERIFY_SSL, 'verify_peer_name' => FIREBASE_VERIFY_SSL],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            app_log('Firebase lookup (stream) failed.');
        }
    }

    if ($body === false) {
        return null;
    }
    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['users'][0]['email'])) {
        app_log('Firebase lookup rejected the token: ' . substr((string)$body, 0, 200));
        return null;
    }
    $u = $data['users'][0];
    return [
        'email'         => strtolower($u['email']),
        'emailVerified' => !empty($u['emailVerified']),
        'name'          => $u['displayName'] ?? '',
    ];
}
