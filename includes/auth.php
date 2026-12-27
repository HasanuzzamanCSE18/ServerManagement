<?php

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    // Cookie hardening: JS can't read the session cookie (httponly), it's
    // never sent on a cross-site request (samesite=Lax, enough for this
    // app since it has no cross-site flows to allow), only sent over
    // HTTPS once the site is actually served over HTTPS (secure — forcing
    // it unconditionally would break login on today's plain-HTTP/localhost
    // setup, since the browser would then silently refuse to send the
    // cookie at all), and a client can't invent its own session id
    // (use_strict_mode).
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_SECONDS', 300);

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? 'admin') === 'admin';
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="bn"><body style="font-family:sans-serif;padding:2rem;">'
            . '<p>এই পেজ দেখার অনুমতি আপনার নেই।</p>'
            . '<p><a href="index.php">ড্যাশবোর্ডে ফিরে যান</a></p></body></html>';
        exit;
    }
}

function login_client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * How many failed attempts against this username or from this IP in the
 * last LOGIN_LOCKOUT_SECONDS. Kept in the database (not the session) so a
 * script can't reset its own lockout by simply dropping the session cookie.
 */
function recent_failed_login_count(string $username, string $ip): int
{
    $stmt = get_db()->prepare(
        'SELECT COUNT(*) AS c FROM login_attempts
         WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . LOGIN_LOCKOUT_SECONDS . ' SECOND)
               AND (username = ? OR ip_address = ?)'
    );
    $stmt->execute([$username, $ip]);
    return (int) $stmt->fetch()['c'];
}

function login_locked_seconds_left(string $username): int
{
    $ip = login_client_ip();
    if (recent_failed_login_count($username, $ip) < LOGIN_MAX_ATTEMPTS) {
        return 0;
    }

    $stmt = get_db()->prepare(
        'SELECT MAX(created_at) AS last_at FROM login_attempts
         WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . LOGIN_LOCKOUT_SECONDS . ' SECOND)
               AND (username = ? OR ip_address = ?)'
    );
    $stmt->execute([$username, $ip]);
    $lastAt = $stmt->fetch()['last_at'];
    if (!$lastAt) {
        return 0;
    }

    return max(0, LOGIN_LOCKOUT_SECONDS - (time() - strtotime($lastAt)));
}

function attempt_login(string $username, string $password): bool
{
    // Opportunistic cleanup — no cron needed for a table this small.
    get_db()->exec('DELETE FROM login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');

    $ip = login_client_ip();
    if (login_locked_seconds_left($username) > 0) {
        return false;
    }

    $stmt = get_db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user'] = ['id' => $user['id'], 'username' => $user['username'], 'role' => $user['role']];
        get_db()->prepare('DELETE FROM login_attempts WHERE username = ? OR ip_address = ?')->execute([$username, $ip]);
        session_regenerate_id(true);
        return true;
    }

    get_db()->prepare('INSERT INTO login_attempts (username, ip_address) VALUES (?, ?)')->execute([$username, $ip]);

    return false;
}

function logout_user(): void
{
    $_SESSION = [];
    session_destroy();
}

/**
 * Per-session CSRF token, generated once and reused for every form on
 * this login session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Hidden <input> carrying the CSRF token — echo this inside every
 * method="post" form so verify_csrf() can check it on submit.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

/**
 * Call at the top of every POST handler (before touching $_POST data) to
 * reject requests that didn't carry this session's own CSRF token —
 * e.g. a form submitted from another site on the admin's behalf.
 */
function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="bn"><body style="font-family:sans-serif;padding:2rem;">'
            . '<p>সিকিউরিটি যাচাই ব্যর্থ হয়েছে (CSRF টোকেন মেলেনি)। আগের পেজে ফিরে গিয়ে আবার চেষ্টা করুন।</p>'
            . '<p><a href="javascript:history.back()">ফিরে যান</a></p></body></html>';
        exit;
    }
}
