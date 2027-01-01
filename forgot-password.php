<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/password_reset.php';
require_once __DIR__ . '/includes/mailer.php';

$lang = currentLang();
redirectIfUserLoggedIn('profile.php');

$activeNav = 'login';
$pageMetaTitle = t('forgot_password_page_title');
$errorMessage = '';
$successMessage = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $emailValue = trim((string) ($_POST['email'] ?? ''));

    if (!verifyFrontendCsrfToken($csrfToken)) {
        $errorMessage = t('err_csrf');
    } elseif ($emailValue === '' || !filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = t('err_email_invalid');
    } elseif (isSessionResetRateLimited()) {
        $errorMessage = t('err_reset_rate_limited');
    } else {
        recordSessionResetAttempt();

        try {
            $pdo = getDBConnection();
            $resetData = createPasswordResetToken($pdo, $emailValue);

            if ($resetData !== null) {
                $resetUrl = buildPasswordResetUrl($resetData['token']);
                sendPasswordResetEmail(
                    $resetData['user']['email'],
                    $resetData['user']['name'],
                    $resetUrl,
                    $resetData['expires_minutes'],
                    $lang
                );
            }

            $successMessage = t('msg_forgot_password_sent');
            $emailValue = '';
        } catch (PDOException $e) {
            error_log('Forgot password database error: ' . $e->getMessage());
            $errorMessage = t('err_forgot_password_failed');
        }
    }
}

$csrfToken = getFrontendCsrfToken();
require __DIR__ . '/includes/header.php';
?>

    <main class="auth-section">
        <div class="container">
            <section class="auth-card" aria-labelledby="forgotPasswordTitle">
                <header class="auth-header">
                    <div class="auth-icon" aria-hidden="true">
                        <i class="fa-solid fa-key"></i>
                    </div>
                    <h1 id="forgotPasswordTitle" class="auth-title"><?php echo h(t('forgot_password_heading')); ?></h1>
                    <p class="auth-subtitle"><?php echo h(t('forgot_password_subtitle')); ?></p>
                </header>

                <?php if ($successMessage !== ''): ?>
                    <div class="alert-box alert-success" role="status">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <span><?php echo h($successMessage); ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert-box alert-error" role="alert">
                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        <span><?php echo h($errorMessage); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="forgot-password.php">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">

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

                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                        <span><?php echo h(t('send_reset_link_btn')); ?></span>
                    </button>
                </form>

                <div class="auth-footer-link">
                    <a href="login.php">
                        <i class="fa-solid fa-arrow-<?php echo isRtl() ? 'right' : 'left'; ?>" aria-hidden="true"></i>
                        <span><?php echo h(t('back_to_login')); ?></span>
                    </a>
                </div>
            </section>
        </div>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
