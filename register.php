<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';

currentLang();
redirectIfUserLoggedIn('index.php');

$activeNav = 'register';
$pageMetaTitle = t('register_page_title');
$errorMessage = '';
$nameValue = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $nameValue = trim((string) ($_POST['name'] ?? ''));
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verifyFrontendCsrfToken($csrfToken)) {
        $errorMessage = t('err_csrf');
    } elseif ($nameValue === '' || mb_strlen($nameValue, 'UTF-8') < 2) {
        $errorMessage = t('err_name_short');
    } elseif ($emailValue === '' || !filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = t('err_email_invalid');
    } elseif (strlen($password) < 6) {
        $errorMessage = t('err_password_min');
    } elseif ($password !== $confirmPassword) {
        $errorMessage = t('err_password_mismatch');
    } else {
        try {
            $pdo = getDBConnection();
            $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(:email)');
            $checkStmt->execute([':email' => $emailValue]);

            if ((int) $checkStmt->fetchColumn() > 0) {
                $errorMessage = t('err_email_exists');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password) VALUES (:name, :email, :password)'
                );
                $stmt->execute([
                    ':name'     => $nameValue,
                    ':email'    => $emailValue,
                    ':password' => password_hash($password, PASSWORD_DEFAULT),
                ]);

                setFrontendFlash('success', t('msg_register_success'));
                header('Location: login.php');
                exit;
            }
        } catch (PDOException $e) {
            error_log('Reader register error: ' . $e->getMessage());
            $errorMessage = t('err_register_failed');
        }
    }
}

$csrfToken = getFrontendCsrfToken();
require __DIR__ . '/includes/header.php';
?>

    <main class="auth-section">
        <div class="container">
            <section class="auth-card" aria-labelledby="registerTitle">
                <header class="auth-header">
                    <div class="auth-icon" aria-hidden="true">
                        <i class="fa-solid fa-user-plus"></i>
                    </div>
                    <h1 id="registerTitle" class="auth-title"><?php echo h(t('register_heading')); ?></h1>
                    <p class="auth-subtitle"><?php echo h(t('register_subtitle')); ?></p>
                </header>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert-box alert-error" role="alert">
                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        <span><?php echo h($errorMessage); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">

                    <div class="form-group">
                        <label for="name" class="form-label"><?php echo h(t('full_name_label')); ?></label>
                        <div class="input-wrapper">
                            <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-user"></i></span>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                class="form-control"
                                placeholder="<?php echo h(t('full_name_placeholder')); ?>"
                                value="<?php echo h($nameValue); ?>"
                                minlength="2"
                                required
                            >
                        </div>
                    </div>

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
                                placeholder="<?php echo h(t('password_placeholder_min')); ?>"
                                minlength="6"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="toggle-password js-toggle-password" data-target="password" aria-label="<?php echo h(t('show_password_aria')); ?>">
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
                                minlength="6"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="toggle-password js-toggle-password" data-target="confirm_password" aria-label="<?php echo h(t('show_password_aria')); ?>">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fa-solid fa-user-check" aria-hidden="true"></i>
                        <span><?php echo h(t('register_submit')); ?></span>
                    </button>
                </form>

                <div class="auth-footer-link">
                    <?php echo h(t('already_have_account')); ?> <a href="login.php"><?php echo h(t('nav_login')); ?></a>
                </div>
            </section>
        </div>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
