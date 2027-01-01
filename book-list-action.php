<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/book_lists.php';

currentLang();

$isAjax = (
    strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
);

function sendBookListJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        sendBookListJson(405, ['ok' => false, 'message' => t('err_book_list_invalid')]);
    }
    header('Location: books.php');
    exit;
}

$bookId = (int) ($_POST['book_id'] ?? 0);
$listType = trim((string) ($_POST['list_type'] ?? ''));
$mode = trim((string) ($_POST['mode'] ?? 'toggle'));
$defaultReturn = $bookId > 0 ? 'book-details.php?id=' . $bookId : 'books.php';
$returnUrl = resolveSafeBookListReturnUrl((string) ($_POST['return_url'] ?? ''), $defaultReturn);

if (!isUserLoggedIn()) {
    storePendingBookListAction($bookId, $listType);
    setFrontendFlash('error', t('err_book_list_login'));
    $loginUrl = 'login.php?redirect=' . urlencode($returnUrl);

    if ($isAjax) {
        sendBookListJson(401, [
            'ok'            => false,
            'auth_required' => true,
            'login_url'     => $loginUrl,
            'message'       => t('err_book_list_login'),
        ]);
    }

    header('Location: ' . $loginUrl);
    exit;
}

if (!verifyFrontendCsrfToken($_POST['csrf_token'] ?? '')) {
    if ($isAjax) {
        sendBookListJson(403, [
            'ok'      => false,
            'message' => t('err_csrf'),
        ]);
    }

    setFrontendFlash('error', t('err_csrf'));
    header('Location: ' . $returnUrl);
    exit;
}

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
$result = updateUserBookList($pdo, $userId, $bookId, $listType, $mode);

if ($isAjax) {
    $status = $result['ok'] ? 200 : 400;
    $counts = getUserBookListCounts($pdo, $userId);
    sendBookListJson($status, [
        'ok'        => $result['ok'],
        'saved'     => $result['saved'],
        'action'    => $result['action'],
        'book_id'   => $bookId,
        'list_type' => $listType,
        'message'   => $result['message'],
        'counts'    => $counts,
    ]);
}

setFrontendFlash($result['ok'] ? 'success' : 'error', $result['message']);
header('Location: ' . $returnUrl);
exit;
