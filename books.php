<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/book_lists.php';
require_once __DIR__ . '/includes/books_query.php';

currentLang();
$activeNav = 'books';
$pdo = getDBConnection();

const BOOKS_PER_PAGE = 9;

$bookDetailId = isset($_GET['book']) ? (int) $_GET['book'] : 0;
if ($bookDetailId > 0) {
    header('Location: book-details.php?id=' . $bookDetailId);
    exit;
}

$filters = normalizeBookCatalogFilters($_GET);
$isAjax = (
    strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || (isset($_GET['ajax']) && $_GET['ajax'] === '1')
);

$categories = [];
$authors = [];
$books = [];
$totalBooks = 0;
$totalPages = 1;
$currentPage = $filters['page'];
$bookListStates = [
    BOOK_LIST_FAVORITE     => [],
    BOOK_LIST_WANT_TO_READ => [],
];
$pendingListFlash = !$isAjax && isUserLoggedIn() ? consumePendingBookListAction($pdo) : null;

try {
    if (!$isAjax) {
        $categories = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC')->fetchAll();
        $authors = getAvailableBookAuthors($pdo);
    }

    $queryResult = queryBookCatalog($pdo, $filters, BOOKS_PER_PAGE);
    $books = $queryResult['books'];
    $totalBooks = $queryResult['total'];
    $currentPage = $queryResult['page'];
    $totalPages = $queryResult['total_pages'];
    $filters['page'] = $currentPage;

    if (isUserLoggedIn() && !empty($books)) {
        $bookIds = array_column($books, 'id');
        $bookListStates = getUserBookListStates($pdo, (int) $_SESSION['user_id'], $bookIds);
    }
} catch (PDOException $e) {
    error_log('Books listing error: ' . $e->getMessage());
}

$sortLabelMap = [
    'default'       => t('sort_default'),
    'newest'        => t('sort_newest'),
    'highest_rated' => t('sort_highest_rated'),
    'most_read'       => t('sort_most_read'),
    'most_downloaded' => t('sort_most_downloaded'),
    'title_asc'       => t('sort_title_asc'),
    'title_desc'    => t('sort_title_desc'),
];
$sortLabel = $sortLabelMap[$filters['sort']] ?? t('sort_default');

$buildPageUrl = static function (int $page) use ($filters): string {
    $params = buildBookCatalogQueryParams($filters, $page);
    return 'books.php' . (!empty($params) ? '?' . http_build_query($params) : '');
};

$bookListCsrfToken = getFrontendCsrfToken();
$bookListReturnUrl = $buildPageUrl($currentPage);

