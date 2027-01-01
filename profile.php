<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/points.php';
require_once __DIR__ . '/includes/reading_stats.php';
require_once __DIR__ . '/includes/book_lists.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/messaging.php';
require_once __DIR__ . '/includes/profile_service.php';

currentLang();
requireUserAuth();

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
$activeNav = 'profile';
$pageMetaTitle = t('profile_page_title');

$user = getProfileUser($pdo, $userId);
if (!$user) {
    logoutUserSession();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handleProfilePostAction($pdo, $userId, $user, $_POST, $_FILES);
    header('Location: profile.php');
    exit;
}

$viewData = loadProfileViewData($pdo, $userId, $user, $_GET);
extract($viewData, EXTR_SKIP);

require __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="page-banner">
            <div class="container">
                <h1 class="page-banner-title"><?php echo h(t('profile_page_title')); ?></h1>
                <p class="page-banner-desc"><?php echo h(t('profile_page_subtitle')); ?></p>
            </div>
        </section>

        <section class="page-section pt-32">
            <div class="container">
                <?php if ($flash !== null): ?>
                    <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                        <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                        <span><?php echo h($flash['message']); ?></span>
                    </div>
                <?php endif; ?>

                <div class="profile-grid">
                    <?php require __DIR__ . '/views/profile/summary_sidebar.php'; ?>

                    <div class="profile-forms-col">
                        <?php require __DIR__ . '/views/profile/points_card.php'; ?>
                        <?php require __DIR__ . '/views/profile/book_lists_card.php'; ?>
                        <?php require __DIR__ . '/views/profile/saved_posts_card.php'; ?>
                        <?php require __DIR__ . '/views/profile/edit_profile_form.php'; ?>
                        <?php require __DIR__ . '/views/profile/recent_reads_card.php'; ?>
                        <?php require __DIR__ . '/views/profile/change_password_form.php'; ?>
                        <?php require __DIR__ . '/views/profile/privacy_and_blocks.php'; ?>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/community_report_modal.php'; ?>
    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
    <script src="assets/js/community.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/community.js'); ?>"></script>
</body>
</html>
