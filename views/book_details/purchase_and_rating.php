<?php
$priceRaw = $book['price'] ?? null;
$hasPrice = $priceRaw !== null && $priceRaw !== '' && is_numeric((string) $priceRaw);
$currency = trim((string) ($book['currency'] ?? 'USD'));
$purchaseLocation = trim((string) ($book['purchase_location'] ?? ''));
$purchaseUrl = sanitizePurchaseUrl($book['purchase_url'] ?? null);
?>

<div class="book-details-secondary-grid">
    <section class="panel-card" aria-labelledby="purchaseHeading">
        <h2 id="purchaseHeading" class="panel-card-title">
            <i class="fa-solid fa-tag" aria-hidden="true"></i>
            <?php echo h(t('purchase_info_heading')); ?>
        </h2>

        <div class="purchase-info-list">
            <div class="purchase-info-row">
                <span class="purchase-info-label"><?php echo h(t('price_label')); ?></span>
                <strong class="purchase-info-value">
                    <?php if ($hasPrice): ?>
                        <?php echo h(number_format((float) $priceRaw, 2)); ?> <?php echo h($currency !== '' ? $currency : 'USD'); ?>
                    <?php else: ?>
                        <?php echo h(t('price_not_specified')); ?>
                    <?php endif; ?>
                </strong>
            </div>

            <div class="purchase-info-row">
                <span class="purchase-info-label"><?php echo h(t('purchase_location_label')); ?></span>
                <strong class="purchase-info-value">
                    <?php echo $purchaseLocation !== '' ? h($purchaseLocation) : h(t('purchase_not_specified')); ?>
                </strong>
            </div>
        </div>

        <?php if ($purchaseUrl !== ''): ?>
            <div class="mt-20">
                <a href="<?php echo h($purchaseUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                    <span><?php echo h(t('buy_book_btn')); ?></span>
                </a>
            </div>
        <?php endif; ?>

        <?php
        $bookSourceUrl = sanitizePurchaseUrl($book['source_url'] ?? null);
        $bookLicenseInfo = trim((string) ($book['license_info'] ?? ''));
        if ($bookSourceUrl !== '' || $bookLicenseInfo !== ''):
        ?>
            <hr style="margin:18px 0; border:0; border-top:1px solid #e2e8f0;">
            <h3 class="panel-card-title" style="font-size:1rem; margin-bottom:10px;">
                <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
                <?php echo h(t('doc_source_heading')); ?>
            </h3>
            <div class="purchase-info-list">
                <?php if ($bookLicenseInfo !== ''): ?>
                    <div class="purchase-info-row">
                        <span class="purchase-info-label"><?php echo h(t('doc_license_label')); ?></span>
                        <strong class="purchase-info-value"><?php echo h($bookLicenseInfo); ?></strong>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($bookSourceUrl !== ''): ?>
                <div class="mt-12">
                    <a href="<?php echo h($bookSourceUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        <span><?php echo h(t('doc_open_source_btn')); ?></span>
                    </a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section id="rating-section" class="panel-card" aria-labelledby="ratingsSummaryHeading">
        <h2 id="ratingsSummaryHeading" class="panel-card-title">
            <i class="fa-solid fa-star" aria-hidden="true"></i>
            <?php echo h(t('ratings_summary_heading')); ?>
        </h2>

        <?php if ($flash !== null && ($_GET['tab'] ?? '') === 'rating'): ?>
            <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                <span><?php echo h($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <div class="rating-summary-box">
            <div class="rating-big-score">
                <?php echo $totalRatings > 0 ? h(number_format($avgRating, 1)) : '0.0'; ?>
                <span>/ 5</span>
            </div>
            <div class="rating-stars-static rating-stars-lg" aria-hidden="true">
                <?php
                $roundedStars = (int) round($avgRating);
                for ($s = 1; $s <= 5; $s++):
                    $filled = $s <= $roundedStars;
                ?>
                    <i class="fa-<?php echo $filled ? 'solid' : 'regular'; ?> fa-star <?php echo $filled ? 'star-filled' : 'star-empty'; ?>"></i>
                <?php endfor; ?>
            </div>
            <p class="rating-summary-meta">
                <?php echo (int) $totalRatings; ?> <?php echo h(t('reviews_count_label')); ?>
            </p>
        </div>

        <div class="rating-form-wrap">
            <?php if (isUserLoggedIn()): ?>
                <form method="POST" action="book-details.php?id=<?php echo (int) $bookId; ?>" class="rating-form">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                    <input type="hidden" name="action" value="rate_book">
                    <input type="hidden" name="book_id" value="<?php echo (int) $bookId; ?>">

                    <span class="rating-input-label"><?php echo h(t('your_rating_label')); ?></span>

                    <div class="star-rating-input" role="radiogroup" aria-label="<?php echo h(t('your_rating_label')); ?>">
                        <?php for ($star = 5; $star >= 1; $star--): ?>
                            <?php $starText = $star . ' ' . ($star === 1 ? t('star_label_singular') : t('star_label_plural')); ?>
                            <input
                                type="radio"
                                id="rateStar<?php echo $star; ?>"
                                name="rating"
                                value="<?php echo $star; ?>"
                                <?php echo $userRating === $star ? 'checked' : ''; ?>
                                required
                            >
                            <label for="rateStar<?php echo $star; ?>" title="<?php echo h($starText); ?>" aria-label="<?php echo h($starText); ?>">
                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                            </label>
                        <?php endfor; ?>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-star" aria-hidden="true"></i>
                        <span><?php echo h($userRating > 0 ? t('update_rating_btn') : t('submit_rating_btn')); ?></span>
                    </button>
                </form>
            <?php else: ?>
                <?php $rateLoginUrl = 'login.php?redirect=' . urlencode('book-details.php?id=' . $bookId . '#rating-section'); ?>
                <div class="alert-box alert-info mb-0" role="status">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    <div>
                        <?php echo h(t('rating_login_notice')); ?>
                        <a href="<?php echo h($rateLoginUrl); ?>" class="inline-alert-link"><?php echo h(t('nav_login')); ?></a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
