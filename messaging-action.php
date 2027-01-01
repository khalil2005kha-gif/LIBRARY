<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/messaging.php';

currentLang();

function sendMsgJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isUserLoggedIn()) {
    sendMsgJson([
        'ok'       => false,
        'error'    => t('err_profile_login'),
        'loginUrl' => 'login.php',
    ], 401);
}

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
updateUserLastSeen($pdo, $userId);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($method === 'POST' ? ($_POST['action'] ?? '') : ($_GET['action'] ?? ''));

if ($method === 'GET') {
    if ($action === 'unread_count') {
        sendMsgJson([
            'ok'           => true,
            'unread_total' => getUnreadMessagesCount($pdo, $userId),
        ]);
    }

    if ($action === 'poll') {
        $conversationId = isset($_GET['conversation_id']) ? (int) $_GET['conversation_id'] : 0;
        $afterId = isset($_GET['after_id']) ? (int) $_GET['after_id'] : 0;
        $search = trim((string) ($_GET['search'] ?? ''));

        $newMessages = [];
        $readMessageIds = [];
        $presence = null;
        $blockedState = null;

        if ($conversationId > 0) {
            $conv = getConversationForUser($pdo, $conversationId, $userId);
            if ($conv) {
                markConversationAsRead($pdo, $conversationId, $userId);
                $msgRes = getConversationMessages($pdo, $conversationId, $userId, $afterId, 80);
                if ($msgRes['ok']) {
                    $newMessages = $msgRes['messages'];
                }
                $readMessageIds = getMyReadMessageIds($pdo, $conversationId, $userId);
                $presence = $conv['presence'];
                $blockedState = [
                    'blocked'          => $conv['blocked'],
                    'blocked_by_me'    => $conv['blocked_by_me'],
                    'blocked_by_other' => $conv['blocked_by_other'],
                ];
            }
        }

        $conversations = getUserConversations($pdo, $userId, $search, 50);
        $inboxData = [];
        foreach ($conversations as $c) {
            $preview = '';
            if ($c['last_message_type'] === 'image') {
                $preview = t('msg_preview_image');
            } else {
                $preview = truncateText((string) ($c['last_message_content'] ?? ''), 48);
            }
            $inboxData[] = [
                'conversation_id' => (int) $c['conversation_id'],
                'other_id'        => (int) $c['other_id'],
                'other_name'      => (string) $c['other_name'],
                'other_avatar'    => frontendCoverSrc($c['other_avatar'] ?? null),
                'other_initial'   => mb_substr((string) $c['other_name'], 0, 1, 'UTF-8'),
                'is_online'       => (bool) ($c['presence']['is_online'] ?? false),
                'preview'         => $preview,
                'last_sender_id'  => (int) ($c['last_sender_id'] ?? 0),
                'time_label'      => !empty($c['last_created_at']) ? date('H:i', strtotime((string) $c['last_created_at'])) : '',
                'unread_count'    => (int) $c['unread_count'],
            ];
        }

        sendMsgJson([
            'ok'               => true,
            'new_messages'     => $newMessages,
            'read_message_ids' => $readMessageIds,
            'unread_total'     => getUnreadMessagesCount($pdo, $userId),
            'conversations'    => $inboxData,
            'presence'         => $presence,
            'blocked_state'    => $blockedState,
        ]);
    }

    sendMsgJson(['ok' => false, 'error' => t('msg_err_invalid_action')], 400);
}

if ($method !== 'POST') {
    sendMsgJson(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!verifyFrontendCsrfToken($csrfToken)) {
    sendMsgJson(['ok' => false, 'error' => t('err_csrf')], 403);
}

switch ($action) {
    case 'send_message':
        $conversationId = (int) ($_POST['conversation_id'] ?? 0);
        $messageType = (string) ($_POST['message_type'] ?? 'text');
        $content = (string) ($_POST['message_content'] ?? '');
        $imageFile = $_FILES['image'] ?? null;

        $res = sendMessage($pdo, $conversationId, $userId, $messageType, $content, $imageFile);
        if (!$res['ok']) {
            sendMsgJson($res, 400);
        }
        sendMsgJson([
            'ok'           => true,
            'message'      => $res['message'],
            'unread_total' => getUnreadMessagesCount($pdo, $userId),
        ]);

    case 'mark_read':
        $conversationId = (int) ($_POST['conversation_id'] ?? 0);
        markConversationAsRead($pdo, $conversationId, $userId);
        sendMsgJson([
            'ok'           => true,
            'unread_total' => getUnreadMessagesCount($pdo, $userId),
        ]);

    case 'block_user':
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $res = blockUser($pdo, $userId, $targetId);
        sendMsgJson($res, $res['ok'] ? 200 : 400);

    case 'unblock_user':
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $res = unblockUser($pdo, $userId, $targetId);
        sendMsgJson($res, $res['ok'] ? 200 : 400);

    case 'delete_conversation':
        $conversationId = (int) ($_POST['conversation_id'] ?? 0);
        $res = deleteConversationForUser($pdo, $conversationId, $userId);
        sendMsgJson($res, $res['ok'] ? 200 : 400);

    case 'report':
        $conversationId = (int) ($_POST['conversation_id'] ?? 0);
        $messageId = isset($_POST['message_id']) && (int) $_POST['message_id'] > 0
            ? (int) $_POST['message_id']
            : null;
        $reason = (string) ($_POST['reason'] ?? '');
        $details = (string) ($_POST['details'] ?? '');
        $res = reportMessageOrConversation($pdo, $userId, $conversationId, $messageId, $reason, $details);
        sendMsgJson($res, $res['ok'] ? 200 : 400);

    default:
        sendMsgJson(['ok' => false, 'error' => t('msg_err_invalid_action')], 400);
}
