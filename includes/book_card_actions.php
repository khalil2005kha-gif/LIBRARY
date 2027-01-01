<?php

$cardBookId = (int) ($cardBookId ?? 0);
if ($cardBookId <= 0) {
    return;
}

$isFav = !empty($bookListStates[BOOK_LIST_FAVORITE][$cardBookId]);
$isWant = !empty($bookListStates[BOOK_LIST_WANT_TO_READ][$cardBookId]);

$favLabel = $isFav ? t('remove_from_favorites') : t('add_to_favorites');
$wantLabel = $isWant ? t('remove_from_reading_list') : t('add_to_reading_list');
?>
<div class="book-card-list-actions" role="group" aria-label="<?php echo h(t('book_list_actions_aria')); ?>">
    <form method="POST" action="book-list-action.php" class="js-book-list-form">
        <input type="hidden" name="csrf_token" value="<?php echo h($bookListCsrfToken); ?>">
        <input type="hidden" name="book_id" value="<?php echo $cardBookId; ?>">
        <input type="hidden" name="list_type" value="<?php echo h(BOOK_LIST_FAVORITE); ?>">
        <input type="hidden" name="return_url" value="<?php echo h($bookListReturnUrl); ?>">
        <button
            type="submit"
            class="book-list-icon-btn is-favorite <?php echo $isFav ? 'is-active' : ''; ?>"
            title="<?php echo h($favLabel); ?>"
            aria-label="<?php echo h($favLabel); ?>"
            aria-pressed="<?php echo $isFav ? 'true' : 'false'; ?>"
            data-book-id="<?php echo $cardBookId; ?>"
            data-list-type="<?php echo h(BOOK_LIST_FAVORITE); ?>"
            data-label-add="<?php echo h(t('add_to_favorites')); ?>"
            data-label-remove="<?php echo h(t('remove_from_favorites')); ?>"
        >
            <i class="<?php echo $isFav ? 'fa-solid' : 'fa-regular'; ?> fa-heart" aria-hidden="true"></i>
        </button>
    </form>

    <form method="POST" action="book-list-action.php" class="js-book-list-form">
        <input type="hidden" name="csrf_token" value="<?php echo h($bookListCsrfToken); ?>">
        <input type="hidden" name="book_id" value="<?php echo $cardBookId; ?>">
        <input type="hidden" name="list_type" value="<?php echo h(BOOK_LIST_WANT_TO_READ); ?>">
        <input type="hidden" name="return_url" value="<?php echo h($bookListReturnUrl); ?>">
        <button
            type="submit"
            class="book-list-icon-btn is-bookmark <?php echo $isWant ? 'is-active' : ''; ?>"
            title="<?php echo h($wantLabel); ?>"
            aria-label="<?php echo h($wantLabel); ?>"
            aria-pressed="<?php echo $isWant ? 'true' : 'false'; ?>"
            data-book-id="<?php echo $cardBookId; ?>"
            data-list-type="<?php echo h(BOOK_LIST_WANT_TO_READ); ?>"
            data-label-add="<?php echo h(t('add_to_reading_list')); ?>"
            data-label-remove="<?php echo h(t('remove_from_reading_list')); ?>"
        >
            <i class="<?php echo $isWant ? 'fa-solid' : 'fa-regular'; ?> fa-bookmark" aria-hidden="true"></i>
        </button>
    </form>
</div>
