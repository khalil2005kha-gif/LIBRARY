<section id="my-book-lists" class="panel-card profile-lists-card" aria-labelledby="profileListsHeading">
    <div class="profile-lists-header">
        <h2 id="profileListsHeading" class="panel-card-title mb-0">
            <i class="fa-solid fa-books" aria-hidden="true"></i>
            <?php echo h(t('profile_my_lists_heading')); ?>
        </h2>
    </div>

    <div class="profile-list-tabs" role="tablist" aria-label="<?php echo h(t('profile_my_lists_heading')); ?>">
        <button
            type="button"
            class="profile-list-tab js-profile-list-tab <?php echo $activeListTab === 'favorites' ? 'is-active' : ''; ?>"
            role="tab"
            id="tab-favorites"
            aria-selected="<?php echo $activeListTab === 'favorites' ? 'true' : 'false'; ?>"
            aria-controls="panel-favorites"
            data-tab-target="favorites"
        >
            <i class="fa-solid fa-heart" aria-hidden="true"></i>
            <span><?php echo h(t('profile_favorites_tab')); ?></span>
            <span class="profile-list-count-badge js-list-count-favorite"><?php echo number_format($listCounts[BOOK_LIST_FAVORITE]); ?></span>
        </button>

        <button
            type="button"
            class="profile-list-tab js-profile-list-tab <?php echo $activeListTab === 'reading' ? 'is-active' : ''; ?>"
            role="tab"
            id="tab-reading"
            aria-selected="<?php echo $activeListTab === 'reading' ? 'true' : 'false'; ?>"
            aria-controls="panel-reading"
            data-tab-target="reading"
        >
            <i class="fa-solid fa-bookmark" aria-hidden="true"></i>
            <span><?php echo h(t('profile_reading_list_tab')); ?></span>
            <span class="profile-list-count-badge js-list-count-want_to_read"><?php echo number_format($listCounts[BOOK_LIST_WANT_TO_READ]); ?></span>
        </button>
    </div>

    <?php
    $listPanels = [
        [
            'key'          => 'favorites',
            'list_type'    => BOOK_LIST_FAVORITE,
            'data'         => $favoritesData,
            'page_param'   => 'fav_page',
            'empty_icon'   => 'fa-regular fa-heart',
            'empty_title'  => t('profile_favorites_empty_title'),
            'empty_desc'   => t('profile_favorites_empty_desc'),
            'remove_label' => t('remove_from_favorites'),
        ],
        [
            'key'          => 'reading',
            'list_type'    => BOOK_LIST_WANT_TO_READ,
            'data'         => $readingListData,
            'page_param'   => 'read_page',
            'empty_icon'   => 'fa-regular fa-bookmark',
            'empty_title'  => t('profile_reading_empty_title'),
            'empty_desc'   => t('profile_reading_empty_desc'),
            'remove_label' => t('remove_from_reading_list'),
        ],
    ];
    ?>

    <?php foreach ($listPanels as $panel): ?>
        <?php
        $isActivePanel = $activeListTab === $panel['key'];
        $items = $panel['data']['items'];
        $panelPage = (int) $panel['data']['page'];
        $panelTotalPages = (int) $panel['data']['total_pages'];
        $panelReturnUrl = 'profile.php?list_tab=' . $panel['key'] . '&' . $panel['page_param'] . '=' . $panelPage . '#my-book-lists';
        ?>
        <div
            id="panel-<?php echo h($panel['key']); ?>"
            class="profile-list-panel js-profile-list-panel <?php echo $isActivePanel ? 'is-active' : ''; ?>"
            role="tabpanel"
            aria-labelledby="tab-<?php echo h($panel['key']); ?>"
            <?php echo $isActivePanel ? '' : 'hidden'; ?>
        >
            <?php if (empty($items)): ?>
                <div class="profile-list-empty">
                    <div class="profile-list-empty-icon" aria-hidden="true">
                        <i class="<?php echo h($panel['empty_icon']); ?>"></i>
                    </div>
                    <h3 class="profile-list-empty-title"><?php echo h($panel['empty_title']); ?></h3>
                    <p class="profile-list-empty-desc"><?php echo h($panel['empty_desc']); ?></p>
                    <a href="books.php" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                        <span><?php echo h(t('footer_browse_books')); ?></span>
                    </a>
                </div>
            <?php else: ?>
                <div class="profile-saved-books-grid">
                    <?php foreach ($items as $savedBook): ?>
                        <?php $savedCover = frontendCoverSrc($savedBook['cover_image'] ?? null); ?>
                        <article class="saved-book-card">
                            <a href="book-details.php?id=<?php echo (int) $savedBook['id']; ?>" class="saved-book-cover">
                                <?php if ($savedCover !== ''): ?>
                                    <img src="<?php echo h($savedCover); ?>" alt="<?php echo h($savedBook['title']); ?>">
                                <?php else: ?>
                                    <div class="saved-book-cover-placeholder" aria-hidden="true">
                                        <i class="fa-solid fa-book fa-2x"></i>
                                    </div>
                                <?php endif; ?>
                            </a>

                            <div class="saved-book-body">
                                <span class="book-cat-badge">
                                    <?php echo !empty($savedBook['category_name']) ? h($savedBook['category_name']) : h(t('general_category')); ?>
                                </span>
                                <h3 class="saved-book-title">
                                    <a href="book-details.php?id=<?php echo (int) $savedBook['id']; ?>">
                                        <?php echo h($savedBook['title']); ?>
                                    </a>
                                </h3>
                                <p class="saved-book-author"><?php echo h(t('author_prefix')); ?> <?php echo h($savedBook['author']); ?></p>

                                <div class="saved-book-actions">
                                    <a href="book-details.php?id=<?php echo (int) $savedBook['id']; ?>" class="btn btn-primary btn-sm">
                                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                        <span><?php echo h(t('view_details')); ?></span>
                                    </a>

                                    <form method="POST" action="book-list-action.php" class="js-profile-remove-form">
                                        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                        <input type="hidden" name="book_id" value="<?php echo (int) $savedBook['id']; ?>">
                                        <input type="hidden" name="list_type" value="<?php echo h($panel['list_type']); ?>">
                                        <input type="hidden" name="mode" value="remove">
                                        <input type="hidden" name="return_url" value="<?php echo h($panelReturnUrl); ?>">
                                        <button type="submit" class="btn btn-outline btn-sm btn-remove-list" title="<?php echo h($panel['remove_label']); ?>">
                                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                            <span><?php echo h(t('profile_remove_book_btn')); ?></span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($panelTotalPages > 1): ?>
                    <nav class="pagination-wrap" aria-label="<?php echo h($panel['key']); ?> pagination">
                        <?php
                        $buildListPageUrl = static function (int $p) use ($panel, $favPage, $readPage): string {
                            $query = [
                                'list_tab' => $panel['key'],
                                'fav_page' => $panel['page_param'] === 'fav_page' ? $p : $favPage,
                                'read_page' => $panel['page_param'] === 'read_page' ? $p : $readPage,
                            ];
                            return 'profile.php?' . http_build_query($query) . '#my-book-lists';
                        };
                        ?>
                        <a href="<?php echo h($buildListPageUrl(max(1, $panelPage - 1))); ?>" class="page-btn <?php echo $panelPage <= 1 ? 'disabled' : ''; ?>">
                            <?php echo h(t('pagination_prev')); ?>
                        </a>
                        <?php for ($lp = 1; $lp <= $panelTotalPages; $lp++): ?>
                            <a href="<?php echo h($buildListPageUrl($lp)); ?>" class="page-btn <?php echo $lp === $panelPage ? 'active' : ''; ?>">
                                <?php echo $lp; ?>
                            </a>
                        <?php endfor; ?>
                        <a href="<?php echo h($buildListPageUrl(min($panelTotalPages, $panelPage + 1))); ?>" class="page-btn <?php echo $panelPage >= $panelTotalPages ? 'disabled' : ''; ?>">
                            <?php echo h(t('pagination_next')); ?>
                        </a>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
