<section class="panel-card" id="saved-posts">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <h2 class="panel-card-title" style="margin-bottom:0;">
            <i class="fa-solid fa-bookmark" aria-hidden="true"></i>
            <?php echo h(t('profile_saved_posts_heading')); ?>
        </h2>
        <a href="user-profile.php?id=<?php echo $userId; ?>" class="btn btn-outline btn-sm">
            <i class="fa-solid fa-user" aria-hidden="true"></i>
            <span><?php echo h(t('community_view_public_profile')); ?></span>
        </a>
    </div>

    <?php if (empty($savedPostsFeed['posts'])): ?>
        <div class="profile-list-empty">
            <div class="profile-list-empty-icon" aria-hidden="true">
                <i class="fa-regular fa-bookmark"></i>
            </div>
            <h3 class="profile-list-empty-title"><?php echo h(t('profile_saved_posts_empty_title')); ?></h3>
            <p class="profile-list-empty-desc"><?php echo h(t('profile_saved_posts_empty_desc')); ?></p>
            <a href="community.php" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-users" aria-hidden="true"></i>
                <span><?php echo h(t('nav_community')); ?></span>
            </a>
        </div>
    <?php else: ?>
        <div class="community-feed-list" data-csrf-token="<?php echo h($csrfToken); ?>" data-logged-in="1">
            <?php
            $currentUserId = $userId;
            $isDetailView = false;
            foreach ($savedPostsFeed['posts'] as $post) {
                require dirname(__DIR__, 2) . '/includes/community_post_card.php';
            }
            ?>
        </div>

        <?php if ($savedPostsFeed['total_pages'] > 1): ?>
            <nav class="pagination-wrap" aria-label="Saved posts pagination">
                <?php for ($sp = 1; $sp <= $savedPostsFeed['total_pages']; $sp++): ?>
                    <a href="profile.php?saved_posts_page=<?php echo $sp; ?>#saved-posts"
                       class="page-btn <?php echo $sp === $savedPostsPage ? 'active' : ''; ?>">
                        <?php echo $sp; ?>
                    </a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
