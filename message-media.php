<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/admin/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/messaging.php';

$messageId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($messageId <= 0) {
    http_response_code(404);
    exit('Not found');
}

$isUser = isUserLoggedIn();
$isAdmin = isAdminLoggedIn();

if (!$isUser && !$isAdmin) {
    http_response_code(403);
    exit('Forbidden');
}

$pdo = getDBConnection();
$stmt = $pdo->prepare(
    'SELECT m.id, m.conversation_id, m.message_type, m.image_path,
            c.user_one_id, c.user_two_id
     FROM messages m
     INNER JOIN conversations c ON c.id = m.conversation_id
     WHERE m.id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $messageId]);
$msg = $stmt->fetch();

if (!$msg || $msg['message_type'] !== 'image' || empty($msg['image_path'])) {
    http_response_code(404);
    exit('Not found');
}

$authorized = false;
if ($isUser) {
    $uid = (int) $_SESSION['user_id'];
    if ((int) $msg['user_one_id'] === $uid || (int) $msg['user_two_id'] === $uid) {
        $authorized = true;
    }
}

if (!$authorized && $isAdmin) {
    // Admins can only view images that are part of a submitted message report
    $repStmt = $pdo->prepare(
        'SELECT id FROM message_reports WHERE conversation_id = :cid LIMIT 1'
    );
    $repStmt->execute([':cid' => (int) $msg['conversation_id']]);
    if ($repStmt->fetchColumn()) {
        $authorized = true;
        logAdminMessagingAudit(
            $pdo,
            (int) $_SESSION['admin_id'],
            'view_reported_image',
            'message',
            $messageId,
            'Viewed image attachment in reported conversation #' . (int) $msg['conversation_id']
        );
    }
}

if (!$authorized) {
    http_response_code(403);
    exit('Forbidden');
}

$relativePath = str_replace('\\', '/', (string) $msg['image_path']);
if (!str_starts_with($relativePath, MSG_UPLOAD_REL_PREFIX)) {
    http_response_code(404);
    exit('Not found');
}

$uploadsRoot = realpath(__DIR__ . '/assets/uploads/messages');
$fullPath = realpath(__DIR__ . '/' . $relativePath);

if (!$uploadsRoot || !$fullPath || !str_starts_with($fullPath, $uploadsRoot) || !is_file($fullPath)) {
    http_response_code(404);
    exit('Not found');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath) ?: 'application/octet-stream';
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    exit('Forbidden');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($fullPath);
exit;
