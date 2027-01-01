<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/points.php';
require_once __DIR__ . '/includes/reading_stats.php';
require_once __DIR__ . '/includes/book_lists.php';
require_once __DIR__ . '/includes/book_details_service.php';

currentLang();
$activeNav = 'books';
$pdo = getDBConnection();

$bookId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['book_id'] ?? 0);
$commentPage = max(1, (int) ($_GET['cpage'] ?? 1));

$book = fetchBookDetailsAndTrackView($pdo, $bookId);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $book) {
    handleBookDetailsPostAction($pdo, $bookId, $_POST);
}

$viewData = loadBookDetailsViewData($pdo, $bookId, $book, $commentPage);
extract($viewData, EXTR_SKIP);

if (!$book) {
    http_response_code(404);
}

$pageMetaTitle = $book ? (string) $book['title'] : t('book_details_page_title');
require __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="page-section">
            <div class="container">
                <div class="mb-20">
                    <a href="books.php" class="btn btn-outline btn-sm">
                        <i class="fa-solid fa-arrow-<?php echo isRtl() ? 'right' : 'left'; ?>" aria-hidden="true"></i>
                        <span><?php echo h(t('back_to_books')); ?></span>
                    </a>
                </div>

                <?php if ($flash !== null && empty($_GET['tab']) && $pendingListFlash !== null): ?>
                    <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?> mb-20" role="status">
                        <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                        <span><?php echo h($flash['message']); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!$book): ?>
                    <div class="empty-box"><?php echo h(t('book_not_found')); ?></div>
                <?php else: ?>
                    <?php require __DIR__ . '/views/book_details/hero_card.php'; ?>
                    <?php require __DIR__ . '/views/book_details/purchase_and_rating.php'; ?>
                    <?php require __DIR__ . '/views/book_details/description_card.php'; ?>
                    <?php require __DIR__ . '/views/book_details/comments_section.php'; ?>
                    <?php require __DIR__ . '/views/book_details/related_books.php'; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
