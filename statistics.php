<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reading_stats.php';

currentLang();
$activeNav = 'statistics';
$pageMetaTitle = t('nav_statistics');
$pdo = getDBConnection();

$totalBooks = 0;
$totalCategories = 0;
$totalReaders = 0;
$totalPdfBooks = 0;
$totalReads = 0;
$totalDownloads = 0;
$popularBooks = [];
$categoryStats = [];

try {
    $totalBooks = (int) $pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
    $totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $totalReaders = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalPdfBooks = (int) $pdo->query("SELECT COUNT(*) FROM books WHERE pdf_file IS NOT NULL AND pdf_file != ''")->fetchColumn();
    $readingTotals = getLibraryReadingTotals($pdo);
    $totalReads = $readingTotals['total_reads'];
    $totalDownloads = $readingTotals['total_downloads'];
    $popularBooks = getPopularBooks($pdo, 6);

    $categoryStats = $pdo->query(
        'SELECT c.id, c.name, COUNT(b.id) AS books_count
         FROM categories c
         LEFT JOIN books b ON b.category_id = c.id
         GROUP BY c.id, c.name
         ORDER BY books_count DESC, c.id ASC'
    )->fetchAll();

    $uncategorizedCount = (int) $pdo->query('SELECT COUNT(*) FROM books WHERE category_id IS NULL')->fetchColumn();
    if ($uncategorizedCount > 0) {
        $categoryStats[] = [
            'id'          => 0,
            'name'        => t('uncategorized'),
            'books_count' => $uncategorizedCount,
        ];
    }
} catch (PDOException $e) {
    error_log('Statistics page DB error: ' . $e->getMessage());
}

$chartLabels = array_map(static fn($row) => (string) $row['name'], $categoryStats);
$chartValues = array_map(static fn($row) => (int) $row['books_count'], $categoryStats);

