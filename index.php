<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reading_stats.php';
require_once __DIR__ . '/includes/book_lists.php';

currentLang();
$activeNav = 'home';

$pdo = getDBConnection();

$latestBooks = [];
$popularBooks = [];
$totalBooks = 0;
$totalCategories = 0;
$totalUsers = 0;
$bookListStates = [
    BOOK_LIST_FAVORITE     => [],
    BOOK_LIST_WANT_TO_READ => [],
];
$pendingListFlash = isUserLoggedIn() ? consumePendingBookListAction($pdo) : null;
$bookListCsrfToken = getFrontendCsrfToken();
$bookListReturnUrl = 'index.php';

try {
    $booksStmt = $pdo->query(
        'SELECT b.id, b.title, b.author, b.description, b.cover_image, b.category_id, c.name AS category_name
         FROM books b
         LEFT JOIN categories c ON c.id = b.category_id
         ORDER BY b.id DESC
         LIMIT 6'
    );
    $latestBooks = $booksStmt->fetchAll();

    if (isUserLoggedIn() && !empty($latestBooks)) {
        $bookIds = array_column($latestBooks, 'id');
        $bookListStates = getUserBookListStates($pdo, (int) $_SESSION['user_id'], $bookIds);
    }

    $totalBooks = (int) $pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
    $totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $popularBooks = getPopularBooks($pdo, 6);
} catch (PDOException $e) {
    error_log('Home page DB error: ' . $e->getMessage());
}

