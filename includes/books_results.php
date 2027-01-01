<?php

$displayedCount = count($books);
$hasFilters = hasActiveBookCatalogFilters($filters);
?>

<div class="books-results-meta">
    <div class="books-results-counts">
        <span class="results-count-pill">
            <i class="fa-solid fa-books" aria-hidden="true"></i>
            <strong><?php echo number_format($totalBooks); ?></strong>
            <span><?php echo h(t('books_matching_total')); ?></span>
        </span>
        <?php if ($totalBooks > 0): ?>
            <span class="results-displayed-text">
                <?php echo h(str_replace('{count}', number_format($displayedCount), t('books_showing_count'))); ?>
            </span>
        <?php endif; ?>
    </div>

    <div class="books-active-sort-pill">
        <i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i>
        <span><?php echo h(t('books_current_sort')); ?></span>
        <strong><?php echo h($sortLabel); ?></strong>
    </div>
</div>

<?php if (empty($books)): ?>
    <div class="empty-box books-empty-state">
        <i class="fa-solid fa-magnifying-glass-minus empty-state-icon" aria-hidden="true"></i>
        <p class="empty-state-title"><?php echo h(t('books_empty_search')); ?></p>
        <?php if ($hasFilters): ?>
            <a href="books.php" class="btn btn-outline btn-sm mt-12 js-clear-books-filters">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                <span><?php echo h(t('books_clear_filters_btn')); ?></span>
            </a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="books-grid">
        <?php foreach ($books as $book): ?>
            <?php
            $coverSrc = frontendCoverSrc($book['cover_image'] ?? null);
            $avgRating = round((float) ($book['avg_rating'] ?? 0), 1);
            $ratingsCount = (int) ($book['ratings_count'] ?? 0);
            $readsCount = (int) ($book['reads_count'] ?? 0);
            ?>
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
                    <div class="book-card-top-meta">
                        <span class="book-cat-badge">
                            <?php echo !empty($book['category_name']) ? h($book['category_name']) : h(t('general_category')); ?>
                        </span>

                        <?php if ($ratingsCount > 0): ?>
                            <span class="book-card-rating-pill" title="<?php echo h(t('average_rating_label')); ?>">
                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                                <strong><?php echo h(number_format($avgRating, 1)); ?></strong>
                                <span>(<?php echo number_format($ratingsCount); ?>)</span>
                            </span>
                        <?php endif; ?>
                    </div>

                    <h2 class="book-card-title"><?php echo h($book['title']); ?></h2>
                    <p class="book-card-author"><?php echo h(t('author_prefix')); ?> <?php echo h($book['author']); ?></p>
                    <p class="book-card-desc">
                        <?php echo !empty($book['description']) ? h(truncateText($book['description'], 95)) : h(t('book_default_desc')); ?>
                    </p>

                    <div class="book-card-footer">
                        <div class="book-card-footer-main">
                            <a href="book-details.php?id=<?php echo (int) $book['id']; ?>" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                <span><?php echo h(t('view_details')); ?></span>
                            </a>
                            <?php if (!empty($book['pdf_file'])): ?>
                                <span class="pdf-tag-inline">
                                    <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                                    <span>PDF</span>
                                </span>
                            <?php endif; ?>
                            <?php if ($readsCount > 0): ?>
                                <span class="book-reads-inline" title="<?php echo h(t('books_reads_label')); ?>">
                                    <i class="fa-solid fa-book-open-reader" aria-hidden="true"></i>
                                    <span><?php echo number_format($readsCount); ?></span>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php
                        $cardBookId = (int) $book['id'];
                        require __DIR__ . '/book_card_actions.php';
                        ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination-wrap" aria-label="Pagination">
            <a href="<?php echo h($buildPageUrl(max(1, $currentPage - 1))); ?>" class="page-btn js-books-page-link <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" data-page="<?php echo max(1, $currentPage - 1); ?>">
                <?php echo h(t('pagination_prev')); ?>
            </a>

            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="<?php echo h($buildPageUrl($p)); ?>" class="page-btn js-books-page-link <?php echo $p === $currentPage ? 'active' : ''; ?>" data-page="<?php echo $p; ?>">
                    <?php echo $p; ?>
                </a>
            <?php endfor; ?>

            <a href="<?php echo h($buildPageUrl(min($totalPages, $currentPage + 1))); ?>" class="page-btn js-books-page-link <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>" data-page="<?php echo min($totalPages, $currentPage + 1); ?>">
                <?php echo h(t('pagination_next')); ?>
            </a>
        </nav>
    <?php endif; ?>
<?php endif; ?>
