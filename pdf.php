<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reading_stats.php';

currentLang();
$isAuthorized = isUserLoggedIn() || (!empty($_SESSION['admin_id']) && is_numeric($_SESSION['admin_id']));
if (!$isAuthorized) {
    setFrontendFlash('error', t('err_pdf_login_required'));
    header('Location: login.php');
    exit;
}

$bookId = (int) ($_GET['id'] ?? 0);
if ($bookId <= 0) {
    http_response_code(404);
    exit(t('err_book_not_found'));
}

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare('SELECT title, pdf_file FROM books WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $bookId]);
    $book = $stmt->fetch();
} catch (PDOException $e) {
    error_log('PDF fetch error: ' . $e->getMessage());
    http_response_code(500);
    exit(t('err_pdf_server'));
}

if (!$book || empty($book['pdf_file'])) {
    http_response_code(404);
    exit(t('err_pdf_unavailable'));
}

$relativePath = str_replace('\\', '/', (string) $book['pdf_file']);
$fullPath = realpath(__DIR__ . '/' . ltrim($relativePath, '/'));
$pdfRoot = realpath(__DIR__ . '/assets/uploads/pdfs');

if (!$fullPath || !$pdfRoot || !str_starts_with($fullPath, $pdfRoot) || !is_file($fullPath)) {
    http_response_code(404);
    exit(t('err_pdf_missing_disk'));
}

$download = isset($_GET['download']) && $_GET['download'] === '1';

if (isUserLoggedIn()) {
    try {
        recordBookPdfActivity(
            $pdo,
            $bookId,
            (int) $_SESSION['user_id'],
            $download ? BOOK_ACTIVITY_DOWNLOAD : BOOK_ACTIVITY_VIEW
        );
    } catch (Throwable $e) {
        error_log('PDF activity tracking error: ' . $e->getMessage());
    }
}

$disposition = $download ? 'attachment' : 'inline';

if (empty($_SESSION['read_books']) || !is_array($_SESSION['read_books'])) {
    $_SESSION['read_books'] = [];
}
if (empty($_SESSION['read_books'][$bookId])) {
    try {
        $incStmt = $pdo->prepare('UPDATE books SET reads_count = reads_count + 1 WHERE id = :id');
        $incStmt->execute([':id' => $bookId]);
        $_SESSION['read_books'][$bookId] = true;
    } catch (PDOException $e) {
        error_log('PDF reads_count update error: ' . $e->getMessage());
    }
}

$safeFilename = preg_replace('/[^\p{L}\p{N}\s\-_]+/u', '', (string) $book['title']);
$safeFilename = trim((string) $safeFilename) !== '' ? trim((string) $safeFilename) : 'book-' . $bookId;

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: ' . $disposition . '; filename="' . rawurlencode($safeFilename . '.pdf') . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($fullPath);
exit;