$flash = $pendingListFlash ?? getFrontendFlash();
require __DIR__ . '/includes/header.php';
?>

    <main>
        <?php if ($flash !== null): ?>
            <div class="container mt-20">
                <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="status">
                    <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                    <span><?php echo h($flash['message']); ?></span>
                </div>
            </div>
        <?php endif; ?>

        <section class="hero-section">
            <div class="container hero-grid">
                <div>
                    <span class="hero-badge"><?php echo h(t('hero_badge')); ?></span>
                    <h1 class="hero-title">
                        <?php echo h(t('hero_title_prefix')); ?> <span><?php echo h(t('site_name')); ?></span>
                    </h1>
                    <p class="hero-desc"><?php echo h(t('hero_desc')); ?></p>
                    <div class="hero-actions">
                        <a href="books.php" class="btn btn-primary btn-lg">
                            <i class="fa-solid fa-book-open-reader" aria-hidden="true"></i>
                            <span><?php echo h(t('hero_explore_btn')); ?></span>
                        </a>
                    </div>
                </div>

                <aside class="hero-visual-card" aria-label="<?php echo h(t('hero_overview_title')); ?>">
                    <div class="hero-visual-header">
                        <span class="hero-visual-title"><?php echo h(t('hero_overview_title')); ?></span>
                        <span class="hero-visual-tag"><?php echo h(t('hero_overview_tag')); ?></span>
                    </div>
                    <div class="hero-mini-stats">
                        <div class="hero-mini-item">
                            <span class="hero-mini-value"><?php echo number_format($totalBooks); ?></span>
                            <span class="hero-mini-label"><?php echo h(t('hero_stat_books')); ?></span>
                        </div>
                        <div class="hero-mini-item">
                            <span class="hero-mini-value"><?php echo number_format($totalCategories); ?></span>
                            <span class="hero-mini-label"><?php echo h(t('hero_stat_categories')); ?></span>
                        </div>
                        <div class="hero-mini-item">
                            <span class="hero-mini-value"><?php echo number_format($totalUsers); ?></span>
                            <span class="hero-mini-label"><?php echo h(t('hero_stat_readers')); ?></span>
                        </div>
                        <div class="hero-mini-item">
                            <span class="hero-mini-value">PDF</span>
                            <span class="hero-mini-label"><?php echo h(t('hero_stat_pdf_label')); ?></span>
                        </div>
                    </div>
                </aside>
            </div>
        </section>

        <section class="page-section">
            <div class="container">
                <div class="section-header">
                    <div>
                        <h2 class="section-title"><?php echo h(t('latest_books_title')); ?></h2>
                        <p class="section-subtitle"><?php echo h(t('latest_books_subtitle')); ?></p>
                    </div>
                    <a href="books.php" class="btn btn-outline btn-sm">
                        <i class="fa-solid fa-books" aria-hidden="true"></i>
                        <span><?php echo h(t('view_all_books')); ?></span>
                    </a>
                </div>

                <?php if (empty($latestBooks)): ?>
                    <div class="empty-box"><?php echo h(t('no_books_yet')); ?></div>
                <?php else: ?>
                    <div class="books-grid">
                        <?php foreach ($latestBooks as $book): ?>
                            <?php $coverSrc = frontendCoverSrc($book['cover_image'] ?? null); ?>
                            <article class="book-card">
                                <div class="book-card-cover">
                                    <?php if ($coverSrc !== ''): ?>
                                        <img src="<?php echo h($coverSrc); ?>" alt="<?php echo h($book['title']); ?>">
                                    <?php else: ?>
                                        <div class="book-card-cover-placeholder" aria-hidden="true">
                                            <i class="fa-solid fa-book fa-3x"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="book-card-body">
                                    <span class="book-cat-badge">
                                        <?php echo !empty($book['category_name']) ? h($book['category_name']) : h(t('general_category')); ?>
                                    </span>
                                    <h3 class="book-card-title"><?php echo h($book['title']); ?></h3>
                                    <p class="book-card-author"><?php echo h(t('author_prefix')); ?> <?php echo h($book['author']); ?></p>
                                    <p class="book-card-desc">
                                        <?php echo !empty($book['description']) ? h(truncateText($book['description'], 95)) : h(t('book_default_desc')); ?>
                                    </p>
                                    <div class="book-card-footer">
                                        <a href="book-details.php?id=<?php echo (int) $book['id']; ?>" class="btn btn-primary btn-sm">
                                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                            <span><?php echo h(t('view_details')); ?></span>
                                        </a>
                                        <?php
                                        $cardBookId = (int) $book['id'];
                                        require __DIR__ . '/includes/book_card_actions.php';
                                        ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!empty($popularBooks)): ?>

        <section class="page-section">
            <div class="container">
                <div class="section-header">
                    <div>
                        <h2 class="section-title"><?php echo h(t('popular_books_title')); ?></h2>
                        <p class="section-subtitle"><?php echo h(t('popular_books_subtitle')); ?></p>
                    </div>
                    <a href="books.php?sort=most_read" class="btn btn-outline btn-sm">
                        <i class="fa-solid fa-fire" aria-hidden="true"></i>
                        <span><?php echo h(t('view_all_books')); ?></span>
                    </a>
                </div>

                <div class="books-grid">
                    <?php foreach ($popularBooks as $popBook): ?>
                        <?php $popCover = frontendCoverSrc($popBook['cover_image'] ?? null); ?>
                        <article class="book-card">
                            <div class="book-card-cover">
                                <?php if ($popCover !== ''): ?>
                                    <img src="<?php echo h($popCover); ?>" alt="<?php echo h($popBook['title']); ?>">
                                <?php else: ?>
                                    <div class="book-card-cover-placeholder" aria-hidden="true">
                                        <i class="fa-solid fa-book fa-3x"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="book-card-body">
                                <span class="book-cat-badge">
                                    <?php echo !empty($popBook['category_name']) ? h($popBook['category_name']) : h(t('general_category')); ?>
                                </span>
                                <h3 class="book-card-title"><?php echo h($popBook['title']); ?></h3>
                                <p class="book-card-author"><?php echo h(t('author_prefix')); ?> <?php echo h($popBook['author']); ?></p>
                                <p class="book-card-desc">
                                    <i class="fa-solid fa-eye" aria-hidden="true"></i> <?php echo number_format((int) $popBook['reads_count']); ?> <?php echo h(t('reads_count_label')); ?>
                                    &nbsp;|&nbsp;
                                    <i class="fa-solid fa-download" aria-hidden="true"></i> <?php echo number_format((int) $popBook['downloads_count']); ?> <?php echo h(t('downloads_count_label')); ?>
                                </p>
                                <div class="book-card-footer">
                                    <a href="book-details.php?id=<?php echo (int) $popBook['id']; ?>" class="btn btn-primary btn-sm">
                                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                        <span><?php echo h(t('view_details')); ?></span>
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <section class="page-section page-section-alt">
            <div class="container">
                <div class="section-header">
                    <div>
                        <h2 class="section-title"><?php echo h(t('features_title')); ?></h2>
                        <p class="section-subtitle"><?php echo h(t('features_subtitle')); ?></p>
                    </div>
                </div>

                <div class="features-grid">
                    <article class="feature-card">
                        <div class="feature-icon" aria-hidden="true">
                            <i class="fa-solid fa-magnifying-glass fa-lg"></i>
                        </div>
                        <h3 class="feature-title"><?php echo h(t('feature_1_title')); ?></h3>
                        <p class="feature-desc"><?php echo h(t('feature_1_desc')); ?></p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon" aria-hidden="true">
                            <i class="fa-solid fa-file-pdf fa-lg"></i>
                        </div>
                        <h3 class="feature-title"><?php echo h(t('feature_2_title')); ?></h3>
                        <p class="feature-desc"><?php echo h(t('feature_2_desc')); ?></p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon" aria-hidden="true">
                            <i class="fa-solid fa-layer-group fa-lg"></i>
                        </div>
                        <h3 class="feature-title"><?php echo h(t('feature_3_title')); ?></h3>
                        <p class="feature-desc"><?php echo h(t('feature_3_desc')); ?></p>
                    </article>

                    <article class="feature-card">
                        <div class="feature-icon" aria-hidden="true">
                            <i class="fa-solid fa-chart-column fa-lg"></i>
                        </div>
                        <h3 class="feature-title"><?php echo h(t('feature_4_title')); ?></h3>
                        <p class="feature-desc"><?php echo h(t('feature_4_desc')); ?></p>
                    </article>
                </div>
            </div>
        </section>

        <section class="page-section pt-32">
            <div class="container">
                <div class="stats-strip" aria-label="<?php echo h(t('nav_statistics')); ?>">
                    <div>
                        <span class="stat-strip-value"><?php echo number_format($totalBooks); ?></span>
                        <span class="stat-strip-label"><?php echo h(t('stats_total_books')); ?></span>
                    </div>
                    <div>
                        <span class="stat-strip-value"><?php echo number_format($totalCategories); ?></span>
                        <span class="stat-strip-label"><?php echo h(t('stats_total_categories')); ?></span>
                    </div>
                    <div>
                        <span class="stat-strip-value"><?php echo number_format($totalUsers); ?></span>
                        <span class="stat-strip-label"><?php echo h(t('stats_total_readers')); ?></span>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
