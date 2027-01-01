<?php

declare(strict_types=1);

const COMMENTS_PER_PAGE = 5;

/**
 * Validates and returns a safe http(s) URL, or empty string if invalid.
 */
function sanitizePurchaseUrl(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $url : '';
}

/**
 * Fetches a book by ID and increments reads_count once per session on GET.
 */
function fetchBookDetailsAndTrackView(PDO $pdo, int $bookId): ?array
{
    if ($bookId <= 0) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT b.*, c.name AS category_name
             FROM books b
             LEFT JOIN categories c ON c.id = b.category_id
             WHERE b.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $bookId]);
        $book = $stmt->fetch() ?: null;

        if ($book && $_SERVER['REQUEST_METHOD'] === 'GET') {
            initFrontendSession();
            if (empty($_SESSION['viewed_books']) || !is_array($_SESSION['viewed_books'])) {
                $_SESSION['viewed_books'] = [];
            }
            if (empty($_SESSION['viewed_books'][$bookId])) {
                $viewStmt = $pdo->prepare('UPDATE books SET reads_count = reads_count + 1 WHERE id = :id');
                $viewStmt->execute([':id' => $bookId]);
                $_SESSION['viewed_books'][$bookId] = true;
                $book['reads_count'] = ((int) ($book['reads_count'] ?? 0)) + 1;
            }
        }

        return $book;
    } catch (PDOException $e) {
        error_log('Book details query error: ' . $e->getMessage());
        return null;
    }
}

/**
 * Checks whether a comment belongs to the given book and user.
 */
function verifyCommentOwnership(PDO $pdo, int $commentId, int $bookId, int $userId): bool
{
    $ownStmt = $pdo->prepare('SELECT user_id FROM book_comments WHERE id = :id AND book_id = :book_id LIMIT 1');
    $ownStmt->execute([':id' => $commentId, ':book_id' => $bookId]);
    $ownerId = $ownStmt->fetchColumn();
    return $ownerId !== false && (int) $ownerId === $userId;
}

/**
 * Handles POST actions (comments CRUD and book rating) for book-details.php and redirects.
 */
function handleBookDetailsPostAction(PDO $pdo, int $bookId, array $post): void
{
    $action = (string) ($post['action'] ?? '');
    $returnUrl = 'book-details.php?id=' . $bookId . '#comments-section';

    if (in_array($action, ['add_comment', 'edit_comment', 'delete_comment'], true)) {
        if (!isUserLoggedIn()) {
            setFrontendFlash('error', t('err_comment_login'));
            header('Location: login.php?redirect=' . urlencode($returnUrl));
            exit;
        }

        if (!verifyFrontendCsrfToken($post['csrf_token'] ?? '')) {
            setFrontendFlash('error', t('err_csrf'));
            header('Location: ' . $returnUrl);
            exit;
        }

        $currentUserId = (int) $_SESSION['user_id'];
        handleBookCommentAction($pdo, $bookId, $currentUserId, $action, $post);

        header('Location: ' . $returnUrl);
        exit;
    }

    if ($action === 'rate_book') {
        $ratingReturnUrl = 'book-details.php?id=' . $bookId . '&tab=rating#rating-section';

        if (!isUserLoggedIn()) {
            setFrontendFlash('error', t('err_rating_login'));
            header('Location: login.php?redirect=' . urlencode($ratingReturnUrl));
            exit;
        }

        if (!verifyFrontendCsrfToken($post['csrf_token'] ?? '')) {
            setFrontendFlash('error', t('err_csrf'));
            header('Location: ' . $ratingReturnUrl);
            exit;
        }

        handleBookRatingAction($pdo, $bookId, (int) $_SESSION['user_id'], $post);

        header('Location: ' . $ratingReturnUrl);
        exit;
    }
}

/**
 * Processes add, edit, or delete comment actions.
 */
