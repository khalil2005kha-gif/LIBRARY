<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';

redirectIfAuthenticated();

$errorMessage = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        $errorMessage = 'انتهت صلاحية الجلسة أو الطلب غير صالح. يرجى تحديث الصفحة والمحاولة مجدداً.';
    } elseif (isLoginRateLimited($remainingSeconds)) {
        $minutes = (int) ceil($remainingSeconds / 60);
        $errorMessage = "تم تجاوز الحد المسموح من محاولات الدخول. يرجى المحاولة بعد {$minutes} دقيقة.";
    } elseif ($emailValue === '' || !filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'يرجى إدخال بريد إلكتروني صحيح.';
    } elseif ($password === '') {
        $errorMessage = 'يرجى إدخال كلمة المرور.';
    } else {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare('SELECT id, name, email, password FROM admins WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $emailValue]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password'])) {
                loginAdminSession($admin);
                header('Location: dashboard.php');
                exit;
            }

            recordFailedLoginAttempt();
            $errorMessage = 'البريد الإلكتروني أو كلمة المرور غير صحيحة.';
        } catch (PDOException $e) {
            error_log('Login query error: ' . $e->getMessage());
            $errorMessage = 'حدث خطأ أثناء التحقق من البيانات. يرجى المحاولة لاحقاً.';
        }
    }
}

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول | KHALIL LIBRARY</title>
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/login.css">
</head>
<body>
    <main class="login-wrapper">
        <section class="login-card" aria-labelledby="loginTitle">
            <header class="brand-header">
                <div class="brand-icon" aria-hidden="true">
                    <img src="../assets/images/logo.svg" alt="" style="width:100%;height:100%;border-radius:inherit;display:block;">
                </div>
                <h1 id="loginTitle" class="brand-title">KHALIL LIBRARY</h1>
                <p class="brand-subtitle">تسجيل دخول لوحة تحكم الإدارة</p>
            </header>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <span><?php echo e($errorMessage); ?></span>
                </div>
            <?php endif; ?>

            <form id="loginForm" method="POST" action="login.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                <div class="form-group">
                    <label for="email" class="form-label">البريد الإلكتروني</label>
                    <div class="input-wrapper">
                        <span class="input-icon" aria-hidden="true">
                            <i class="fa-solid fa-envelope"></i>
                        </span>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="admin@example.com"
                            value="<?php echo e($emailValue); ?>"
                            autocomplete="email"
                            required
                        >
                    </div>
                    <span id="emailError" class="field-error" role="alert"></span>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">كلمة المرور</label>
                    <div class="input-wrapper">
                        <span class="input-icon" aria-hidden="true">
                            <i class="fa-solid fa-lock"></i>
                        </span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control has-toggle"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            id="togglePassword"
                            class="toggle-password"
                            aria-label="إظهار كلمة المرور"
                        >
                            <i class="fa-regular fa-eye icon-eye" aria-hidden="true"></i>
                            <i class="fa-regular fa-eye-slash icon-eye-off is-hidden" aria-hidden="true"></i>
                        </button>
                    </div>
                    <span id="passwordError" class="field-error" role="alert"></span>
                </div>

                <button type="submit" id="loginBtn" class="btn-submit">
                    <span class="spinner" aria-hidden="true"></span>
                    <span class="btn-text">تسجيل الدخول</span>
                </button>
            </form>

            <footer class="login-footer">
                <span>&copy; <?php echo date('Y'); ?> KHALIL LIBRARY &mdash; جميع الحقوق محفوظة</span>
            </footer>
        </section>
    </main>

    <script src="../assets/js/main.js"></script>
</body>
</html>