require __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="page-banner">
            <div class="container">
                <h1 class="page-banner-title"><?php echo h(t('statistics_page_title')); ?></h1>
                <p class="page-banner-desc"><?php echo h(t('statistics_page_desc')); ?></p>
            </div>
        </section>

        <section class="page-section pt-32">
            <div class="container">
                <div class="stats-cards-4">
                    <article class="public-stat-card">
                        <div>
                            <span class="public-stat-label"><?php echo h(t('stats_total_books')); ?></span>
                            <strong class="public-stat-value"><?php echo number_format($totalBooks); ?></strong>
                        </div>
                        <div class="public-stat-icon" aria-hidden="true">
                            <i class="fa-solid fa-book"></i>
                        </div>
                    </article>

                    <article class="public-stat-card">
                        <div>
                            <span class="public-stat-label"><?php echo h(t('stats_total_categories')); ?></span>
                            <strong class="public-stat-value"><?php echo number_format($totalCategories); ?></strong>
                        </div>
                        <div class="public-stat-icon" aria-hidden="true">
                            <i class="fa-solid fa-folder-open"></i>
                        </div>
                    </article>

                    <article class="public-stat-card">
                        <div>
                            <span class="public-stat-label"><?php echo h(t('stats_total_readers')); ?></span>
                            <strong class="public-stat-value"><?php echo number_format($totalReaders); ?></strong>
                        </div>
                        <div class="public-stat-icon" aria-hidden="true">
                            <i class="fa-solid fa-users"></i>
                        </div>
                    </article>

                    <article class="public-stat-card">
                        <div>
                            <span class="public-stat-label"><?php echo h(t('stats_pdf_books')); ?></span>
                            <strong class="public-stat-value"><?php echo number_format($totalPdfBooks); ?></strong>
                        </div>
                        <div class="public-stat-icon" aria-hidden="true">
                            <i class="fa-solid fa-file-pdf"></i>
                        </div>
                    </article>

                    <article class="public-stat-card">
                        <div>
                            <span class="public-stat-label"><?php echo h(t('stats_total_reads')); ?></span>
                            <strong class="public-stat-value"><?php echo number_format($totalReads); ?></strong>
                        </div>
                        <div class="public-stat-icon" aria-hidden="true">
                            <i class="fa-solid fa-eye"></i>
                        </div>
                    </article>

                    <article class="public-stat-card">
                        <div>
                            <span class="public-stat-label"><?php echo h(t('stats_total_downloads')); ?></span>
                            <strong class="public-stat-value"><?php echo number_format($totalDownloads); ?></strong>
                        </div>
                        <div class="public-stat-icon" aria-hidden="true">
                            <i class="fa-solid fa-download"></i>
                        </div>
                    </article>
                </div>

                <div class="stats-layout-grid">
                    <section class="panel-card">
                        <h2 class="panel-card-title"><?php echo h(t('chart_category_dist')); ?></h2>
                        <?php if (empty($categoryStats)): ?>
                            <div class="empty-box"><?php echo h(t('no_category_data')); ?></div>
                        <?php else: ?>
                            <div class="chart-container">
                                <canvas id="categoriesChart"></canvas>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="panel-card">
                        <h2 class="panel-card-title"><?php echo h(t('list_books_per_cat')); ?></h2>
                        <?php if (empty($categoryStats)): ?>
                            <div class="empty-box"><?php echo h(t('no_category_data')); ?></div>
                        <?php else: ?>
                            <div class="cat-dist-list">
                                <?php foreach ($categoryStats as $cat): ?>
                                    <?php
                                        $cnt = (int) $cat['books_count'];
                                        $pct = $totalBooks > 0 ? round(($cnt / $totalBooks) * 100, 1) : 0;
                                    ?>
                                    <div class="cat-dist-item">
                                        <div class="cat-dist-head">
                                            <span><?php echo h($cat['name']); ?></span>
                                            <span><?php echo number_format($cnt); ?> <?php echo h(t('book_unit')); ?> (<?php echo $pct; ?>%)</span>
                                        </div>
                                        <div class="cat-dist-bar">
                                            <div class="cat-dist-fill" data-width="<?php echo $pct; ?>"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <section class="panel-card" style="margin-top: 24px;">
                    <div class="section-header" style="margin-bottom: 16px;">
                        <div>
                            <h2 class="panel-card-title" style="margin-bottom: 4px;">
                                <i class="fa-solid fa-fire" aria-hidden="true"></i>
                                <?php echo h(t('popular_books_title')); ?>
                            </h2>
                            <p class="section-subtitle"><?php echo h(t('popular_books_subtitle')); ?></p>
                        </div>
                    </div>

                    <?php if (empty($popularBooks)): ?>
                        <div class="empty-box"><?php echo h(t('no_popular_books')); ?></div>
                    <?php else: ?>
                        <div class="cat-dist-list">
                            <?php foreach ($popularBooks as $popBook): ?>
                                <div class="cat-dist-item">
                                    <div class="cat-dist-head">
                                        <a href="book-details.php?id=<?php echo (int) $popBook['id']; ?>" style="font-weight: 700;">
                                            <?php echo h($popBook['title']); ?>
                                        </a>
                                        <span>
                                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                            <?php echo number_format((int) $popBook['reads_count']); ?> <?php echo h(t('reads_count_label')); ?>
                                            &nbsp;|&nbsp;
                                            <i class="fa-solid fa-download" aria-hidden="true"></i>
                                            <?php echo number_format((int) $popBook['downloads_count']); ?> <?php echo h(t('downloads_count_label')); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
    <?php if (!empty($categoryStats)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const ctx = document.getElementById('categoriesChart');
                if (!ctx || typeof Chart === 'undefined') return;

                const chartFont = <?php echo isRtl() ? "'Cairo'" : "'Plus Jakarta Sans'"; ?>;

                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: <?php echo json_encode($chartLabels, JSON_UNESCAPED_UNICODE); ?>,
                        datasets: [{
                            label: <?php echo json_encode(t('chart_dataset_label'), JSON_UNESCAPED_UNICODE); ?>,
                            data: <?php echo json_encode($chartValues); ?>,
                            backgroundColor: ['#6B2135', '#B47B44', '#8B324A', '#C99663', '#4E1626'],
                            borderRadius: 10,
                            maxBarThickness: 56
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { precision: 0, font: { family: chartFont } }
                            },
                            x: {
                                ticks: { font: { family: chartFont, weight: 'bold' } }
                            }
                        }
                    }
                });
            });
        </script>
    <?php endif; ?>
</body>
</html>
