<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/community.php';

currentLang();
$pdo = getDBConnection();
$currentUserId = isUserLoggedIn() ? (int) $_SESSION['user_id'] : 0;
$csrfToken = getFrontendCsrfToken();

$sort = ($_GET['sort'] ?? 'latest') === 'popular' ? 'popular' : 'latest';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$feed = getCommunityFeedPosts($pdo, $currentUserId, $sort, $page, $perPage);
$posts = $feed['posts'];

// Support AJAX Load More
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    ob_start();
    $isDetailView = false;
    foreach ($posts as $post) {
        require __DIR__ . '/includes/community_post_card.php';
    }
    $html = ob_get_clean();
    echo json_encode([
        'ok'       => true,
        'html'     => $html,
        'page'     => $feed['page'],
        'has_more' => $feed['page'] < $feed['total_pages'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$activeNav = 'community';
$pageMetaTitle = t('community_page_title');
$flash = getFrontendFlash();

require __DIR__ . '/includes/header.php';
?>
<main class="community-main"
      data-csrf-token="<?php echo h($csrfToken); ?>"
      data-logged-in="<?php echo $currentUserId > 0 ? '1' : '0'; ?>">
    <div class="container community-narrow-container">
        <section class="community-hero-bar">
            <div class="community-hero-text">
                <span class="hero-badge">
                    <i class="fa-solid fa-users" aria-hidden="true"></i>
                    <span><?php echo h(t('community_badge')); ?></span>
                </span>
                <h1 class="community-page-title"><?php echo h(t('community_page_title')); ?></h1>
                <p class="community-page-subtitle"><?php echo h(t('community_page_subtitle')); ?></p>
            </div>
            <div class="community-hero-actions">
                <?php if ($currentUserId > 0): ?>
                    <a href="create-post.php" class="btn btn-primary">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        <span><?php echo h(t('community_create_post_btn')); ?></span>
                    </a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary">
                        <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                        <span><?php echo h(t('community_login_to_post')); ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($flash): ?>
            <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                <span><?php echo h($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <div class="community-feed-only">
            <div class="community-feed-col">
                <div class="community-filter-bar" role="tablist" aria-label="<?php echo h(t('community_filter_label')); ?>">
                    <a href="community.php?sort=latest"
                       class="filter-pill <?php echo $sort === 'latest' ? 'active' : ''; ?>">
                        <i class="fa-regular fa-clock" aria-hidden="true"></i>
                        <span><?php echo h(t('community_sort_latest')); ?></span>
                    </a>
                    <a href="community.php?sort=popular"
                       class="filter-pill <?php echo $sort === 'popular' ? 'active' : ''; ?>">
                        <i class="fa-solid fa-fire" aria-hidden="true"></i>
                        <span><?php echo h(t('community_sort_popular')); ?></span>
                    </a>
                </div>

                <div id="communityFeedList" class="community-feed-list">
                    <?php if (empty($posts)): ?>
                        <div class="panel-card community-empty-state">
                            <div class="empty-icon"><i class="fa-regular fa-comments" aria-hidden="true"></i></div>
                            <h2><?php echo h(t('community_empty_title')); ?></h2>
                            <p><?php echo h(t('community_empty_desc')); ?></p>
                            <?php if ($currentUserId > 0): ?>
                                <a href="create-post.php" class="btn btn-primary btn-sm">
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                    <span><?php echo h(t('community_create_post_btn')); ?></span>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <?php
                        $isDetailView = false;
                        foreach ($posts as $post) {
                            require __DIR__ . '/includes/community_post_card.php';
                        }
                        ?>
                    <?php endif; ?>
                </div>

                <?php if ($feed['page'] < $feed['total_pages']): ?>
                    <div class="community-load-more-wrap">
                        <button type="button"
                                id="loadMorePostsBtn"
                                class="btn btn-outline"
                                data-sort="<?php echo h($sort); ?>"
                                data-next-page="<?php echo $feed['page'] + 1; ?>">
                            <i class="fa-solid fa-angles-down" aria-hidden="true"></i>
                            <span><?php echo h(t('community_load_more')); ?></span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/community_report_modal.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
<script src="assets/js/community.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/community.js'); ?>"></script>
</body>
</html>
