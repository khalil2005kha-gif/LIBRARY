<section class="panel-card">
    <h2 class="panel-card-title">
        <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
        <?php echo h(t('profile_recent_reads_title')); ?>
    </h2>
    <p class="section-subtitle" style="margin-bottom: 16px;">
        <?php echo h(t('profile_recent_reads_subtitle')); ?>
    </p>

    <?php if (empty($recentReadingHistory)): ?>
        <div class="empty-box"><?php echo h(t('profile_recent_reads_empty')); ?></div>
    <?php else: ?>
        <div class="profile-saved-books-grid">
            <?php foreach ($recentReadingHistory as $historyBook): ?>
                <?php $histCover = frontendCoverSrc($historyBook['cover_image'] ?? null); ?>
                <article class="saved-book-card">
                    <a href="book-details.php?id=<?php echo (int) $historyBook['id']; ?>" class="saved-book-cover">
                        <?php if ($histCover !== ''): ?>
                            <img src="<?php echo h($histCover); ?>" alt="<?php echo h($historyBook['title']); ?>">
                        <?php else: ?>
                            <div class="saved-book-cover-placeholder" aria-hidden="true">
                                <i class="fa-solid fa-book fa-2x"></i>
                            </div>
                        <?php endif; ?>
                    </a>

                    <div class="saved-book-body">
                        <span class="book-cat-badge">
                            <?php echo !empty($historyBook['category_name']) ? h($historyBook['category_name']) : h(t('general_category')); ?>
                        </span>
                        <h3 class="saved-book-title">
                            <a href="book-details.php?id=<?php echo (int) $historyBook['id']; ?>">
                                <?php echo h($historyBook['title']); ?>
                            </a>
                        </h3>
                        <p class="saved-book-author"><?php echo h(t('author_prefix')); ?> <?php echo h($historyBook['author']); ?></p>
                        <p class="saved-book-author">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i> <?php echo (int) $historyBook['user_views']; ?>
                            &nbsp;|&nbsp;
                            <i class="fa-solid fa-download" aria-hidden="true"></i> <?php echo (int) $historyBook['user_downloads']; ?>
                            <?php if ((int) $historyBook['current_page'] > 0): ?>
                                &nbsp;|&nbsp;
                                <i class="fa-solid fa-bookmark" aria-hidden="true"></i>
                                <?php
                                if ((int) $historyBook['total_pages'] > 0) {
                                    echo h(str_replace(
                                        ['{page}', '{total}'],
                                        [(string) $historyBook['current_page'], (string) $historyBook['total_pages']],
                                        t('reading_progress_of')
                                    ));
                                } else {
                                    echo h(str_replace('{page}', (string) $historyBook['current_page'], t('reading_progress_label')));
                                }
                                ?>
                            <?php endif; ?>
                        </p>
                        <div class="saved-book-actions">
                            <a href="reader.php?id=<?php echo (int) $historyBook['id']; ?>" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-book-open-reader" aria-hidden="true"></i>
                                <span><?php echo h(t('continue_reading_btn')); ?></span>
                            </a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