if ($isAjax) {
    ob_start();
    require __DIR__ . '/includes/books_results.php';
    $html = (string) ob_get_clean();

    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'ok'         => true,
        'html'       => $html,
        'total'      => $totalBooks,
        'page'       => $currentPage,
        'totalPages' => $totalPages,
        'url'        => $bookListReturnUrl,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$hasActiveFilters = hasActiveBookCatalogFilters($filters);
$flash = $pendingListFlash ?? getFrontendFlash();
$pageMetaTitle = t('nav_books');
require __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="page-banner">
            <div class="container">
                <h1 class="page-banner-title"><?php echo h(t('books_page_title')); ?></h1>
                <p class="page-banner-desc"><?php echo h(t('books_page_desc')); ?></p>
            </div>
        </section>

        <section class="page-section pt-32">
            <div class="container">
                <?php if ($flash !== null): ?>
                    <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?> mb-20" role="status">
                        <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                        <span><?php echo h($flash['message']); ?></span>
                    </div>
                <?php endif; ?>

                <form id="booksFilterForm" method="GET" action="books.php" class="advanced-filter-bar">
                    <div class="advanced-filter-top">
                        <div class="filter-search">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input
                                type="text"
                                id="booksSearchInput"
                                name="q"
                                class="form-control"
                                placeholder="<?php echo h(t('books_search_placeholder_adv')); ?>"
                                value="<?php echo h($filters['q']); ?>"
                                autocomplete="off"
                            >
                        </div>

                        <div class="advanced-filter-actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-filter" aria-hidden="true"></i>
                                <span><?php echo h(t('books_filter_btn')); ?></span>
                            </button>
                            <a
                                href="books.php"
                                id="clearBooksFiltersBtn"
                                class="btn btn-outline js-clear-books-filters <?php echo $hasActiveFilters ? '' : 'is-hidden'; ?>"
                            >
                                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                                <span><?php echo h(t('books_clear_filters_btn')); ?></span>
                            </a>
                        </div>
                    </div>

                    <div class="advanced-filter-controls">
                        <div class="filter-control-group">
                            <label for="filterCategory" class="filter-control-label">
                                <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                                <span><?php echo h(t('filter_category_label')); ?></span>
                            </label>
                            <select id="filterCategory" name="category_id" class="filter-select js-books-auto-filter">
                                <option value=""><?php echo h(t('books_all_categories')); ?></option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo (int) $cat['id']; ?>" <?php echo (int) $filters['category_id'] === (int) $cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo h($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="filter-control-group">
                            <label for="filterAuthor" class="filter-control-label">
                                <i class="fa-solid fa-pen-nib" aria-hidden="true"></i>
                                <span><?php echo h(t('filter_author_label')); ?></span>
                            </label>
                            <select id="filterAuthor" name="author" class="filter-select js-books-auto-filter">
                                <option value=""><?php echo h(t('books_all_authors')); ?></option>
                                <?php foreach ($authors as $authorName): ?>
                                    <option value="<?php echo h($authorName); ?>" <?php echo $filters['author'] === $authorName ? 'selected' : ''; ?>>
                                        <?php echo h($authorName); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="filter-control-group">
                            <label for="filterRating" class="filter-control-label">
                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                                <span><?php echo h(t('filter_rating_label')); ?></span>
                            </label>
                            <select id="filterRating" name="min_rating" class="filter-select js-books-auto-filter">
                                <option value="0" <?php echo (int) $filters['min_rating'] === 0 ? 'selected' : ''; ?>><?php echo h(t('rating_filter_all')); ?></option>
                                <option value="4" <?php echo (int) $filters['min_rating'] === 4 ? 'selected' : ''; ?>><?php echo h(t('rating_filter_4')); ?></option>
                                <option value="3" <?php echo (int) $filters['min_rating'] === 3 ? 'selected' : ''; ?>><?php echo h(t('rating_filter_3')); ?></option>
                                <option value="2" <?php echo (int) $filters['min_rating'] === 2 ? 'selected' : ''; ?>><?php echo h(t('rating_filter_2')); ?></option>
                            </select>
                        </div>

                        <div class="filter-control-group">
                            <label for="filterAvailability" class="filter-control-label">
                                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                                <span><?php echo h(t('filter_availability_label')); ?></span>
                            </label>
                            <select id="filterAvailability" name="availability" class="filter-select js-books-auto-filter">
                                <option value="all" <?php echo $filters['availability'] === 'all' ? 'selected' : ''; ?>><?php echo h(t('availability_all')); ?></option>
                                <option value="pdf" <?php echo $filters['availability'] === 'pdf' ? 'selected' : ''; ?>><?php echo h(t('availability_pdf')); ?></option>
                                <option value="no_pdf" <?php echo $filters['availability'] === 'no_pdf' ? 'selected' : ''; ?>><?php echo h(t('availability_no_pdf')); ?></option>
                            </select>
                        </div>

                        <div class="filter-control-group">
                            <label for="filterSort" class="filter-control-label">
                                <i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i>
                                <span><?php echo h(t('filter_sort_label')); ?></span>
                            </label>
                            <select id="filterSort" name="sort" class="filter-select js-books-auto-filter">
                                <option value="default" <?php echo $filters['sort'] === 'default' ? 'selected' : ''; ?>><?php echo h(t('sort_default')); ?></option>
                                <option value="newest" <?php echo $filters['sort'] === 'newest' ? 'selected' : ''; ?>><?php echo h(t('sort_newest')); ?></option>
                                <option value="highest_rated" <?php echo $filters['sort'] === 'highest_rated' ? 'selected' : ''; ?>><?php echo h(t('sort_highest_rated')); ?></option>
                                <option value="most_read" <?php echo $filters['sort'] === 'most_read' ? 'selected' : ''; ?>><?php echo h(t('sort_most_read')); ?></option>
                                <option value="most_downloaded" <?php echo $filters['sort'] === 'most_downloaded' ? 'selected' : ''; ?>><?php echo h(t('sort_most_downloaded')); ?></option>
                                <option value="title_asc" <?php echo $filters['sort'] === 'title_asc' ? 'selected' : ''; ?>><?php echo h(t('sort_title_asc')); ?></option>
                                <option value="title_desc" <?php echo $filters['sort'] === 'title_desc' ? 'selected' : ''; ?>><?php echo h(t('sort_title_desc')); ?></option>
                            </select>
                        </div>
                    </div>
                </form>

                <div id="booksResultsWrapper" class="books-results-wrapper" aria-live="polite">
                    <div id="booksLoadingOverlay" class="books-loading-overlay" hidden>
                        <div class="books-loading-spinner">
                            <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                            <span><?php echo h(t('books_loading')); ?></span>
                        </div>
                    </div>
                    <div id="booksResultsContent">
                        <?php require __DIR__ . '/includes/books_results.php'; ?>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
</body>
</html>
