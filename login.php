<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';

currentLang();

function resolveSafeRedirect(string $rawRedirect, string $default = 'profile.php'): string
{
    $rawRedirect = trim($rawRedirect);
    if ($rawRedirect === '' || preg_match('/[\r\n]/', $rawRedirect)) {
        return $default;
    }
    if (preg_match('#^(?:https?:)?//#i', $rawRedirect) || str_starts_with($rawRedirect, '\\')) {
        return $default;
    }
    if (!preg_match('/^[a-zA-Z0-9_\-\/\.]+(?:\?[a-zA-Z0-9_\-=&%+\.]*)?(?:#[a-zA-Z0-9_\-]*)?$/', $rawRedirect)) {
        return $default;
    }
    return $rawRedirect;
}

$redirectTarget = resolveSafeRedirect((string) ($_POST['redirect'] ?? $_GET['redirect'] ?? ''));
redirectIfUserLoggedIn($redirectTarget);

$activeNav = 'login';
$pageMetaTitle = t('login_page_title');
$errorMessage = '';
$emailValue = '';
$flash = getFrontendFlash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyFrontendCsrfToken($csrfToken)) {
        $errorMessage = t('err_csrf');
    } elseif ($emailValue === '' || !filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = t('err_email_invalid');
    } elseif ($password === '') {
        $errorMessage = t('err_password_required');
    } else {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare('SELECT id, name, email, password FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $emailValue]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                loginUserSession($user);
                header('Location: ' . $redirectTarget);
                exit;
            }

            $errorMessage = t('err_invalid_credentials');
        } catch (PDOException $e) {
            error_log('Reader login error: ' . $e->getMessage());
            $errorMessage = t('err_login_failed');
        }
    }
}

$csrfToken = getFrontendCsrfToken();
require __DIR__ . '/includes/header.php';
?>

    <main class="auth-section">
        <div class="container">
            <section class="auth-card" aria-labelledby="loginTitle">
                <header class="auth-header">
                    <div class="auth-icon" aria-hidden="true">
                        <i class="fa-solid fa-right-to-bracket"></i>
                    </div>
                    <h1 id="loginTitle" class="auth-title"><?php echo h(t('login_heading')); ?></h1>
                    <p class="auth-subtitle"><?php echo h(t('login_subtitle')); ?></p>
                </header>

                <?php if ($flash !== null): ?>
                    <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="status">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <span><?php echo h($flash['message']); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert-box alert-error" role="alert">
                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        <span><?php echo h($errorMessage); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                    <input type="hidden" name="redirect" value="<?php echo h($redirectTarget); ?>">

                    <div class="form-group">
                        <label for="email" class="form-label"><?php echo h(t('email_label')); ?></label>
                        <div class="input-wrapper">
                            <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-envelope"></i></span>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                class="form-control ltr"
                                placeholder="reader@example.com"
                                value="<?php echo h($emailValue); ?>"
                                autocomplete="email"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label"><?php echo h(t('password_label')); ?></label>
                        <div class="input-wrapper">
                            <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></span>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control ltr has-toggle"
                                placeholder="••••••••"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="toggle-password js-toggle-password" data-target="password" aria-label="<?php echo h(t('show_password_aria')); ?>">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="form-helper-row">
                            <a href="forgot-password.php" class="forgot-password-link"><?php echo h(t('forgot_password_link')); ?></a>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                        <span><?php echo h(t('login_submit')); ?></span>
                    </button>
                </form>

                <div class="auth-footer-link">
                    <?php echo h(t('no_account_yet')); ?> <a href="register.php"><?php echo h(t('nav_register')); ?></a>
                </div>
            </section>
        </div>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