function handleBookCommentAction(PDO $pdo, int $bookId, int $userId, string $action, array $post): void
{
    if ($action === 'add_comment') {
        $commentText = trim((string) ($post['comment'] ?? ''));
        $len = mb_strlen($commentText, 'UTF-8');

        if ($len < 2) {
            setFrontendFlash('error', t('err_comment_empty'));
            return;
        }
        if ($len > 2000) {
            setFrontendFlash('error', t('err_comment_too_long'));
            return;
        }

        try {
            $insStmt = $pdo->prepare(
                "INSERT INTO book_comments (book_id, user_id, comment, status)
                 VALUES (:book_id, :user_id, :comment, 'pending')"
            );
            $insStmt->execute([
                ':book_id' => $bookId,
                ':user_id' => $userId,
                ':comment' => $commentText,
            ]);
            setFrontendFlash('success', t('msg_comment_pending_approval'));
        } catch (Throwable $e) {
            error_log('Add comment error: ' . $e->getMessage());
            setFrontendFlash('error', t('err_comment_action'));
        }
        return;
    }

    $commentId = (int) ($post['comment_id'] ?? 0);
    if ($commentId <= 0) {
        setFrontendFlash('error', t('err_comment_not_found'));
        return;
    }

    if ($action === 'edit_comment') {
        $commentText = trim((string) ($post['comment'] ?? ''));
        $len = mb_strlen($commentText, 'UTF-8');

        if ($len < 2) {
            setFrontendFlash('error', t('err_comment_empty'));
            return;
        }
        if ($len > 2000) {
            setFrontendFlash('error', t('err_comment_too_long'));
            return;
        }

        try {
            if (!verifyCommentOwnership($pdo, $commentId, $bookId, $userId)) {
                setFrontendFlash('error', t('err_comment_not_found'));
                return;
            }
            $updStmt = $pdo->prepare(
                'UPDATE book_comments SET comment = :comment WHERE id = :id AND user_id = :user_id'
            );
            $updStmt->execute([
                ':comment' => $commentText,
                ':id'      => $commentId,
                ':user_id' => $userId,
            ]);
            setFrontendFlash('success', t('msg_comment_updated'));
        } catch (PDOException $e) {
            error_log('Edit comment error: ' . $e->getMessage());
            setFrontendFlash('error', t('err_comment_action'));
        }
        return;
    }

    if ($action === 'delete_comment') {
        try {
            if (!verifyCommentOwnership($pdo, $commentId, $bookId, $userId)) {
                setFrontendFlash('error', t('err_comment_not_found'));
                return;
            }
            $delStmt = $pdo->prepare('DELETE FROM book_comments WHERE id = :id AND user_id = :user_id');
            $delStmt->execute([':id' => $commentId, ':user_id' => $userId]);
            setFrontendFlash('success', t('msg_comment_deleted'));
        } catch (PDOException $e) {
            error_log('Delete comment error: ' . $e->getMessage());
            setFrontendFlash('error', t('err_comment_action'));
        }
    }
}

/**
 * Processes a book rating submission and awards points atomically.
 */
function handleBookRatingAction(PDO $pdo, int $bookId, int $userId, array $post): void
{
    $ratingVal = filter_var(
        $post['rating'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 5]]
    );

    if ($ratingVal === false) {
        setFrontendFlash('error', t('err_rating_invalid'));
        return;
    }

    try {
        $pdo->beginTransaction();

        $rateStmt = $pdo->prepare(
            'INSERT INTO book_ratings (book_id, user_id, rating)
             VALUES (:book_id, :user_id, :rating)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), updated_at = CURRENT_TIMESTAMP'
        );
        $rateStmt->execute([
            ':book_id' => $bookId,
            ':user_id' => $userId,
            ':rating'  => $ratingVal,
        ]);

        $pointsResult = awardRatingPoints($pdo, $userId, $bookId);
        if ($pointsResult['reason'] === 'error' || $pointsResult['reason'] === 'user_not_found') {
            throw new RuntimeException('Failed to award rating points.');
        }

        $pdo->commit();

        if ($pointsResult['awarded']) {
            setFrontendFlash('success', t('msg_rating_saved') . ' ' . t('msg_points_rating_earned'));
        } else {
            setFrontendFlash('success', t('msg_rating_saved'));
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Book rating error: ' . $e->getMessage());
        setFrontendFlash('error', t('err_rating_action'));
    }
}

/**
 * Loads all secondary data (ratings, comments, related books, lists, progress) for book-details.php.
 */
