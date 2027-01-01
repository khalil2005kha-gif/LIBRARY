<?php

declare(strict_types=1);

function initFrontendSession(): void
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

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function isUserLoggedIn(): bool
{
    initFrontendSession();
    return !empty($_SESSION['user_id']) && is_numeric($_SESSION['user_id']);
}

function getFrontendCsrfToken(): string
{
    initFrontendSession();
    if (empty($_SESSION['frontend_csrf_token']) || !is_string($_SESSION['frontend_csrf_token'])) {
        $_SESSION['frontend_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['frontend_csrf_token'];
}

function verifyFrontendCsrfToken(?string $token): bool
{
    initFrontendSession();
    if (empty($token) || empty($_SESSION['frontend_csrf_token']) || !is_string($_SESSION['frontend_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['frontend_csrf_token'], $token);
}

function frontendCoverSrc(?string $cover): string
{
    if (empty($cover)) {
        return '';
    }
    if (preg_match('#^https?://#i', $cover)) {
        return $cover;
    }
    return ltrim($cover, '/');
}

function truncateText(?string $text, int $maxLength = 110): string
{
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }
    if (mb_strlen($text, 'UTF-8') <= $maxLength) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $maxLength, 'UTF-8')) . '...';
}

function redirectIfUserLoggedIn(string $target = 'index.php'): void
{
    if (isUserLoggedIn()) {
        header('Location: ' . $target);
        exit;
    }
}

function loginUserSession(array $user): void
{
    initFrontendSession();
    session_regenerate_id(true);

    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = (string) $user['name'];
    $_SESSION['user_email'] = (string) $user['email'];
    $_SESSION['frontend_csrf_token'] = bin2hex(random_bytes(32));
}

function logoutUserSession(): void
{
    initFrontendSession();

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

function setFrontendFlash(string $type, string $message): void
{
    initFrontendSession();
    $_SESSION['frontend_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function getFrontendFlash(): ?array
{
    initFrontendSession();
    if (empty($_SESSION['frontend_flash']) || !is_array($_SESSION['frontend_flash'])) {
        return null;
    }
    $flash = $_SESSION['frontend_flash'];
    unset($_SESSION['frontend_flash']);
    return $flash;
}

function currentLang(): string
{
    initFrontendSession();

    if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
    }

    if (empty($_SESSION['lang']) || !in_array($_SESSION['lang'], ['ar', 'en'], true)) {
        $_SESSION['lang'] = 'ar';
    }

    return $_SESSION['lang'];
}

function isRtl(): bool
{
    return currentLang() === 'ar';
}

function t(string $key): string
{
    static $dictionaries = [];
    $lang = currentLang();

    if (!isset($dictionaries[$lang])) {
        $file = __DIR__ . '/../languages/' . $lang . '.php';
        $dictionaries[$lang] = is_file($file) ? (array) require $file : [];
    }

    return (string) ($dictionaries[$lang][$key] ?? $key);
}

function getLangSwitchUrl(): string
{
    $targetLang = currentLang() === 'ar' ? 'en' : 'ar';
    $params = $_GET;
    $params['lang'] = $targetLang;
    $script = basename((string) ($_SERVER['PHP_SELF'] ?? 'index.php'));
    return $script . '?' . http_build_query($params);
}

function requireUserAuth(): void
{
    if (!isUserLoggedIn()) {
        setFrontendFlash('error', t('err_profile_login'));
        header('Location: login.php');
        exit;
    }
}
