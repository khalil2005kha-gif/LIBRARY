<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/reading_stats.php';

requireAdminAuth();

$pageTitle = 'لوحة التحكم';
$activePage = 'dashboard';
$adminName = $_SESSION['admin_name'] ?? 'المدير';

$totalUsers = 0;
$totalBooks = 0;
$totalCategories = 0;
$totalReads = 0;
$totalDownloads = 0;
$topUsers = [];
$latestUsers = [];

try {
    $pdo = getDBConnection();
    $totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalBooks = (int) $pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
    $totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $readingTotals = getLibraryReadingTotals($pdo);
    $totalReads = $readingTotals['total_reads'];
    $totalDownloads = $readingTotals['total_downloads'];

    $topUsers = $pdo->query(
        'SELECT
            u.id,
            u.name,
            u.total_points,
            (SELECT COUNT(*) FROM book_comments bc WHERE bc.user_id = u.id AND bc.status = \'approved\') AS comments_count,
            (SELECT COUNT(*) FROM book_ratings br WHERE br.user_id = u.id) AS ratings_count
         FROM users u
         ORDER BY u.total_points DESC, u.id ASC
         LIMIT 5'
    )->fetchAll();

    $latestUsers = $pdo->query(
        'SELECT id, name, email, total_points, created_at
         FROM users
         ORDER BY created_at DESC, id DESC
         LIMIT 5'
    )->fetchAll();
} catch (PDOException $e) {
    error_log('Dashboard statistics query error: ' . $e->getMessage());
}
require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-wrapper">
        <?php require __DIR__ . '/includes/header.php'; ?>

        <main class="dashboard-content">
            <section class="welcome-card" aria-label="رسالة الترحيب">
                <div>
                    <h2 class="welcome-title">مرحباً بك، <span><?php echo e($adminName); ?></span></h2>
                    <p class="welcome-subtitle">أهلاً بك في لوحة إدارة مكتبة KHALIL LIBRARY. إليك ملخص الإحصائيات الحالية.</p>
                </div>
                <div class="welcome-date">
                    <?php echo date('Y / m / d'); ?>
                </div>
            </section>

            <section class="stats-grid" aria-label="إحصائيات المكتبة">

                <article class="stat-card">
                    <div class="stat-info">
                        <span class="stat-label">إجمالي المستخدمين</span>
                        <strong class="stat-value"><?php echo number_format($totalUsers); ?></strong>
                    </div>
                    <div class="stat-icon" aria-hidden="true">
                        <i class="fa-solid fa-users fa-xl"></i>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-info">
                        <span class="stat-label">إجمالي الكتب</span>
                        <strong class="stat-value"><?php echo number_format($totalBooks); ?></strong>
                    </div>
                    <div class="stat-icon" aria-hidden="true">
                        <i class="fa-solid fa-book fa-xl"></i>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-info">
                        <span class="stat-label">إجمالي التصنيفات</span>
                        <strong class="stat-value"><?php echo number_format($totalCategories); ?></strong>
                    </div>
                    <div class="stat-icon" aria-hidden="true">
                        <i class="fa-solid fa-folder-open fa-xl"></i>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-info">
                        <span class="stat-label">إجمالي القراءات</span>
                        <strong class="stat-value"><?php echo number_format($totalReads); ?></strong>
                    </div>
                    <div class="stat-icon" aria-hidden="true">
                        <i class="fa-solid fa-eye fa-xl"></i>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-info">
                        <span class="stat-label">إجمالي التحميلات</span>
                        <strong class="stat-value"><?php echo number_format($totalDownloads); ?></strong>
                    </div>
                    <div class="stat-icon" aria-hidden="true">
                        <i class="fa-solid fa-download fa-xl"></i>
                    </div>
                </article>
            </section>

            <section class="dashboard-tables-grid" aria-label="ملخص المستخدمين">

                <article class="card-panel">
                    <div class="card-panel-header">
                        <h3 class="card-panel-title">
                            <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                            أعلى المستخدمين نقاطاً
                        </h3>
                        <a href="../leaderboard.php" class="badge badge-sky" target="_blank" rel="noopener">عرض لوحة المتصدرين</a>
                    </div>

                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>الترتيب</th>
                                    <th>الاسم</th>
                                    <th>النقاط</th>
                                    <th>التعليقات</th>
                                    <th>التقييمات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($topUsers)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center">لا يوجد مستخدمون مسجلون حالياً.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($topUsers as $idx => $topUser): ?>
                                        <?php $rank = $idx + 1; ?>
                                        <tr>
                                            <td>
                                                <?php if ($rank === 1): ?>
                                                    <span class="badge badge-gold"><i class="fa-solid fa-crown" aria-hidden="true"></i> #1</span>
                                                <?php elseif ($rank === 2): ?>
                                                    <span class="badge badge-silver"><i class="fa-solid fa-medal" aria-hidden="true"></i> #2</span>
                                                <?php elseif ($rank === 3): ?>
                                                    <span class="badge badge-bronze"><i class="fa-solid fa-medal" aria-hidden="true"></i> #3</span>
                                                <?php else: ?>
                                                    <span class="badge badge-muted">#<?php echo $rank; ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?php echo e($topUser['name']); ?></strong></td>
                                            <td><span class="badge badge-sky"><?php echo number_format((int) $topUser['total_points']); ?> نقطة</span></td>
                                            <td><?php echo number_format((int) $topUser['comments_count']); ?></td>
                                            <td><?php echo number_format((int) $topUser['ratings_count']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="card-panel">
                    <div class="card-panel-header">
                        <h3 class="card-panel-title">
                            <i class="fa-solid fa-user-clock" aria-hidden="true"></i>
                            أحدث المستخدمين المسجلين
                        </h3>
                        <a href="users.php" class="badge badge-sky">إدارة المستخدمين</a>
                    </div>

                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>الاسم</th>
                                    <th>البريد الإلكتروني</th>
                                    <th>النقاط</th>
                                    <th>تاريخ التسجيل</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($latestUsers)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center">لا يوجد مستخدمون مسجلون حالياً.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($latestUsers as $latestUser): ?>
                                        <tr>
                                            <td><strong><?php echo e($latestUser['name']); ?></strong></td>
                                            <td dir="ltr"><?php echo e($latestUser['email']); ?></td>
                                            <td><span class="badge badge-sky"><?php echo number_format((int) $latestUser['total_points']); ?></span></td>
                                            <td><?php echo e(date('Y-m-d', strtotime((string) $latestUser['created_at']))); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            </section>
        </main>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>
