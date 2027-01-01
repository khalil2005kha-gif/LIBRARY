<?php

declare(strict_types=1);

const BOOK_LIST_FAVORITE = 'favorite';
const BOOK_LIST_WANT_TO_READ = 'want_to_read';

function isValidBookListType(string $listType): bool
{
    return in_array($listType, [BOOK_LIST_FAVORITE, BOOK_LIST_WANT_TO_READ], true);
}

function resolveSafeBookListReturnUrl(string $rawUrl, string $fallback = 'books.php'): string
{
    $rawUrl = trim($rawUrl);
    if ($rawUrl === '' || preg_match('/[\r\n]/', $rawUrl)) {
        return $fallback;
    }
    if (preg_match('#^(?:https?:)?//#i', $rawUrl) || str_starts_with($rawUrl, '\\')) {
        return $fallback;
    }
    if (!preg_match('/^[a-zA-Z0-9_\-\/\.]+(?:\?[a-zA-Z0-9_\-=&%+\.]*)?(?:#[a-zA-Z0-9_\-]*)?$/', $rawUrl)) {
        return $fallback;
    }
    return $rawUrl;
}

function bookExistsInLibrary(PDO $pdo, int $bookId): bool
{
    if ($bookId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM books WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $bookId]);
    return (bool) $stmt->fetchColumn();
}

function getUserBookListStates(PDO $pdo, int $userId, array $bookIds): array
{
    $result = [
        BOOK_LIST_FAVORITE     => [],
        BOOK_LIST_WANT_TO_READ => [],
    ];

    if ($userId <= 0) {
        return $result;
    }

    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $bookIds), static fn (int $id): bool => $id > 0)));
    if (empty($cleanIds)) {
        return $result;
    }

    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $sql = "SELECT book_id, list_type
            FROM user_book_lists
            WHERE user_id = ? AND book_id IN ({$placeholders})";

    $stmt = $pdo->prepare($sql);
    $params = array_merge([$userId], $cleanIds);
    $stmt->execute($params);

    foreach ($stmt->fetchAll() as $row) {
        $bId = (int) $row['book_id'];
        $type = (string) $row['list_type'];
        if (isset($result[$type])) {
            $result[$type][$bId] = true;
        }
    }

    return $result;
}

function updateUserBookList(PDO $pdo, int $userId, int $bookId, string $listType, string $mode = 'toggle'): array
{
    if ($userId <= 0) {
        return [
            'ok'      => false,
            'saved'   => false,
            'action'  => 'error',
            'message' => t('err_book_list_login'),
        ];
    }

    if ($bookId <= 0 || !isValidBookListType($listType) || !in_array($mode, ['toggle', 'add', 'remove'], true)) {
        return [
            'ok'      => false,
            'saved'   => false,
            'action'  => 'error',
            'message' => t('err_book_list_invalid'),
        ];
    }

    if (!bookExistsInLibrary($pdo, $bookId)) {
        return [
            'ok'      => false,
            'saved'   => false,
            'action'  => 'error',
            'message' => t('book_not_found'),
        ];
    }

    try {
        $existsStmt = $pdo->prepare(
            'SELECT id FROM user_book_lists
             WHERE user_id = :user_id AND book_id = :book_id AND list_type = :list_type
             LIMIT 1'
        );
        $existsStmt->execute([
            ':user_id'   => $userId,
            ':book_id'   => $bookId,
            ':list_type' => $listType,
        ]);
        $existingId = $existsStmt->fetchColumn();
        $isCurrentlySaved = $existingId !== false;

        if ($mode === 'remove' || ($mode === 'toggle' && $isCurrentlySaved)) {
            if ($isCurrentlySaved) {
                $delStmt = $pdo->prepare(
                    'DELETE FROM user_book_lists
                     WHERE user_id = :user_id AND book_id = :book_id AND list_type = :list_type'
                );
                $delStmt->execute([
                    ':user_id'   => $userId,
                    ':book_id'   => $bookId,
                    ':list_type' => $listType,
                ]);
            }

            $msgKey = $listType === BOOK_LIST_FAVORITE ? 'msg_favorite_removed' : 'msg_reading_list_removed';
            return [
                'ok'      => true,
                'saved'   => false,
                'action'  => 'removed',
                'message' => t($msgKey),
            ];
        }

        if (!$isCurrentlySaved) {

            $insStmt = $pdo->prepare(
                'INSERT IGNORE INTO user_book_lists (user_id, book_id, list_type)
                 VALUES (:user_id, :book_id, :list_type)'
            );
            $insStmt->execute([
                ':user_id'   => $userId,
                ':book_id'   => $bookId,
                ':list_type' => $listType,
            ]);
        }

        $msgKey = $listType === BOOK_LIST_FAVORITE ? 'msg_favorite_added' : 'msg_reading_list_added';
        return [
            'ok'      => true,
            'saved'   => true,
            'action'  => 'added',
            'message' => t($msgKey),
        ];
    } catch (PDOException $e) {
        error_log('Book list update error: ' . $e->getMessage());
        return [
            'ok'      => false,
            'saved'   => false,
            'action'  => 'error',
            'message' => t('err_book_list_action'),
        ];
    }
}

