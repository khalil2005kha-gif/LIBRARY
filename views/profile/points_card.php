<section class="panel-card profile-points-card" aria-labelledby="profilePointsHeading">
    <div class="profile-points-header">
        <h2 id="profilePointsHeading" class="panel-card-title mb-0">
            <i class="fa-solid fa-award" aria-hidden="true"></i>
            <?php echo h(t('profile_points_heading')); ?>
        </h2>
        <a href="leaderboard.php" class="btn btn-outline btn-sm">
            <i class="fa-solid fa-ranking-star" aria-hidden="true"></i>
            <span><?php echo h(t('nav_leaderboard')); ?></span>
        </a>
    </div>

    <div class="profile-points-grid">
        <div class="profile-stat-box profile-stat-highlight">
            <div class="profile-stat-icon" aria-hidden="true">
                <i class="fa-solid fa-coins"></i>
            </div>
            <div class="profile-stat-value"><?php echo number_format($pointsSummary['total_points']); ?></div>
            <div class="profile-stat-label"><?php echo h(t('profile_total_points')); ?></div>
        </div>

        <?php
        $cardRank = (int) $pointsSummary['rank'];
        $rankTierClass = $cardRank === 1 ? 'profile-stat-rank-1' : ($cardRank === 2 ? 'profile-stat-rank-2' : ($cardRank === 3 ? 'profile-stat-rank-3' : 'profile-stat-rank-other'));
        $rankTierIcon = $cardRank === 1 ? 'fa-crown' : ($cardRank <= 3 ? 'fa-medal' : 'fa-trophy');
        ?>
        <div class="profile-stat-box profile-stat-rank <?php echo $rankTierClass; ?>">
            <div class="profile-stat-icon" aria-hidden="true">
                <i class="fa-solid <?php echo $rankTierIcon; ?>"></i>
            </div>
            <div class="profile-stat-value">#<?php echo number_format($cardRank); ?></div>
            <div class="profile-stat-label"><?php echo h(t('profile_leaderboard_rank')); ?></div>
        </div>

        <div class="profile-stat-box">
            <div class="profile-stat-icon" aria-hidden="true">
                <i class="fa-solid fa-comments"></i>
            </div>
            <div class="profile-stat-value"><?php echo number_format($pointsSummary['comments_count']); ?></div>
            <div class="profile-stat-label"><?php echo h(t('profile_comments_count')); ?></div>
        </div>

        <div class="profile-stat-box">
            <div class="profile-stat-icon" aria-hidden="true">
                <i class="fa-solid fa-star"></i>
            </div>
            <div class="profile-stat-value"><?php echo number_format($pointsSummary['ratings_count']); ?></div>
            <div class="profile-stat-label"><?php echo h(t('profile_ratings_count')); ?></div>
        </div>
    </div>

    <p class="profile-points-hint">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <span><?php echo h(t('profile_points_how_to_earn')); ?></span>
    </p>
</section>
