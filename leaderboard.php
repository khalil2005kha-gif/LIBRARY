<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/points.php';

currentLang();
$activeNav = 'leaderboard';
$pageMetaTitle = t('leaderboard_page_title');

$pdo = getDBConnection();
const LEADERBOARD_PER_PAGE = 15;

$page = max(1, (int) ($_GET['page'] ?? 1));
$totalUsers = 0;
$totalPages = 1;
$leaders = [];
$topThree = [];
$currentUserSummary = null;
$currentUserId = isUserLoggedIn() ? (int) $_SESSION['user_id'] : 0;

try {
    $totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalPages = max(1, (int) ceil($totalUsers / LEADERBOARD_PER_PAGE));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * LEADERBOARD_PER_PAGE;

    $stmt = $pdo->prepare(
        'SELECT
            u.id,
            u.name,
            u.profile_picture,
            u.total_points,
            (SELECT COUNT(*) FROM book_comments bc WHERE bc.user_id = u.id AND bc.status = \'approved\') AS comments_count,
            (SELECT COUNT(*) FROM book_ratings br WHERE br.user_id = u.id) AS ratings_count
         FROM users u
         ORDER BY u.total_points DESC, u.id ASC
         LIMIT :limit OFFSET :offset'
    );
    $stmt->bindValue(':limit', LEADERBOARD_PER_PAGE, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $leaders = $stmt->fetchAll();

    if ($page === 1 && !empty($leaders)) {
        $topThree = array_slice($leaders, 0, 3);
    }

    if ($currentUserId > 0) {
        $currentUserSummary = getUserPointsSummary($pdo, $currentUserId);
    }
} catch (PDOException $e) {
    error_log('Leaderboard query error: ' . $e->getMessage());
}

require __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="page-banner">
            <div class="container">
                <h1 class="page-banner-title">
                    <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                    <?php echo h(t('leaderboard_page_title')); ?>
                </h1>
                <p class="page-banner-desc"><?php echo h(t('leaderboard_page_subtitle')); ?></p>
            </div>
        </section>

        <section class="page-section pt-32">
            <div class="container">
                <?php if ($currentUserSummary !== null && $currentUserSummary['rank'] > 0): ?>
                    <section class="leaderboard-my-rank-card" aria-label="<?php echo h(t('leaderboard_your_position')); ?>">
                        <div class="leaderboard-my-rank-info">
                            <div class="leaderboard-my-rank-badge" aria-hidden="true">
                                <i class="fa-solid fa-ranking-star"></i>
                            </div>
                            <div>
                                <div class="leaderboard-my-rank-label"><?php echo h(t('leaderboard_your_position')); ?></div>
                                <div class="leaderboard-my-rank-title">
                                    #<?php echo number_format($currentUserSummary['rank']); ?>
                                    <span class="leaderboard-my-rank-sep">&bull;</span>
                                    <?php echo number_format($currentUserSummary['total_points']); ?> <?php echo h(t('leaderboard_points_unit')); ?>
                                </div>
                            </div>
                        </div>

                        <div class="leaderboard-my-rank-stats">
                            <div class="leaderboard-mini-stat">
                                <i class="fa-solid fa-comments" aria-hidden="true"></i>
                                <span><?php echo number_format($currentUserSummary['comments_count']); ?> <?php echo h(t('leaderboard_col_comments')); ?></span>
                            </div>
                            <div class="leaderboard-mini-stat">
                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                                <span><?php echo number_format($currentUserSummary['ratings_count']); ?> <?php echo h(t('leaderboard_col_ratings')); ?></span>
                            </div>
                            <a href="profile.php" class="btn btn-outline btn-sm">
                                <i class="fa-solid fa-user" aria-hidden="true"></i>
                                <span><?php echo h(t('nav_profile')); ?></span>
                            </a>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if (empty($leaders)): ?>
                    <div class="empty-box">
                        <i class="fa-solid fa-users-slash" aria-hidden="true"></i>
                        <p><?php echo h(t('leaderboard_empty')); ?></p>
                    </div>
                <?php else: ?>
                    <?php if ($page === 1 && !empty($topThree)): ?>
                        <section class="leaderboard-podium-grid" aria-label="<?php echo h(t('leaderboard_top_three')); ?>">
                            <?php foreach ($topThree as $idx => $topUser): ?>
                                <?php
                                $podiumRank = $idx + 1;
                                $podiumAvatar = frontendCoverSrc($topUser['profile_picture'] ?? null);
                                $podiumInitial = mb_substr((string) $topUser['name'], 0, 1, 'UTF-8');
                                $isMe = ($currentUserId > 0 && (int) $topUser['id'] === $currentUserId);
                                $medalIcon = $podiumRank === 1 ? 'fa-crown' : 'fa-medal';
                                ?>
                                <article class="podium-card podium-rank-<?php echo $podiumRank; ?><?php echo $isMe ? ' is-current-user' : ''; ?>">
                                    <div class="podium-identity">
                                        <div class="podium-medal" aria-hidden="true">
                                            <i class="fa-solid <?php echo $medalIcon; ?>"></i>
                                        </div>
                                        <div class="podium-rank-pill">#<?php echo $podiumRank; ?></div>

                                        <div class="podium-avatar" aria-hidden="true">
                                            <?php if ($podiumAvatar !== ''): ?>
                                                <img src="<?php echo h($podiumAvatar); ?>" alt="<?php echo h($topUser['name']); ?>">
                                            <?php else: ?>
                                                <?php echo h($podiumInitial); ?>
                                            <?php endif; ?>
                                        </div>

                                        <h2 class="podium-name">
                                            <?php echo h($topUser['name']); ?>
                                            <?php if ($isMe): ?>
                                                <span class="leaderboard-you-badge"><?php echo h(t('leaderboard_you_badge')); ?></span>
                                            <?php endif; ?>
                                        </h2>
                                    </div>

                                    <div class="podium-stats">
                                        <div class="podium-meta">
                                            <span>
                                                <i class="fa-solid fa-comments" aria-hidden="true"></i>
                                                <?php echo number_format((int) $topUser['comments_count']); ?>
                                            </span>
                                            <span>
                                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                                                <?php echo number_format((int) $topUser['ratings_count']); ?>
                                            </span>
                                        </div>

                                        <div class="podium-points">
                                            <strong><?php echo number_format((int) $topUser['total_points']); ?></strong>
                                            <span><?php echo h(t('leaderboard_points_unit')); ?></span>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </section>
                    <?php endif; ?>

                    <section class="panel-card leaderboard-table-card" aria-labelledby="leaderboardTableHeading">
                        <div class="leaderboard-card-header">
                            <h2 id="leaderboardTableHeading" class="panel-card-title mb-0">
                                <i class="fa-solid fa-list-ol" aria-hidden="true"></i>
                                <?php echo h(t('leaderboard_all_readers')); ?>
                            </h2>
                            <span class="leaderboard-total-count">
                                <?php echo number_format($totalUsers); ?> <?php echo h(t('leaderboard_readers_count')); ?>
                            </span>
                        </div>

                        <div class="leaderboard-table-wrap">
                            <table class="leaderboard-table">
                                <thead>
                                    <tr>
                                        <th><?php echo h(t('leaderboard_col_rank')); ?></th>
                                        <th><?php echo h(t('leaderboard_col_reader')); ?></th>
                                        <th><?php echo h(t('leaderboard_col_points')); ?></th>
                                        <th><?php echo h(t('leaderboard_col_comments')); ?></th>
                                        <th><?php echo h(t('leaderboard_col_ratings')); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($leaders as $index => $row): ?>
                                        <?php
                                        $rank = (($page - 1) * LEADERBOARD_PER_PAGE) + $index + 1;
                                        $rowAvatar = frontendCoverSrc($row['profile_picture'] ?? null);
                                        $rowInitial = mb_substr((string) $row['name'], 0, 1, 'UTF-8');
                                        $isCurrent = ($currentUserId > 0 && (int) $row['id'] === $currentUserId);
                                        $topClass = $rank <= 3 ? ' leaderboard-row-top-' . $rank : '';
                                        ?>
                                        <tr class="leaderboard-row<?php echo $topClass; ?><?php echo $isCurrent ? ' is-current-user' : ''; ?>">
                                            <td class="leaderboard-rank-cell" data-label="<?php echo h(t('leaderboard_col_rank')); ?>">
                                                <?php if ($rank === 1): ?>
                                                    <span class="rank-badge rank-badge-1" title="#1">
                                                        <i class="fa-solid fa-crown" aria-hidden="true"></i> 1
                                                    </span>
                                                <?php elseif ($rank === 2): ?>
                                                    <span class="rank-badge rank-badge-2" title="#2">
                                                        <i class="fa-solid fa-medal" aria-hidden="true"></i> 2
                                                    </span>
                                                <?php elseif ($rank === 3): ?>
                                                    <span class="rank-badge rank-badge-3" title="#3">
                                                        <i class="fa-solid fa-medal" aria-hidden="true"></i> 3
                                                    </span>
                                                <?php else: ?>
                                                    <span class="rank-number">#<?php echo number_format($rank); ?></span>
                                                <?php endif; ?>
                                            </td>

                                            <td class="leaderboard-user-cell" data-label="<?php echo h(t('leaderboard_col_reader')); ?>">
                                                <div class="leaderboard-user-wrap">
                                                    <div class="leaderboard-avatar" aria-hidden="true">
                                                        <?php if ($rowAvatar !== ''): ?>
                                                            <img src="<?php echo h($rowAvatar); ?>" alt="<?php echo h($row['name']); ?>">
                                                        <?php else: ?>
                                                            <?php echo h($rowInitial); ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="leaderboard-user-name">
                                                        <span><?php echo h($row['name']); ?></span>
                                                        <?php if ($isCurrent): ?>
                                                            <span class="leaderboard-you-badge"><?php echo h(t('leaderboard_you_badge')); ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>

                                            <td class="leaderboard-points-cell" data-label="<?php echo h(t('leaderboard_col_points')); ?>">
                                                <span class="points-pill">
                                                    <i class="fa-solid fa-coins" aria-hidden="true"></i>
                                                    <?php echo number_format((int) $row['total_points']); ?>
                                                </span>
                                            </td>

                                            <td data-label="<?php echo h(t('leaderboard_col_comments')); ?>">
                                                <span class="activity-count">
                                                    <i class="fa-regular fa-comments" aria-hidden="true"></i>
                                                    <?php echo number_format((int) $row['comments_count']); ?>
                                                </span>
                                            </td>

                                            <td data-label="<?php echo h(t('leaderboard_col_ratings')); ?>">
                                                <span class="activity-count">
                                                    <i class="fa-regular fa-star" aria-hidden="true"></i>
                                                    <?php echo number_format((int) $row['ratings_count']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($totalPages > 1): ?>
                            <nav class="pagination-wrap" aria-label="<?php echo h(t('leaderboard_page_title')); ?>">
                                <?php $prevPage = max(1, $page - 1); ?>
                                <a href="leaderboard.php?page=<?php echo $prevPage; ?>" class="page-btn <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <?php echo h(t('pagination_prev')); ?>
                                </a>

                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                    <a href="leaderboard.php?page=<?php echo $p; ?>" class="page-btn <?php echo $p === $page ? 'active' : ''; ?>">
                                        <?php echo $p; ?>
                                    </a>
                                <?php endfor; ?>

                                <?php $nextPage = min($totalPages, $page + 1); ?>
                                <a href="leaderboard.php?page=<?php echo $nextPage; ?>" class="page-btn <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                                    <?php echo h(t('pagination_next')); ?>
                                </a>
                            </nav>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
