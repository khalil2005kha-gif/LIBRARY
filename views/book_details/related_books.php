<?php if (!empty($relatedBooks)): ?>
    <section id="related-books-section" class="mt-24" aria-labelledby="relatedBooksHeading">
        <div class="section-header">
            <div>
                <h2 id="relatedBooksHeading" class="section-title"><?php echo h(t('related_books_heading')); ?></h2>
            </div>
        </div>

        <div class="books-grid">
            <?php foreach ($relatedBooks as $relBook): ?>
                <?php $relCover = frontendCoverSrc($relBook['cover_image'] ?? null); ?>
                <article class="book-card">
                    <div class="book-card-cover">
                        <?php if ($relCover !== ''): ?>
                            <img src="<?php echo h($relCover); ?>" alt="<?php echo h($relBook['title']); ?>">
                        <?php else: ?>
                            <div class="book-card-cover-placeholder" aria-hidden="true">
                                <i class="fa-solid fa-book fa-3x"></i>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="book-card-body">
                        <span class="book-cat-badge">
                            <?php echo !empty($relBook['category_name']) ? h($relBook['category_name']) : h(t('general_category')); ?>
                        </span>
                        <h3 class="book-card-title"><?php echo h($relBook['title']); ?></h3>
                        <p class="book-card-author"><?php echo h(t('author_prefix')); ?> <?php echo h($relBook['author']); ?></p>
                        <p class="book-card-desc">
                            <?php echo !empty($relBook['description']) ? h(truncateText($relBook['description'], 95)) : h(t('book_default_desc')); ?>
                        </p>
                        <div class="book-card-footer">
                            <a href="book-details.php?id=<?php echo (int) $relBook['id']; ?>" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                <span><?php echo h(t('view_details')); ?></span>
                            </a>
                            <?php
                            $cardBookId = (int) $relBook['id'];
                            require dirname(__DIR__, 2) . '/includes/book_card_actions.php';
                            ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
