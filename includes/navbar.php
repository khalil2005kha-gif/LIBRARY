<?php

$activeNav = $activeNav ?? 'home';
$isLoggedIn = isUserLoggedIn();
$currentUserName = $_SESSION['user_name'] ?? 'مستخدم';
$userInitial = mb_substr($currentUserName, 0, 1, 'UTF-8');
?>
<header class="site-header">
    <div class="container navbar">
        <a href="index.php" class="navbar-brand">
            <span class="brand-logo" aria-hidden="true">
                <img src="assets/images/logo.svg" alt="" class="brand-logo-img">
            </span>
            <span class="brand-name">KHALIL LIBRARY</span>
        </a>

        <button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="فتح القائمة" aria-expanded="false">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>

        <nav id="navbarMenu" class="navbar-menu" aria-label="التنقل الرئيسي">
            <ul class="nav-links">
                <li><a href="index.php" class="nav-item <?php echo $activeNav === 'home' ? 'active' : ''; ?>">الرئيسية</a></li>
                <li><a href="books.php" class="nav-item <?php echo $activeNav === 'books' ? 'active' : ''; ?>">الكتب</a></li>
                <li><a href="statistics.php" class="nav-item <?php echo $activeNav === 'statistics' ? 'active' : ''; ?>">الإحصائيات</a></li>
                <li><a href="leaderboard.php" class="nav-item <?php echo $activeNav === 'leaderboard' ? 'active' : ''; ?>">لوحة المتصدرين</a></li>
            </ul>

            <div class="nav-actions">
                <?php if ($isLoggedIn): ?>
                    <div class="user-pill">
                        <span class="user-pill-avatar" aria-hidden="true"><?php echo h($userInitial); ?></span>
                        <span class="user-pill-name"><?php echo h($currentUserName); ?></span>
                    </div>
                    <a href="logout.php" class="btn btn-outline-danger btn-sm">تسجيل الخروج</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline btn-sm <?php echo $activeNav === 'login' ? 'active' : ''; ?>">تسجيل الدخول</a>
                    <a href="register.php" class="btn btn-primary btn-sm <?php echo $activeNav === 'register' ? 'active' : ''; ?>">إنشاء حساب</a>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</header>
