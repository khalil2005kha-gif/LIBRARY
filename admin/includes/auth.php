<?php

declare(strict_types=1);

const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_LOCKOUT_SECONDS = 300;

function initSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function generateCsrfToken(): string
{
    initSecureSession();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    initSecureSession();

    if (empty($token) || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

function isLoginRateLimited(?int &$remainingSeconds = null): bool
{
    initSecureSession();

    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'locked_until' => 0];
    $lockedUntil = (int) ($attempts['locked_until'] ?? 0);

    if ($lockedUntil > time()) {
        $remainingSeconds = $lockedUntil - time();
        return true;
    }

    if ($lockedUntil > 0 && $lockedUntil <= time()) {
        $_SESSION['login_attempts'] = ['count' => 0, 'locked_until' => 0];
    }

    $remainingSeconds = 0;
    return false;
}

function recordFailedLoginAttempt(): void
{
    initSecureSession();

    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'locked_until' => 0];
    $count = (int) ($attempts['count'] ?? 0) + 1;
    $lockedUntil = 0;

    if ($count >= MAX_LOGIN_ATTEMPTS) {
        $lockedUntil = time() + LOGIN_LOCKOUT_SECONDS;
    }

    $_SESSION['login_attempts'] = [
        'count'        => $count,
        'locked_until' => $lockedUntil,
    ];
}

function resetLoginAttempts(): void
{
    initSecureSession();
    unset($_SESSION['login_attempts']);
}

function isAdminLoggedIn(): bool
{
    initSecureSession();
    return !empty($_SESSION['admin_id']) && is_numeric($_SESSION['admin_id']);
}

function requireAdminAuth(): void
{
    if (!isAdminLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function redirectIfAuthenticated(): void
{
    if (isAdminLoggedIn()) {
        header('Location: dashboard.php');
        exit;
    }
}

function loginAdminSession(array $admin): void
{
    initSecureSession();
    session_regenerate_id(true);

    $_SESSION['admin_id']     = (int) $admin['id'];
    $_SESSION['admin_name']   = (string) $admin['name'];
    $_SESSION['admin_email']  = (string) $admin['email'];
    $_SESSION['logged_in_at'] = time();

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    resetLoginAttempts();
}

function logoutAdminSession(): void
{
    initSecureSession();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

function setFlashMessage(string $type, string $message): void
{
    initSecureSession();
    $_SESSION['flash_message'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function getFlashMessage(): ?array
{
    initSecureSession();
    if (empty($_SESSION['flash_message']) || !is_array($_SESSION['flash_message'])) {
        return null;
    }

    $flash = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $flash;
}
