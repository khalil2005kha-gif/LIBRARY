<aside class="profile-summary-card">
    <div class="profile-avatar-lg" aria-hidden="true">
        <?php if ($avatarSrc !== ''): ?>
            <img src="<?php echo h($avatarSrc); ?>" alt="<?php echo h($user['name']); ?>">
        <?php else: ?>
            <?php echo h($initial); ?>
        <?php endif; ?>
    </div>
    <h2 class="profile-user-name"><?php echo h($user['name']); ?></h2>
    <p class="profile-user-email"><?php echo h($user['email']); ?></p>

    <div class="profile-meta-list">
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> <?php echo h(t('profile_member_since')); ?></span>
            <strong><?php echo h(date('Y-m-d', strtotime((string) $user['created_at']))); ?></strong>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-coins" aria-hidden="true"></i> <?php echo h(t('profile_total_points')); ?></span>
            <strong><?php echo number_format($pointsSummary['total_points']); ?></strong>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-trophy" aria-hidden="true"></i> <?php echo h(t('profile_leaderboard_rank')); ?></span>
            <?php
            $metaRank = (int) $pointsSummary['rank'];
            $metaRankClass = $metaRank === 1 ? 'rank-badge-1' : ($metaRank === 2 ? 'rank-badge-2' : ($metaRank === 3 ? 'rank-badge-3' : 'rank-badge-default'));
            $metaRankIcon = $metaRank === 1 ? 'fa-crown' : ($metaRank <= 3 ? 'fa-medal' : 'fa-trophy');
            ?>
            <span class="rank-badge <?php echo $metaRankClass; ?>">
                <i class="fa-solid <?php echo $metaRankIcon; ?>" aria-hidden="true"></i>
                #<?php echo number_format($metaRank); ?>
            </span>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-heart" aria-hidden="true"></i> <?php echo h(t('profile_favorites_tab')); ?></span>
            <strong class="js-list-count-favorite"><?php echo number_format($listCounts[BOOK_LIST_FAVORITE]); ?></strong>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-eye" aria-hidden="true"></i> <?php echo h(t('profile_stat_reads')); ?></span>
            <strong><?php echo number_format($userReadingTotals['reads_count']); ?></strong>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-download" aria-hidden="true"></i> <?php echo h(t('profile_stat_downloads')); ?></span>
            <strong><?php echo number_format($userReadingTotals['downloads_count']); ?></strong>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-book-open-reader" aria-hidden="true"></i> <?php echo h(t('profile_stat_unique_books')); ?></span>
            <strong><?php echo number_format($userReadingTotals['unique_books_count']); ?></strong>
        </div>
        <div class="profile-meta-item">
            <span><i class="fa-solid fa-bookmark" aria-hidden="true"></i> <?php echo h(t('profile_reading_list_tab')); ?></span>
            <strong class="js-list-count-want_to_read"><?php echo number_format($listCounts[BOOK_LIST_WANT_TO_READ]); ?></strong>
        </div>
    </div>
</aside>
