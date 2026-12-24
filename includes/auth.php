<?php

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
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

function attempt_login(string $username, string $password): bool
{
    $attempts = $_SESSION['login_attempts'] ?? 0;
    $lockedUntil = $_SESSION['login_locked_until'] ?? 0;

    if ($lockedUntil > time()) {
        return false;
    }

    $stmt = get_db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user'] = ['id' => $user['id'], 'username' => $user['username'], 'role' => $user['role']];
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
        session_regenerate_id(true);
        return true;
    }

    $attempts++;
    $_SESSION['login_attempts'] = $attempts;
    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $_SESSION['login_locked_until'] = time() + LOGIN_LOCKOUT_SECONDS;
    }

    return false;
}

function login_locked_seconds_left(): int
{
    $lockedUntil = $_SESSION['login_locked_until'] ?? 0;
    return max(0, $lockedUntil - time());
}

function logout_user(): void
{
    $_SESSION = [];
    session_destroy();
}
