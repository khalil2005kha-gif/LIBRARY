<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/password_reset.php';

currentLang();
redirectIfUserLoggedIn('profile.php');

$activeNav = 'login';
$pageMetaTitle = t('reset_password_page_title');
$errorMessage = '';
$tokenError = '';
$tokenValid = false;

$token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));

try {
    $pdo = getDBConnection();
    $tokenData = $token !== '' ? validatePasswordResetToken($pdo, $token) : null;

    if ($tokenData === null) {
        $tokenError = t('err_reset_token_invalid');
    } else {
        $tokenValid = true;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValid) {
        $csrfToken = $_POST['csrf_token'] ?? '';
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (!verifyFrontendCsrfToken($csrfToken)) {
            $errorMessage = t('err_csrf');
        } elseif ($newPassword === '' || $confirmPassword === '') {
            $errorMessage = t('err_reset_passwords_required');
        } elseif (strlen($newPassword) < PASSWORD_RESET_MIN_PASSWORD_LEN) {
            $errorMessage = t('err_password_min');
        } elseif ($newPassword !== $confirmPassword) {
            $errorMessage = t('err_password_mismatch');
        } else {
            if (completePasswordReset($pdo, $token, $newPassword)) {
                setFrontendFlash('success', t('msg_reset_password_success'));
                header('Location: login.php');
                exit;
            }

            $tokenValid = false;
            $tokenError = t('err_reset_token_invalid');
        }
    }
} catch (PDOException $e) {
    error_log('Reset password page error: ' . $e->getMessage());
    $errorMessage = t('err_reset_password_failed');
}

$csrfToken = getFrontendCsrfToken();
require __DIR__ . '/includes/header.php';
?>

    <main class="auth-section">
        <div class="container">
            <section class="auth-card" aria-labelledby="resetPasswordTitle">
                <header class="auth-header">
                    <div class="auth-icon" aria-hidden="true">
                        <i class="fa-solid fa-lock-open"></i>
                    </div>
                    <h1 id="resetPasswordTitle" class="auth-title"><?php echo h(t('reset_password_heading')); ?></h1>
                    <p class="auth-subtitle"><?php echo h(t('reset_password_subtitle')); ?></p>
                </header>

                <?php if ($tokenError !== ''): ?>
                    <div class="alert-box alert-error" role="alert">
                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        <span><?php echo h($tokenError); ?></span>
                    </div>

                    <div class="auth-footer-link" style="border-top: none; margin-top: 8px; padding-top: 0;">
                        <a href="forgot-password.php" class="btn btn-primary btn-block" style="color: #FFFFFF; text-decoration: none;">
                            <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                            <span><?php echo h(t('request_new_reset_link')); ?></span>
                        </a>
                    </div>
                <?php else: ?>
                    <?php if ($errorMessage !== ''): ?>
                        <div class="alert-box alert-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?php echo h($errorMessage); ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="reset-password.php">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                        <input type="hidden" name="token" value="<?php echo h($token); ?>">

                        <div class="form-group">
                            <label for="new_password" class="form-label"><?php echo h(t('new_password_label')); ?></label>
                            <div class="input-wrapper">
                                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></span>
                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    class="form-control ltr has-toggle"
                                    placeholder="<?php echo h(t('password_placeholder_min')); ?>"
                                    minlength="<?php echo (int) PASSWORD_RESET_MIN_PASSWORD_LEN; ?>"
                                    autocomplete="new-password"
                                    required
                                >
                                <button type="button" class="toggle-password js-toggle-password" data-target="new_password" aria-label="<?php echo h(t('show_password_aria')); ?>">
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password" class="form-label"><?php echo h(t('confirm_password_label')); ?></label>
                            <div class="input-wrapper">
                                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    class="form-control ltr has-toggle"
                                    placeholder="<?php echo h(t('confirm_password_ph')); ?>"
                                    minlength="<?php echo (int) PASSWORD_RESET_MIN_PASSWORD_LEN; ?>"
                                    autocomplete="new-password"
                                    required
                                >
                                <button type="button" class="toggle-password js-toggle-password" data-target="confirm_password" aria-label="<?php echo h(t('show_password_aria')); ?>">
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fa-solid fa-check" aria-hidden="true"></i>
                            <span><?php echo h(t('update_password_btn')); ?></span>
                        </button>
                    </form>
                <?php endif; ?>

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
