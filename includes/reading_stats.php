<?php

declare(strict_types=1);

const BOOK_ACTIVITY_VIEW     = 'view';
const BOOK_ACTIVITY_DOWNLOAD = 'download';
const BOOK_ACTIVITY_COOLDOWN_MINUTES = 30;

function recordBookPdfActivity(
    PDO $pdo,
    int $bookId,
    int $userId,
    string $actionType,
    int $cooldownMinutes = BOOK_ACTIVITY_COOLDOWN_MINUTES
): bool {
    if ($bookId <= 0 || $userId <= 0) {
        return false;
    }

    if (!in_array($actionType, [BOOK_ACTIVITY_VIEW, BOOK_ACTIVITY_DOWNLOAD], true)) {
        return false;
    }

    $cooldownSeconds = max(60, $cooldownMinutes * 60);
    $sessionKey = $bookId . ':' . $actionType;
    $now = time();

    if (
        isset($_SESSION['book_activity_cooldown'][$sessionKey])
        && ($now - (int) $_SESSION['book_activity_cooldown'][$sessionKey]) < $cooldownSeconds
    ) {
        return false;
    }

    $cutoff = date('Y-m-d H:i:s', $now - $cooldownSeconds);
    $startedTransaction = false;

    try {

        $checkStmt = $pdo->prepare(
            'SELECT id
             FROM book_activity_logs
             WHERE user_id = :user_id
               AND book_id = :book_id
               AND action_type = :action_type
               AND created_at >= :cutoff
             LIMIT 1'
        );
        $checkStmt->execute([
            ':user_id'     => $userId,
            ':book_id'     => $bookId,
            ':action_type' => $actionType,
            ':cutoff'      => $cutoff,
        ]);

        if ($checkStmt->fetchColumn() !== false) {
            $_SESSION['book_activity_cooldown'][$sessionKey] = $now;
            return false;
        }

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        $insStmt = $pdo->prepare(
            'INSERT INTO book_activity_logs (book_id, user_id, action_type)
             VALUES (:book_id, :user_id, :action_type)'
        );
        $insStmt->execute([
            ':book_id'     => $bookId,
            ':user_id'     => $userId,
            ':action_type' => $actionType,
        ]);

        $column = $actionType === BOOK_ACTIVITY_DOWNLOAD ? 'downloads_count' : 'reads_count';
        $updStmt = $pdo->prepare("UPDATE books SET {$column} = {$column} + 1 WHERE id = :book_id");
        $updStmt->execute([':book_id' => $bookId]);

        if ($startedTransaction) {
            $pdo->commit();
        }

        $_SESSION['book_activity_cooldown'][$sessionKey] = $now;
        return true;
    } catch (Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('recordBookPdfActivity error: ' . $e->getMessage());
        return false;
    }
}

function getPopularBooks(PDO $pdo, int $limit = 6): array
{
    $limit = max(1, min(20, $limit));

    $stmt = $pdo->prepare(
        'SELECT
            b.id,
            b.title,
            b.author,
            b.cover_image,
            b.reads_count,
            b.downloads_count,
            c.name AS category_name,
            COALESCE(r.avg_rating, 0) AS avg_rating,
            COALESCE(r.ratings_count, 0) AS ratings_count
         FROM books b
         LEFT JOIN categories c ON c.id = b.category_id
         LEFT JOIN (
            SELECT book_id, AVG(rating) AS avg_rating, COUNT(*) AS ratings_count
            FROM book_ratings
            GROUP BY book_id
         ) r ON r.book_id = b.id
         WHERE (b.reads_count + b.downloads_count) > 0
         ORDER BY (b.reads_count + b.downloads_count) DESC, b.reads_count DESC, b.id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function getLibraryReadingTotals(PDO $pdo): array
{
    $row = $pdo->query(
        'SELECT
            COALESCE(SUM(reads_count), 0) AS total_reads,
            COALESCE(SUM(downloads_count), 0) AS total_downloads
         FROM books'
    )->fetch();

    return [
        'total_reads'     => (int) ($row['total_reads'] ?? 0),
        'total_downloads' => (int) ($row['total_downloads'] ?? 0),
    ];
}

function getUserReadingTotals(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return ['reads_count' => 0, 'downloads_count' => 0, 'unique_books_count' => 0];
    }

    $stmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN action_type = 'view' THEN 1 ELSE 0 END) AS reads_count,
            SUM(CASE WHEN action_type = 'download' THEN 1 ELSE 0 END) AS downloads_count,
            COUNT(DISTINCT book_id) AS unique_books_count
         FROM book_activity_logs
         WHERE user_id = :user_id"
    );
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch();

    return [
        'reads_count'        => (int) ($row['reads_count'] ?? 0),
        'downloads_count'    => (int) ($row['downloads_count'] ?? 0),
        'unique_books_count' => (int) ($row['unique_books_count'] ?? 0),
    ];
}

function getUserRecentReadingHistory(PDO $pdo, int $userId, int $limit = 6): array
{
    if ($userId <= 0) {
        return [];
    }

    $limit = max(1, min(20, $limit));

    $stmt = $pdo->prepare(
        'SELECT
            b.id,
            b.title,
            b.author,
            b.cover_image,
            c.name AS category_name,
            MAX(l.created_at) AS last_activity_at,
            SUM(CASE WHEN l.action_type = \'view\' THEN 1 ELSE 0 END) AS user_views,
            SUM(CASE WHEN l.action_type = \'download\' THEN 1 ELSE 0 END) AS user_downloads,
            COALESCE(p.current_page, 0) AS current_page,
            COALESCE(p.total_pages, 0) AS total_pages
         FROM book_activity_logs l
         INNER JOIN books b ON b.id = l.book_id
         LEFT JOIN categories c ON c.id = b.category_id
         LEFT JOIN book_reading_progress p ON p.book_id = b.id AND p.user_id = l.user_id
         WHERE l.user_id = :user_id
         GROUP BY b.id, b.title, b.author, b.cover_image, c.name, p.current_page, p.total_pages
         ORDER BY last_activity_at DESC, b.id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function saveBookReadingProgress(
    PDO $pdo,
    int $userId,
    int $bookId,
    int $currentPage,
    int $totalPages = 0
): bool {
    if ($userId <= 0 || $bookId <= 0 || $currentPage < 1) {
        return false;
    }

    $totalPages = max(0, $totalPages);
    if ($totalPages > 0 && $currentPage > $totalPages) {
        $currentPage = $totalPages;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO book_reading_progress (user_id, book_id, current_page, total_pages)
             VALUES (:user_id, :book_id, :current_page, :total_pages)
             ON DUPLICATE KEY UPDATE
                current_page = VALUES(current_page),
                total_pages = CASE WHEN VALUES(total_pages) > 0 THEN VALUES(total_pages) ELSE total_pages END,
                updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            ':user_id'      => $userId,
            ':book_id'      => $bookId,
            ':current_page' => $currentPage,
            ':total_pages'  => $totalPages,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('saveBookReadingProgress error: ' . $e->getMessage());
        return false;
    }
}

function getBookReadingProgress(PDO $pdo, int $userId, int $bookId): ?array
{
    if ($userId <= 0 || $bookId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT current_page, total_pages, updated_at
         FROM book_reading_progress
         WHERE user_id = :user_id AND book_id = :book_id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $userId, ':book_id' => $bookId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'current_page' => (int) $row['current_page'],
        'total_pages'  => (int) $row['total_pages'],
        'updated_at'   => (string) $row['updated_at'],
    ];
}
