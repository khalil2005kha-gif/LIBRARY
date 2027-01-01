<section class="panel-card mt-24" aria-labelledby="descriptionHeading">
    <h2 id="descriptionHeading" class="panel-card-title">
        <i class="fa-solid fa-align-<?php echo isRtl() ? 'right' : 'left'; ?>" aria-hidden="true"></i>
        <?php echo h(t('book_description_heading')); ?>
    </h2>
    <p class="book-detail-desc mb-0">
        <?php echo !empty($book['description']) ? h($book['description']) : h(t('book_no_desc')); ?>
    </p>
</section>