function getUserBookListCounts(PDO $pdo, int $userId): array
{
    $counts = [
        BOOK_LIST_FAVORITE     => 0,
        BOOK_LIST_WANT_TO_READ => 0,
    ];

    if ($userId <= 0) {
        return $counts;
    }

    $stmt = $pdo->prepare(
        'SELECT list_type, COUNT(*) AS total
         FROM user_book_lists
         WHERE user_id = :user_id
         GROUP BY list_type'
    );
    $stmt->execute([':user_id' => $userId]);

    foreach ($stmt->fetchAll() as $row) {
        $type = (string) $row['list_type'];
        if (isset($counts[$type])) {
            $counts[$type] = (int) $row['total'];
        }
    }

    return $counts;
}

function getUserBookListItems(PDO $pdo, int $userId, string $listType, int $page = 1, int $perPage = 6): array
{
    if ($userId <= 0 || !isValidBookListType($listType)) {
        return ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1];
    }

    $perPage = max(1, min(24, $perPage));
    $page = max(1, $page);

    $countStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM user_book_lists ubl
         INNER JOIN books b ON b.id = ubl.book_id
         WHERE ubl.user_id = :user_id AND ubl.list_type = :list_type'
    );
    $countStmt->execute([
        ':user_id'   => $userId,
        ':list_type' => $listType,
    ]);
    $total = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT b.id, b.title, b.author, b.cover_image, c.name AS category_name, ubl.created_at AS saved_at
         FROM user_book_lists ubl
         INNER JOIN books b ON b.id = ubl.book_id
         LEFT JOIN categories c ON c.id = b.category_id
         WHERE ubl.user_id = :user_id AND ubl.list_type = :list_type
         ORDER BY ubl.created_at DESC, ubl.id DESC
         LIMIT :limit OFFSET :offset'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':list_type', $listType, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items'       => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
    ];
}

function storePendingBookListAction(int $bookId, string $listType): void
{
    initFrontendSession();
    if ($bookId > 0 && isValidBookListType($listType)) {
        $_SESSION['pending_book_list_action'] = [
            'book_id'   => $bookId,
            'list_type' => $listType,
        ];
    }
}

function consumePendingBookListAction(PDO $pdo): ?array
{
    initFrontendSession();
    if (!isUserLoggedIn() || empty($_SESSION['pending_book_list_action']) || !is_array($_SESSION['pending_book_list_action'])) {
        return null;
    }

    $pending = $_SESSION['pending_book_list_action'];
    unset($_SESSION['pending_book_list_action']);

    $bookId = (int) ($pending['book_id'] ?? 0);
    $listType = (string) ($pending['list_type'] ?? '');
    if ($bookId <= 0 || !isValidBookListType($listType)) {
        return null;
    }

    $res = updateUserBookList($pdo, (int) $_SESSION['user_id'], $bookId, $listType, 'add');
    return [
        'type'    => $res['ok'] ? 'success' : 'error',
        'message' => $res['message'],
    ];
}
