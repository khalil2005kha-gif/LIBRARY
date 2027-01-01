<?php
$coverSrc = frontendCoverSrc($book['cover_image'] ?? null);
$reviewsDisplayCount = max($totalRatings, $totalReviews);
?>

<article class="book-detail-card">
    <div class="book-detail-cover">
        <?php if ($coverSrc !== ''): ?>
            <img src="<?php echo h($coverSrc); ?>" alt="<?php echo h($book['title']); ?>">
        <?php else: ?>
            <i class="fa-solid fa-book fa-4x" aria-hidden="true"></i>
        <?php endif; ?>
    </div>

    <div class="book-detail-main">
        <span class="book-cat-badge">
            <?php echo !empty($book['category_name']) ? h($book['category_name']) : h(t('general_category')); ?>
        </span>

        <h1 class="book-detail-title"><?php echo h($book['title']); ?></h1>

        <div class="book-detail-meta">
            <span>
                <i class="fa-solid fa-pen-nib" aria-hidden="true"></i>
                <?php echo h(t('author_prefix')); ?> <?php echo h($book['author']); ?>
            </span>
            <?php if (!empty($book['publication_date'])): ?>
                <span>
                    <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                    <?php echo h(t('publication_date_label')); ?> <?php echo h((string) $book['publication_date']); ?>
                </span>
            <?php elseif (!empty($book['created_at'])): ?>
                <span>
                    <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                    <?php echo h(t('publication_date_label')); ?> <?php echo h(date('Y-m-d', strtotime((string) $book['created_at']))); ?>
                </span>
            <?php endif; ?>
            <?php if (!empty($book['language'])): ?>
                <span>
                    <i class="fa-solid fa-language" aria-hidden="true"></i>
                    <?php echo h($book['language'] === 'ar' ? t('doc_lang_ar') : t('doc_lang_en')); ?>
                </span>
            <?php endif; ?>
            <?php if (!empty($book['page_count'])): ?>
                <span>
                    <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
                    <?php echo (int) $book['page_count']; ?> <?php echo h(t('doc_pages_label')); ?>
                </span>
            <?php endif; ?>
            <span>
                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                <?php echo !empty($book['pdf_file']) ? h(t('pdf_available')) : h(t('pdf_unavailable')); ?>
            </span>
            <span>
                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                <?php echo number_format((int) ($book['reads_count'] ?? 0)); ?> <?php echo h(t('reads_count_label')); ?>
            </span>
            <span>
                <i class="fa-solid fa-download" aria-hidden="true"></i>
                <?php echo number_format((int) ($book['downloads_count'] ?? 0)); ?> <?php echo h(t('downloads_count_label')); ?>
            </span>
        </div>

        <div class="book-rating-inline" aria-label="<?php echo h(t('average_rating_label')); ?>">
            <div class="rating-stars-static" aria-hidden="true">
                <?php
                $roundedStars = (int) round($avgRating);
                for ($s = 1; $s <= 5; $s++):
                    $filled = $s <= $roundedStars;
                ?>
                    <i class="fa-<?php echo $filled ? 'solid' : 'regular'; ?> fa-star <?php echo $filled ? 'star-filled' : 'star-empty'; ?>"></i>
                <?php endfor; ?>
            </div>
            <span class="rating-score-text">
                <?php echo $totalRatings > 0 ? h(number_format($avgRating, 1) . ' / 5') : h(t('no_ratings_yet')); ?>
            </span>
            <span class="rating-count-text">
                (<?php echo (int) $reviewsDisplayCount; ?> <?php echo h(t('reviews_count_label')); ?>)
            </span>
        </div>

        <?php
        $detailBookId = (int) $book['id'];
        $isDetailFav = !empty($bookListStates[BOOK_LIST_FAVORITE][$detailBookId]);
        $isDetailWant = !empty($bookListStates[BOOK_LIST_WANT_TO_READ][$detailBookId]);
        ?>
        <div class="book-detail-list-actions" role="group" aria-label="<?php echo h(t('book_list_actions_aria')); ?>">
            <form method="POST" action="book-list-action.php" class="js-book-list-form">
                <input type="hidden" name="csrf_token" value="<?php echo h($bookListCsrfToken); ?>">
                <input type="hidden" name="book_id" value="<?php echo $detailBookId; ?>">
                <input type="hidden" name="list_type" value="<?php echo h(BOOK_LIST_FAVORITE); ?>">
                <input type="hidden" name="return_url" value="<?php echo h($bookListReturnUrl); ?>">
                <button
                    type="submit"
                    class="btn btn-list-action is-favorite <?php echo $isDetailFav ? 'is-active' : ''; ?>"
                    aria-pressed="<?php echo $isDetailFav ? 'true' : 'false'; ?>"
                    data-book-id="<?php echo $detailBookId; ?>"
                    data-list-type="<?php echo h(BOOK_LIST_FAVORITE); ?>"
                    data-label-add="<?php echo h(t('add_to_favorites')); ?>"
                    data-label-remove="<?php echo h(t('in_favorites')); ?>"
                >
                    <i class="<?php echo $isDetailFav ? 'fa-solid' : 'fa-regular'; ?> fa-heart" aria-hidden="true"></i>
                    <span><?php echo h($isDetailFav ? t('in_favorites') : t('add_to_favorites')); ?></span>
                </button>
            </form>

            <form method="POST" action="book-list-action.php" class="js-book-list-form">
                <input type="hidden" name="csrf_token" value="<?php echo h($bookListCsrfToken); ?>">
                <input type="hidden" name="book_id" value="<?php echo $detailBookId; ?>">
                <input type="hidden" name="list_type" value="<?php echo h(BOOK_LIST_WANT_TO_READ); ?>">
                <input type="hidden" name="return_url" value="<?php echo h($bookListReturnUrl); ?>">
                <button
                    type="submit"
                    class="btn btn-list-action is-bookmark <?php echo $isDetailWant ? 'is-active' : ''; ?>"
                    aria-pressed="<?php echo $isDetailWant ? 'true' : 'false'; ?>"
                    data-book-id="<?php echo $detailBookId; ?>"
                    data-list-type="<?php echo h(BOOK_LIST_WANT_TO_READ); ?>"
                    data-label-add="<?php echo h(t('add_to_reading_list')); ?>"
                    data-label-remove="<?php echo h(t('in_reading_list')); ?>"
                >
                    <i class="<?php echo $isDetailWant ? 'fa-solid' : 'fa-regular'; ?> fa-bookmark" aria-hidden="true"></i>
                    <span><?php echo h($isDetailWant ? t('in_reading_list') : t('add_to_reading_list')); ?></span>
                </button>
            </form>
        </div>

        <?php if (!empty($book['pdf_file'])): ?>
            <?php if (isUserLoggedIn()): ?>
                <?php if ($readingProgress !== null): ?>
                    <p style="margin: 0 0 10px; font-size: 0.9rem; color: #6B2135; font-weight: 600;">
                        <i class="fa-solid fa-bookmark" aria-hidden="true"></i>
                        <?php
                        if ($readingProgress['total_pages'] > 0) {
                            echo h(str_replace(
                                ['{page}', '{total}'],
                                [(string) $readingProgress['current_page'], (string) $readingProgress['total_pages']],
                                t('reading_progress_of')
                            ));
                        } else {
                            echo h(str_replace('{page}', (string) $readingProgress['current_page'], t('reading_progress_label')));
                        }
                        ?>
                    </p>
                <?php endif; ?>
                <div class="book-detail-actions">
                    <a href="reader.php?id=<?php echo (int) $book['id']; ?>" class="btn btn-primary">
                        <i class="fa-solid fa-book-open-reader" aria-hidden="true"></i>
                        <span><?php echo h($readingProgress !== null ? t('continue_reading_btn') : t('read_pdf')); ?></span>
                    </a>
                    <a href="pdf.php?id=<?php echo (int) $book['id']; ?>" target="_blank" rel="noopener" class="btn btn-outline">
                        <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                        <span>PDF</span>
                    </a>
                    <a href="pdf.php?id=<?php echo (int) $book['id']; ?>&download=1" class="btn btn-outline">
                        <i class="fa-solid fa-download" aria-hidden="true"></i>
                        <span><?php echo h(t('download_pdf')); ?></span>
                    </a>
                </div>
            <?php else: ?>
                <div class="alert-box alert-info" role="status">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <div>
                        <?php echo h(t('pdf_login_notice_prefix')); ?>
                        <a href="login.php" class="inline-alert-link"><?php echo h(t('pdf_login_link')); ?></a>
                        <?php echo h(t('pdf_or')); ?>
                        <a href="register.php" class="inline-alert-link"><?php echo h(t('pdf_register_link')); ?></a>
                        <?php echo h(t('pdf_login_notice_suffix')); ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</article>