function loadBookDetailsViewData(PDO $pdo, int $bookId, ?array $book, int $commentPage): array
{
    $avgRating = 0.0;
    $totalRatings = 0;
    $userRating = 0;
    $totalComments = 0;
    $totalReviews = 0;
    $totalCommentPages = 1;
    $comments = [];
    $relatedBooks = [];

    if ($book) {
        try {
            $ratingStmt = $pdo->prepare(
                'SELECT COALESCE(AVG(rating), 0) AS avg_rating, COUNT(*) AS total_ratings
                 FROM book_ratings
                 WHERE book_id = :book_id'
            );
            $ratingStmt->execute([':book_id' => $bookId]);
            $ratingRow = $ratingStmt->fetch();
            if ($ratingRow) {
                $avgRating = round((float) $ratingRow['avg_rating'], 1);
                $totalRatings = (int) $ratingRow['total_ratings'];
            }

            if (isUserLoggedIn()) {
                $myRateStmt = $pdo->prepare(
                    'SELECT rating FROM book_ratings WHERE book_id = :book_id AND user_id = :user_id LIMIT 1'
                );
                $myRateStmt->execute([
                    ':book_id' => $bookId,
                    ':user_id' => (int) $_SESSION['user_id'],
                ]);
                $myRateVal = $myRateStmt->fetchColumn();
                if ($myRateVal !== false) {
                    $userRating = (int) $myRateVal;
                }
            }

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM book_comments WHERE book_id = :book_id AND status = 'approved'");
            $countStmt->execute([':book_id' => $bookId]);
            $totalComments = (int) $countStmt->fetchColumn();
            $totalReviews = $totalComments;

            $totalCommentPages = max(1, (int) ceil($totalComments / COMMENTS_PER_PAGE));
            if ($commentPage > $totalCommentPages) {
                $commentPage = $totalCommentPages;
            }
            $commentOffset = ($commentPage - 1) * COMMENTS_PER_PAGE;

            $cStmt = $pdo->prepare(
                "SELECT c.id, c.user_id, c.comment, c.created_at, c.updated_at,
                        u.name AS user_name, u.profile_picture AS user_avatar
                 FROM book_comments c
                 INNER JOIN users u ON u.id = c.user_id
                 WHERE c.book_id = :book_id AND c.status = 'approved'
                 ORDER BY c.created_at DESC, c.id DESC
                 LIMIT :limit OFFSET :offset"
            );
            $cStmt->bindValue(':book_id', $bookId, PDO::PARAM_INT);
            $cStmt->bindValue(':limit', COMMENTS_PER_PAGE, PDO::PARAM_INT);
            $cStmt->bindValue(':offset', $commentOffset, PDO::PARAM_INT);
            $cStmt->execute();
            $comments = $cStmt->fetchAll();

            if (!empty($book['category_id'])) {
                $relStmt = $pdo->prepare(
                    'SELECT b.id, b.title, b.author, b.description, b.cover_image, c.name AS category_name
                     FROM books b
                     LEFT JOIN categories c ON c.id = b.category_id
                     WHERE b.category_id = :category_id AND b.id != :book_id
                     ORDER BY b.id DESC
                     LIMIT 3'
                );
                $relStmt->execute([
                    ':category_id' => (int) $book['category_id'],
                    ':book_id'     => $bookId,
                ]);
                $relatedBooks = $relStmt->fetchAll();
            }
        } catch (PDOException $e) {
            error_log('Book details secondary query error: ' . $e->getMessage());
        }
    }

    $pendingListFlash = isUserLoggedIn() ? consumePendingBookListAction($pdo) : null;
    $flash = $pendingListFlash ?? getFrontendFlash();
    $csrfToken = getFrontendCsrfToken();

    $bookListStates = [
        BOOK_LIST_FAVORITE     => [],
        BOOK_LIST_WANT_TO_READ => [],
    ];
    $readingProgress = null;
    if ($book && isUserLoggedIn()) {
        $allPageBookIds = array_merge([(int) $book['id']], array_column($relatedBooks, 'id'));
        $bookListStates = getUserBookListStates($pdo, (int) $_SESSION['user_id'], $allPageBookIds);
        $readingProgress = getBookReadingProgress($pdo, (int) $_SESSION['user_id'], (int) $book['id']);
    }

    return [
        'avgRating'         => $avgRating,
        'totalRatings'      => $totalRatings,
        'userRating'        => $userRating,
        'totalComments'     => $totalComments,
        'totalReviews'      => $totalReviews,
        'commentPage'       => $commentPage,
        'totalCommentPages' => $totalCommentPages,
        'comments'          => $comments,
        'relatedBooks'      => $relatedBooks,
        'pendingListFlash'  => $pendingListFlash,
        'flash'             => $flash,
        'csrfToken'         => $csrfToken,
        'bookListCsrfToken' => $csrfToken,
        'bookListReturnUrl' => $book ? ('book-details.php?id=' . (int) $book['id']) : 'books.php',
        'bookListStates'    => $bookListStates,
        'readingProgress'   => $readingProgress,
    ];
}
