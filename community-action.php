<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/community.php';

currentLang();

$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
);

function sendCommunityJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function redirectCommunityBack(string $fallback = 'community.php'): never
{
    $returnUrl = trim((string) ($_POST['return_url'] ?? ''));
    if ($returnUrl === '' || str_contains($returnUrl, '://') || str_starts_with($returnUrl, '//')) {
        $returnUrl = $fallback;
    }
    header('Location: ' . $returnUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        sendCommunityJson(['ok' => false, 'error' => 'Method not allowed'], 405);
    }
    header('Location: community.php');
    exit;
}

if (!isUserLoggedIn()) {
    if ($isAjax) {
        sendCommunityJson([
            'ok'       => false,
            'error'    => t('err_profile_login'),
            'loginUrl' => 'login.php',
        ], 401);
    }
    setFrontendFlash('error', t('err_profile_login'));
    header('Location: login.php');
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!verifyFrontendCsrfToken($csrfToken)) {
    if ($isAjax) {
        sendCommunityJson(['ok' => false, 'error' => t('err_csrf')], 403);
    }
    setFrontendFlash('error', t('err_csrf'));
    redirectCommunityBack();
}

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
$action = (string) ($_POST['action'] ?? '');

switch ($action) {
    case 'react':
        $postId = (int) ($_POST['post_id'] ?? 0);
        $reactionType = (string) ($_POST['reaction_type'] ?? '');
        $res = togglePostReaction($pdo, $postId, $userId, $reactionType);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        if (!$res['ok']) {
            setFrontendFlash('error', $res['error']);
        }
        redirectCommunityBack('post-details.php?id=' . $postId);

    case 'save':
        $postId = (int) ($_POST['post_id'] ?? 0);
        $res = toggleSavedPost($pdo, $postId, $userId);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        setFrontendFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? ($res['is_saved'] ? t('community_post_saved_msg') : t('community_post_unsaved_msg')) : $res['error']);
        redirectCommunityBack('post-details.php?id=' . $postId);

    case 'follow':
        $targetUserId = (int) ($_POST['user_id'] ?? 0);
        $res = toggleUserFollow($pdo, $userId, $targetUserId);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        if (!$res['ok']) {
            setFrontendFlash('error', $res['error']);
        }
        redirectCommunityBack('user-profile.php?id=' . $targetUserId);

    case 'add_comment':
        $postId = (int) ($_POST['post_id'] ?? 0);
        $parentId = isset($_POST['parent_id']) && (int) $_POST['parent_id'] > 0 ? (int) $_POST['parent_id'] : null;
        $content = (string) ($_POST['content'] ?? '');
        $res = addPostComment($pdo, $postId, $userId, $content, $parentId);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        if ($res['ok']) {
            $msg = t('community_comment_added');
            if (($res['points_awarded'] ?? 0) > 0) {
                $msg .= ' (+' . (int) $res['points_awarded'] . ' ' . t('points_unit') . ')';
            }
            setFrontendFlash('success', $msg);
        } else {
            setFrontendFlash('error', $res['error']);
        }
        redirectCommunityBack('post-details.php?id=' . $postId . '#comments');

    case 'edit_comment':
        $commentId = (int) ($_POST['comment_id'] ?? 0);
        $postId = (int) ($_POST['post_id'] ?? 0);
        $content = (string) ($_POST['content'] ?? '');
        $res = updatePostComment($pdo, $commentId, $userId, $content);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        setFrontendFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? t('community_comment_updated') : $res['error']);
        redirectCommunityBack('post-details.php?id=' . $postId . '#comments');

    case 'delete_comment':
        $commentId = (int) ($_POST['comment_id'] ?? 0);
        $postId = (int) ($_POST['post_id'] ?? 0);
        $res = deletePostComment($pdo, $commentId, $userId, false);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        setFrontendFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? t('community_comment_deleted') : $res['error']);
        redirectCommunityBack('post-details.php?id=' . $postId . '#comments');

    case 'delete_post':
        $postId = (int) ($_POST['post_id'] ?? 0);
        $res = deleteCommunityPost($pdo, $postId, $userId, false);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        setFrontendFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? t('community_post_deleted') : $res['error']);
        redirectCommunityBack('community.php');

    case 'report_post':
        $postId = (int) ($_POST['post_id'] ?? 0);
        $reason = (string) ($_POST['reason'] ?? '');
        $details = (string) ($_POST['details'] ?? '');
        $res = reportCommunityPost($pdo, $postId, $userId, $reason, $details);
        if ($isAjax) {
            sendCommunityJson($res, $res['ok'] ? 200 : 400);
        }
        setFrontendFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? t('community_report_submitted') : $res['error']);
        redirectCommunityBack('post-details.php?id=' . $postId);

    default:
        if ($isAjax) {
            sendCommunityJson(['ok' => false, 'error' => 'Invalid action'], 400);
        }
        redirectCommunityBack();
}
