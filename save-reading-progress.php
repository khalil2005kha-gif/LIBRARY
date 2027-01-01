<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reading_stats.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!isUserLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($payload)) {
    $payload = $_POST;
}

$csrf = (string) ($payload['csrf_token'] ?? '');
if (!verifyFrontendCsrfToken($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$bookId = (int) ($payload['book_id'] ?? 0);
$currentPage = (int) ($payload['current_page'] ?? 0);
$totalPages = (int) ($payload['total_pages'] ?? 0);

if ($bookId <= 0 || $currentPage < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid parameters']);
    exit;
}

try {
    $pdo = getDBConnection();
    $saved = saveBookReadingProgress($pdo, (int) $_SESSION['user_id'], $bookId, $currentPage, $totalPages);
    echo json_encode(['ok' => $saved]);
} catch (Throwable $e) {
    error_log('save-reading-progress error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Server error']);
}
