<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('غير مصرح بالوصول إلى صفحة الإعداد من خارج الخادم المحلي.');
}

initSecureSession();

$pdo = getDBConnection();
$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();

$isLocked = ($adminCount > 0);
$errorMessage = '';
$successMessage = '';
$nameValue = '';
$emailValue = '';

if (!$isLocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $nameValue = trim((string) ($_POST['name'] ?? ''));
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        $errorMessage = 'رمز الأمان غير صالح. يرجى تحديث الصفحة والمحاولة مجدداً.';
    } elseif ($nameValue === '') {
        $errorMessage = 'يرجى إدخال اسم المدير.';
    } elseif ($emailValue === '' || !filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'يرجى إدخال بريد إلكتروني صحيح.';
    } elseif (strlen($password) < 8) {
        $errorMessage = 'يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.';
    } elseif ($password !== $confirmPassword) {
        $errorMessage = 'كلمتا المرور غير متطابقتين.';
    } else {
        try {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO admins (name, email, password) VALUES (:name, :email, :password)'
            );
            $stmt->execute([
                ':name'     => $nameValue,
                ':email'    => $emailValue,
                ':password' => $hashedPassword,
            ]);

            $successMessage = 'تم إنشاء حساب المدير الأول بنجاح! يرجى حذف ملف setup_admin.php الآن ثم تسجيل الدخول.';
            $isLocked = true;
        } catch (PDOException $e) {
            error_log('Admin setup error: ' . $e->getMessage());
            $errorMessage = 'تعذر إنشاء الحساب. تأكد من أن البريد الإلكتروني غير مستخدم مسبقاً.';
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
    <title>إعداد المدير الأول | KHALIL LIBRARY</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/login.css">
</head>
<body>
    <main class="login-wrapper">
        <section class="login-card">
            <header class="brand-header">
                <h1 class="brand-title">KHALIL LIBRARY</h1>
                <p class="brand-subtitle">إعداد حساب المدير الأول (مرة واحدة فقط)</p>
            </header>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success" role="status">
                    <span><?php echo e($successMessage); ?></span>
                </div>
                <a href="login.php" class="btn-submit btn-link-submit">الانتقال إلى تسجيل الدخول</a>
            <?php elseif ($isLocked): ?>
                <div class="alert alert-error" role="alert">
                    <span>تم إيقاف صفحة الإعداد تلقائياً لوجود حساب مدير مسجل بالفعل. يرجى حذف هذا الملف من الخادم.</span>
                </div>
                <a href="login.php" class="btn-submit btn-link-submit">الانتقال إلى تسجيل الدخول</a>
            <?php else: ?>
                <?php if ($errorMessage !== ''): ?>
                    <div class="alert alert-error" role="alert">
                        <span><?php echo e($errorMessage); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="setup_admin.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                    <div class="form-group">
                        <label for="name" class="form-label">اسم المدير</label>
                        <input type="text" id="name" name="name" class="form-control form-control-plain-rtl" value="<?php echo e($nameValue); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email" class="form-label">البريد الإلكتروني</label>
                        <input type="email" id="email" name="email" class="form-control form-control-plain" value="<?php echo e($emailValue); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">كلمة المرور (8 أحرف على الأقل)</label>
                        <input type="password" id="password" name="password" class="form-control form-control-plain" required>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password" class="form-label">تأكيد كلمة المرور</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control form-control-plain" required>
                    </div>

                    <button type="submit" class="btn-submit">إنشاء حساب المدير</button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
