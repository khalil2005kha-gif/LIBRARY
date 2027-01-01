<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/messaging.php';

currentLang();
$pdo = getDBConnection();
$currentUserId = isUserLoggedIn() ? (int) $_SESSION['user_id'] : 0;
$targetUserId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($targetUserId <= 0) {
    header('Location: community.php');
    exit;
}

// Fetch only public profile fields (never email or private settings)
$stmt = $pdo->prepare(
    'SELECT id, name, profile_picture, total_points, created_at
     FROM users
     WHERE id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $targetUserId]);
$profileUser = $stmt->fetch();

if (!$profileUser) {
    setFrontendFlash('error', t('community_err_user_not_found'));
    header('Location: community.php');
    exit;
}

$followStats = getUserFollowStats($pdo, $targetUserId, $currentUserId);
$page = max(1, (int) ($_GET['page'] ?? 1));
$userFeed = getCommunityFeedPosts($pdo, $currentUserId, 'latest', $page, 10, $targetUserId);

$csrfToken = getFrontendCsrfToken();
$activeNav = 'community';
$pageMetaTitle = (string) $profileUser['name'];
$flash = getFrontendFlash();

$avatarSrc = frontendCoverSrc($profileUser['profile_picture'] ?? null);
$initial = mb_substr((string) $profileUser['name'], 0, 1, 'UTF-8');
$isOwnProfile = $currentUserId > 0 && $currentUserId === $targetUserId;
$canMessageTarget = ($currentUserId > 0 && !$isOwnProfile)
    ? canMessageUser($pdo, $currentUserId, $targetUserId)
    : ['allowed' => false, 'reason' => ''];

require __DIR__ . '/includes/header.php';
?>
<main class="community-main"
      data-csrf-token="<?php echo h($csrfToken); ?>"
      data-logged-in="<?php echo $currentUserId > 0 ? '1' : '0'; ?>">
    <div class="container community-narrow-container">
        <?php if ($flash): ?>
            <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                <span><?php echo h($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <section class="panel-card public-profile-card">
            <div class="public-profile-top">
                <div class="public-profile-avatar">
                    <?php if ($avatarSrc !== ''): ?>
                        <img src="<?php echo h($avatarSrc); ?>" alt="<?php echo h((string) $profileUser['name']); ?>">
                    <?php else: ?>
                        <span><?php echo h($initial); ?></span>
                    <?php endif; ?>
                </div>

                <div class="public-profile-info">
                    <h1 class="public-profile-name"><?php echo h((string) $profileUser['name']); ?></h1>
                    <p class="public-profile-joined">
                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                        <span><?php echo h(t('profile_member_since')); ?> <?php echo h(date('Y-m-d', strtotime((string) $profileUser['created_at']))); ?></span>
                    </p>
                </div>

                <div class="public-profile-action">
                    <?php if ($isOwnProfile): ?>
                        <a href="profile.php" class="btn btn-outline btn-sm">
                            <i class="fa-solid fa-user-pen" aria-hidden="true"></i>
                            <span><?php echo h(t('community_manage_own_profile')); ?></span>
                        </a>
                    <?php elseif ($currentUserId > 0): ?>
                        <div class="public-profile-btn-group">
                            <?php if ($canMessageTarget['allowed']): ?>
                                <a href="messages.php?user_id=<?php echo $targetUserId; ?>" class="btn btn-outline btn-sm">
                                    <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
                                    <span><?php echo h(t('msg_profile_message_btn')); ?></span>
                                </a>
                            <?php endif; ?>
                            <form method="POST" action="community-action.php" class="js-follow-form" data-user-id="<?php echo $targetUserId; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                <input type="hidden" name="action" value="follow">
                                <input type="hidden" name="user_id" value="<?php echo $targetUserId; ?>">
                                <input type="hidden" name="return_url" value="user-profile.php?id=<?php echo $targetUserId; ?>">
                                <button type="submit"
                                        class="btn btn-sm js-follow-btn <?php echo $followStats['is_following'] ? 'btn-outline' : 'btn-primary'; ?>">
                                    <i class="fa-solid <?php echo $followStats['is_following'] ? 'fa-user-check' : 'fa-user-plus'; ?>" aria-hidden="true"></i>
                                    <span><?php echo h($followStats['is_following'] ? t('community_following_btn') : t('community_follow_btn')); ?></span>
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                            <span><?php echo h(t('community_follow_btn')); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="public-profile-stats">
                <div class="public-stat-box">
                    <strong><?php echo (int) $profileUser['total_points']; ?></strong>
                    <span><?php echo h(t('points_total_label')); ?></span>
                </div>
                <div class="public-stat-box">
                    <strong><?php echo (int) $userFeed['total']; ?></strong>
                    <span><?php echo h(t('community_total_posts')); ?></span>
                </div>
                <div class="public-stat-box">
                    <strong id="publicFollowersCount"><?php echo $followStats['followers_count']; ?></strong>
                    <span><?php echo h(t('community_followers')); ?></span>
                </div>
                <div class="public-stat-box">
                    <strong><?php echo $followStats['following_count']; ?></strong>
                    <span><?php echo h(t('community_following')); ?></span>
                </div>
            </div>
        </section>

        <section class="public-profile-posts">
            <h2 class="section-heading-sm">
                <i class="fa-solid fa-newspaper" aria-hidden="true"></i>
                <span><?php echo h(t('community_user_posts_heading')); ?></span>
            </h2>

            <?php if (empty($userFeed['posts'])): ?>
                <div class="panel-card community-empty-state">
                    <div class="empty-icon"><i class="fa-regular fa-newspaper" aria-hidden="true"></i></div>
                    <p><?php echo h(t('community_user_no_posts')); ?></p>
                </div>
            <?php else: ?>
                <div class="community-feed-list">
                    <?php
                    $isDetailView = false;
                    foreach ($userFeed['posts'] as $post) {
                        require __DIR__ . '/includes/community_post_card.php';
                    }
                    ?>
                </div>

                <?php if ($userFeed['total_pages'] > 1): ?>
                    <nav class="pagination-wrap" aria-label="User posts pagination">
                        <?php for ($p = 1; $p <= $userFeed['total_pages']; $p++): ?>
                            <a href="user-profile.php?id=<?php echo $targetUserId; ?>&page=<?php echo $p; ?>"
                               class="page-btn <?php echo $p === $page ? 'active' : ''; ?>">
                                <?php echo $p; ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require __DIR__ . '/includes/community_report_modal.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
<script src="assets/js/community.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/community.js'); ?>"></script>
</body>
</html>
