<?php

declare(strict_types=1);

const MSG_UPLOAD_DIR            = __DIR__ . '/../assets/uploads/messages/';
const MSG_UPLOAD_REL_PREFIX     = 'assets/uploads/messages/';
const MAX_MSG_IMAGE_BYTES       = 5 * 1024 * 1024; // 5 MB
const MAX_MSG_TEXT_LENGTH       = 2000;
const MSG_RATE_LIMIT_PER_MIN    = 20;
const MSG_ONLINE_THRESHOLD_SEC  = 180; // 3 minutes
const MSG_LAST_SEEN_THROTTLE    = 60;  // 1 minute

const MSG_PRIVACY_OPTIONS       = ['everyone', 'followers', 'following', 'nobody'];
const MSG_TYPES                 = ['text', 'image', 'emoji'];
const MSG_REPORT_REASONS        = ['spam', 'harassment', 'inappropriate', 'misinformation', 'other'];

/**
 * Return canonical pair [minId, maxId] for 1-to-1 conversations.
 */
function getCanonicalUserPair(int $userA, int $userB): array
{
    return $userA < $userB ? [$userA, $userB] : [$userB, $userA];
}

/**
 * Check if either user has blocked the other.
 */
function isUserBlockedBetween(PDO $pdo, int $userA, int $userB): array
{
    if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
        return ['blocked' => false, 'blocked_by_me' => false, 'blocked_by_other' => false];
    }

    $stmt = $pdo->prepare(
        'SELECT blocker_id, blocked_id
         FROM user_blocks
         WHERE (blocker_id = :a1 AND blocked_id = :b1)
            OR (blocker_id = :b2 AND blocked_id = :a2)'
    );
    $stmt->execute([
        ':a1' => $userA,
        ':b1' => $userB,
        ':b2' => $userB,
        ':a2' => $userA,
    ]);
    $rows = $stmt->fetchAll();

    $blockedByMe = false;
    $blockedByOther = false;
    foreach ($rows as $row) {
        if ((int) $row['blocker_id'] === $userA) {
            $blockedByMe = true;
        } else {
            $blockedByOther = true;
        }
    }

    return [
        'blocked'          => $blockedByMe || $blockedByOther,
        'blocked_by_me'    => $blockedByMe,
        'blocked_by_other' => $blockedByOther,
    ];
}

/**
 * Check if $senderId can message $recipientId (considers blocks, existing conversation, and privacy settings).
 */
function canMessageUser(PDO $pdo, int $senderId, int $recipientId): array
{
    if ($senderId <= 0 || $recipientId <= 0) {
        return ['allowed' => false, 'reason' => t('msg_err_user_not_found')];
    }
    if ($senderId === $recipientId) {
        return ['allowed' => false, 'reason' => t('msg_err_cannot_message_self')];
    }

    $userStmt = $pdo->prepare('SELECT id, name, message_privacy FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => $recipientId]);
    $recipient = $userStmt->fetch();
    if (!$recipient) {
        return ['allowed' => false, 'reason' => t('msg_err_user_not_found')];
    }

    $blockState = isUserBlockedBetween($pdo, $senderId, $recipientId);
    if ($blockState['blocked']) {
        $reason = $blockState['blocked_by_me']
            ? t('msg_err_you_blocked_user')
            : t('msg_err_user_blocked_you');
        return ['allowed' => false, 'reason' => $reason, 'blocked' => true];
    }

    // Existing conversations remain accessible after privacy changes (unless blocked)
    [$u1, $u2] = getCanonicalUserPair($senderId, $recipientId);
    $convStmt = $pdo->prepare(
        'SELECT id FROM conversations WHERE user_one_id = :u1 AND user_two_id = :u2 LIMIT 1'
    );
    $convStmt->execute([':u1' => $u1, ':u2' => $u2]);
    if ($convStmt->fetchColumn()) {
        return ['allowed' => true, 'existing_conversation' => true];
    }

    $privacy = (string) ($recipient['message_privacy'] ?? 'everyone');
    if ($privacy === 'everyone') {
        return ['allowed' => true, 'existing_conversation' => false];
    }

    if ($privacy === 'nobody') {
        return ['allowed' => false, 'reason' => t('msg_err_privacy_nobody')];
    }

    if ($privacy === 'followers') {
        // Sender must follow recipient
        $fStmt = $pdo->prepare(
            'SELECT 1 FROM user_follows WHERE follower_id = :sender AND following_id = :recipient LIMIT 1'
        );
        $fStmt->execute([':sender' => $senderId, ':recipient' => $recipientId]);
        if ($fStmt->fetchColumn()) {
            return ['allowed' => true, 'existing_conversation' => false];
        }
        return ['allowed' => false, 'reason' => t('msg_err_privacy_followers')];
    }

    if ($privacy === 'following') {
        // Recipient must follow sender
        $fStmt = $pdo->prepare(
            'SELECT 1 FROM user_follows WHERE follower_id = :recipient AND following_id = :sender LIMIT 1'
        );
        $fStmt->execute([':recipient' => $recipientId, ':sender' => $senderId]);
        if ($fStmt->fetchColumn()) {
            return ['allowed' => true, 'existing_conversation' => false];
        }
        return ['allowed' => false, 'reason' => t('msg_err_privacy_following')];
    }

    return ['allowed' => false, 'reason' => t('msg_err_privacy_nobody')];
}

/**
 * Get existing conversation or create a new one if allowed.
 */
function getOrCreateConversation(PDO $pdo, int $currentUserId, int $targetUserId): array
{
    $perm = canMessageUser($pdo, $currentUserId, $targetUserId);
    [$u1, $u2] = getCanonicalUserPair($currentUserId, $targetUserId);

    $existingStmt = $pdo->prepare(
        'SELECT id FROM conversations WHERE user_one_id = :u1 AND user_two_id = :u2 LIMIT 1'
    );
    $existingStmt->execute([':u1' => $u1, ':u2' => $u2]);
    $existingId = $existingStmt->fetchColumn();

    if ($existingId) {
        // Ensure participant rows exist
        $partStmt = $pdo->prepare(
            'INSERT IGNORE INTO conversation_participants (conversation_id, user_id) VALUES (:cid, :uid)'
        );
        $partStmt->execute([':cid' => (int) $existingId, ':uid' => $currentUserId]);
        $partStmt->execute([':cid' => (int) $existingId, ':uid' => $targetUserId]);

        return ['ok' => true, 'conversation_id' => (int) $existingId, 'can_send' => $perm['allowed'], 'block_reason' => $perm['reason'] ?? ''];
    }

    if (!$perm['allowed']) {
        return ['ok' => false, 'error' => $perm['reason']];
    }

    try {
        $pdo->beginTransaction();

        $insConv = $pdo->prepare(
            'INSERT INTO conversations (user_one_id, user_two_id) VALUES (:u1, :u2)'
        );
        $insConv->execute([':u1' => $u1, ':u2' => $u2]);
        $convId = (int) $pdo->lastInsertId();

        $insPart = $pdo->prepare(
            'INSERT IGNORE INTO conversation_participants (conversation_id, user_id) VALUES (:cid, :uid)'
        );
        $insPart->execute([':cid' => $convId, ':uid' => $u1]);
        $insPart->execute([':cid' => $convId, ':uid' => $u2]);

        $pdo->commit();
        return ['ok' => true, 'conversation_id' => $convId, 'can_send' => true, 'block_reason' => ''];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Handle race condition on unique pair
        $existingStmt->execute([':u1' => $u1, ':u2' => $u2]);
        $retryId = $existingStmt->fetchColumn();
        if ($retryId) {
            return ['ok' => true, 'conversation_id' => (int) $retryId, 'can_send' => true, 'block_reason' => ''];
        }
        error_log('getOrCreateConversation error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('msg_err_generic')];
    }
}

/**
 * Verify user is a participant in the conversation and return conversation details + other user info.
 */
function getConversationForUser(PDO $pdo, int $conversationId, int $userId): ?array
{
    if ($conversationId <= 0 || $userId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.user_one_id, c.user_two_id, c.last_message_id, c.last_message_at,
                cp.cleared_before_id, cp.deleted_at, cp.last_read_message_id,
                u.id AS other_id, u.name AS other_name, u.profile_picture AS other_avatar,
                u.show_online_status AS other_show_online, u.last_seen_at AS other_last_seen
         FROM conversations c
         INNER JOIN conversation_participants cp
             ON cp.conversation_id = c.id AND cp.user_id = :uid1
         INNER JOIN users u
             ON u.id = CASE WHEN c.user_one_id = :uid2 THEN c.user_two_id ELSE c.user_one_id END
         WHERE c.id = :cid
           AND (c.user_one_id = :uid3 OR c.user_two_id = :uid4)
         LIMIT 1'
    );
    $stmt->execute([
        ':uid1' => $userId,
        ':uid2' => $userId,
        ':cid'  => $conversationId,
        ':uid3' => $userId,
        ':uid4' => $userId,
    ]);

    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $blockState = isUserBlockedBetween($pdo, $userId, (int) $row['other_id']);
    $presence = getUserPresence([
        'show_online_status' => $row['other_show_online'],
        'last_seen_at'       => $row['other_last_seen'],
    ]);

    $row['blocked'] = $blockState['blocked'];
    $row['blocked_by_me'] = $blockState['blocked_by_me'];
    $row['blocked_by_other'] = $blockState['blocked_by_other'];
    $row['presence'] = $presence;

    return $row;
}

/**
 * Get inbox conversations for a user, sorted by latest message DESC, with optional username search.
 */
function getUserConversations(PDO $pdo, int $userId, string $search = '', int $limit = 50): array
{
    if ($userId <= 0) {
        return [];
    }

    $whereSearch = '';
    $params = [
        ':uid1' => $userId,
        ':uid2' => $userId,
        ':uid3' => $userId,
        ':uid4' => $userId,
        ':uid5' => $userId,
    ];

    $search = trim($search);
    if ($search !== '') {
        $whereSearch = 'AND u.name LIKE :search';
        $params[':search'] = '%' . $search . '%';
    }

    $sql = "SELECT c.id AS conversation_id,
                   c.last_message_id,
                   c.last_message_at,
                   u.id AS other_id,
                   u.name AS other_name,
                   u.profile_picture AS other_avatar,
                   u.show_online_status AS other_show_online,
                   u.last_seen_at AS other_last_seen,
                   lm.sender_id AS last_sender_id,
                   lm.message_type AS last_message_type,
                   lm.message_content AS last_message_content,
                   lm.created_at AS last_created_at,
                   (
                       SELECT COUNT(*)
                       FROM messages m
                       WHERE m.conversation_id = c.id
                         AND m.sender_id != :uid5
                         AND m.is_read = 0
                         AND (cp.cleared_before_id IS NULL OR m.id > cp.cleared_before_id)
                   ) AS unread_count
            FROM conversations c
            INNER JOIN conversation_participants cp
                ON cp.conversation_id = c.id AND cp.user_id = :uid1
            INNER JOIN users u
                ON u.id = CASE WHEN c.user_one_id = :uid2 THEN c.user_two_id ELSE c.user_one_id END
            LEFT JOIN messages lm
                ON lm.id = c.last_message_id
            WHERE (c.user_one_id = :uid3 OR c.user_two_id = :uid4)
              AND c.last_message_id IS NOT NULL
              AND (cp.deleted_at IS NULL OR c.last_message_id > COALESCE(cp.cleared_before_id, 0))
              {$whereSearch}
            ORDER BY c.last_message_at DESC, c.last_message_id DESC
            LIMIT :lim";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['presence'] = getUserPresence([
            'show_online_status' => $row['other_show_online'],
            'last_seen_at'       => $row['other_last_seen'],
        ]);
        $row['unread_count'] = (int) $row['unread_count'];
    }
    unset($row);

    return $rows;
}

/**
 * Total unread messages across all visible conversations for navbar badge.
 */
function getUnreadMessagesCount(PDO $pdo, int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM messages m
         INNER JOIN conversations c ON c.id = m.conversation_id
         INNER JOIN conversation_participants cp
             ON cp.conversation_id = c.id AND cp.user_id = :uid1
         WHERE (c.user_one_id = :uid2 OR c.user_two_id = :uid3)
           AND m.sender_id != :uid4
           AND m.is_read = 0
           AND (cp.cleared_before_id IS NULL OR m.id > cp.cleared_before_id)'
    );
    $stmt->execute([
        ':uid1' => $userId,
        ':uid2' => $userId,
        ':uid3' => $userId,
        ':uid4' => $userId,
    ]);

    return (int) $stmt->fetchColumn();
}

/**
 * Validate and store a single uploaded message image securely.
 */
function validateAndUploadMessageImage(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => t('msg_err_image_upload')];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_MSG_IMAGE_BYTES) {
        return ['ok' => false, 'error' => t('msg_err_image_size')];
    }

    $origName = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => t('msg_err_image_type')];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'error' => t('msg_err_image_upload')];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMimes[$mime]) || @getimagesize($tmpName) === false) {
        return ['ok' => false, 'error' => t('msg_err_image_invalid')];
    }

    if (!is_dir(MSG_UPLOAD_DIR)) {
        mkdir(MSG_UPLOAD_DIR, 0755, true);
    }

    $safeExt = $allowedMimes[$mime];
    $filename = bin2hex(random_bytes(16)) . '.' . $safeExt;
    $dest = MSG_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($tmpName, $dest)) {
        return ['ok' => false, 'error' => t('msg_err_image_upload')];
    }

    return ['ok' => true, 'path' => MSG_UPLOAD_REL_PREFIX . $filename];
}

/**
 * Send a text, emoji, or image message in an authorized conversation.
 */
function sendMessage(
    PDO $pdo,
    int $conversationId,
    int $senderId,
    string $messageType,
    string $content = '',
    ?array $imageFile = null
): array {
    if (!in_array($messageType, MSG_TYPES, true)) {
        return ['ok' => false, 'error' => t('msg_err_invalid_type')];
    }

    $conv = getConversationForUser($pdo, $conversationId, $senderId);
    if (!$conv) {
        return ['ok' => false, 'error' => t('msg_err_unauthorized')];
    }

    if ($conv['blocked']) {
        $reason = $conv['blocked_by_me']
            ? t('msg_err_you_blocked_user')
            : t('msg_err_user_blocked_you');
        return ['ok' => false, 'error' => $reason];
    }

    // Rate limiting
    $rateStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM messages WHERE sender_id = :uid AND created_at >= (NOW() - INTERVAL 60 SECOND)'
    );
    $rateStmt->execute([':uid' => $senderId]);
    if ((int) $rateStmt->fetchColumn() >= MSG_RATE_LIMIT_PER_MIN) {
        return ['ok' => false, 'error' => t('msg_err_rate_limit')];
    }

    $cleanContent = trim($content);
    $imagePath = null;

    if ($messageType === 'image') {
        if ($imageFile === null || ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => t('msg_err_image_required')];
        }
        $uploadRes = validateAndUploadMessageImage($imageFile);
        if (!$uploadRes['ok']) {
            return $uploadRes;
        }
        $imagePath = $uploadRes['path'];
        if (mb_strlen($cleanContent, 'UTF-8') > MAX_MSG_TEXT_LENGTH) {
            $cleanContent = mb_substr($cleanContent, 0, MAX_MSG_TEXT_LENGTH, 'UTF-8');
        }
    } elseif ($messageType === 'emoji') {
        if ($cleanContent === '' || mb_strlen($cleanContent, 'UTF-8') > 64) {
            return ['ok' => false, 'error' => t('msg_err_empty_message')];
        }
    } else {
        if ($cleanContent === '') {
            return ['ok' => false, 'error' => t('msg_err_empty_message')];
        }
        if (mb_strlen($cleanContent, 'UTF-8') > MAX_MSG_TEXT_LENGTH) {
            return ['ok' => false, 'error' => t('msg_err_message_too_long')];
        }
    }

    try {
        $pdo->beginTransaction();

        $insStmt = $pdo->prepare(
            'INSERT INTO messages (conversation_id, sender_id, message_type, message_content, image_path, is_delivered, is_read)
             VALUES (:cid, :sid, :mtype, :content, :img, 1, 0)'
        );
        $insStmt->execute([
            ':cid'     => $conversationId,
            ':sid'     => $senderId,
            ':mtype'   => $messageType,
            ':content' => $cleanContent !== '' ? $cleanContent : null,
            ':img'     => $imagePath,
        ]);
        $msgId = (int) $pdo->lastInsertId();

        $updConv = $pdo->prepare(
            'UPDATE conversations
             SET last_message_id = :mid, last_message_at = NOW()
             WHERE id = :cid'
        );
        $updConv->execute([':mid' => $msgId, ':cid' => $conversationId]);

        // Un-hide conversation for participants (cleared_before_id preserves old history cutoff)
        $updPart = $pdo->prepare(
            'UPDATE conversation_participants
             SET deleted_at = NULL
             WHERE conversation_id = :cid'
        );
        $updPart->execute([':cid' => $conversationId]);

        $pdo->commit();

        $fetchStmt = $pdo->prepare(
            'SELECT id, conversation_id, sender_id, message_type, message_content, image_path, is_delivered, is_read, read_at, created_at
             FROM messages WHERE id = :id LIMIT 1'
        );
        $fetchStmt->execute([':id' => $msgId]);
        $message = $fetchStmt->fetch();

        return ['ok' => true, 'message' => formatMessageForClient($message, $senderId)];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($imagePath !== null) {
            $full = __DIR__ . '/../' . $imagePath;
            if (is_file($full)) {
                @unlink($full);
            }
        }
        error_log('sendMessage error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('msg_err_generic')];
    }
}

/**
 * Format a DB message row into a safe client JSON payload.
 */
function formatMessageForClient(array $row, int $currentUserId): array
{
    $id = (int) $row['id'];
    $senderId = (int) $row['sender_id'];
    $type = (string) $row['message_type'];
    $status = 'sent';
    if ((int) ($row['is_read'] ?? 0) === 1) {
        $status = 'seen';
    } elseif ((int) ($row['is_delivered'] ?? 1) === 1) {
        $status = 'delivered';
    }

    return [
        'id'              => $id,
        'conversation_id' => (int) $row['conversation_id'],
        'sender_id'       => $senderId,
        'is_mine'         => $senderId === $currentUserId,
        'message_type'    => $type,
        'message_content' => (string) ($row['message_content'] ?? ''),
        'image_url'       => ($type === 'image' && !empty($row['image_path'])) ? ('message-media.php?id=' . $id) : null,
        'is_read'         => (int) ($row['is_read'] ?? 0) === 1,
        'status'          => $status,
        'created_at'      => (string) $row['created_at'],
        'time_label'      => date('H:i', strtotime((string) $row['created_at'])),
    ];
}

/**
 * Fetch messages for a conversation in chronological order (supports incremental after_id).
 */
function getConversationMessages(PDO $pdo, int $conversationId, int $userId, int $afterId = 0, int $limit = 80): array
{
    $conv = getConversationForUser($pdo, $conversationId, $userId);
    if (!$conv) {
        return ['ok' => false, 'error' => t('msg_err_unauthorized'), 'messages' => []];
    }

    $clearedBeforeId = $conv['cleared_before_id'] !== null ? (int) $conv['cleared_before_id'] : 0;
    $minId = max($afterId, $clearedBeforeId);

    if ($afterId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id, conversation_id, sender_id, message_type, message_content, image_path, is_delivered, is_read, read_at, created_at
             FROM messages
             WHERE conversation_id = :cid AND id > :min_id
             ORDER BY id ASC
             LIMIT :lim'
        );
        $stmt->bindValue(':cid', $conversationId, PDO::PARAM_INT);
        $stmt->bindValue(':min_id', $minId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } else {
        // Fetch latest N messages, then reverse into chronological order
        $stmt = $pdo->prepare(
            'SELECT id, conversation_id, sender_id, message_type, message_content, image_path, is_delivered, is_read, read_at, created_at
             FROM messages
             WHERE conversation_id = :cid AND id > :min_id
             ORDER BY id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':cid', $conversationId, PDO::PARAM_INT);
        $stmt->bindValue(':min_id', $minId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = array_reverse($stmt->fetchAll());
    }

    $formatted = [];
    foreach ($rows as $r) {
        $formatted[] = formatMessageForClient($r, $userId);
    }

    return ['ok' => true, 'messages' => $formatted];
}

/**
 * Mark incoming unread messages in a conversation as read by $userId.
 */
function markConversationAsRead(PDO $pdo, int $conversationId, int $userId): int
{
    $conv = getConversationForUser($pdo, $conversationId, $userId);
    if (!$conv) {
        return 0;
    }

    $stmt = $pdo->prepare(
        'UPDATE messages
         SET is_read = 1, is_delivered = 1, read_at = NOW()
         WHERE conversation_id = :cid
           AND sender_id != :uid
           AND is_read = 0'
    );
    $stmt->execute([':cid' => $conversationId, ':uid' => $userId]);
    $affected = $stmt->rowCount();

    if ($conv['last_message_id']) {
        $updPart = $pdo->prepare(
            'UPDATE conversation_participants
             SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), :lmid)
             WHERE conversation_id = :cid AND user_id = :uid'
        );
        $updPart->execute([
            ':lmid' => (int) $conv['last_message_id'],
            ':cid'  => $conversationId,
            ':uid'  => $userId,
        ]);
    }

    return $affected;
}

/**
 * Get read status of the user's own recent messages in a conversation (for real-time seen ticks).
 */
function getMyReadMessageIds(PDO $pdo, int $conversationId, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id FROM messages
         WHERE conversation_id = :cid AND sender_id = :uid AND is_read = 1
         ORDER BY id DESC LIMIT 100'
    );
    $stmt->execute([':cid' => $conversationId, ':uid' => $userId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Delete/hide conversation for a single user without affecting the other participant.
 */
function deleteConversationForUser(PDO $pdo, int $conversationId, int $userId): array
{
    $conv = getConversationForUser($pdo, $conversationId, $userId);
    if (!$conv) {
        return ['ok' => false, 'error' => t('msg_err_unauthorized')];
    }

    $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM messages WHERE conversation_id = :cid');
    $maxStmt->execute([':cid' => $conversationId]);
    $maxMsgId = (int) $maxStmt->fetchColumn();

    $upd = $pdo->prepare(
        'UPDATE conversation_participants
         SET deleted_at = NOW(),
             cleared_before_id = GREATEST(COALESCE(cleared_before_id, 0), :max_id)
         WHERE conversation_id = :cid AND user_id = :uid'
    );
    $upd->execute([
        ':max_id' => $maxMsgId,
        ':cid'    => $conversationId,
        ':uid'    => $userId,
    ]);

    return ['ok' => true];
}

/**
 * Block a user.
 */
function blockUser(PDO $pdo, int $blockerId, int $blockedId): array
{
    if ($blockerId <= 0 || $blockedId <= 0 || $blockerId === $blockedId) {
        return ['ok' => false, 'error' => t('msg_err_invalid_user')];
    }

    $stmt = $pdo->prepare('INSERT IGNORE INTO user_blocks (blocker_id, blocked_id) VALUES (:blocker, :blocked)');
    $stmt->execute([':blocker' => $blockerId, ':blocked' => $blockedId]);

    return ['ok' => true];
}

/**
 * Unblock a user.
 */
function unblockUser(PDO $pdo, int $blockerId, int $blockedId): array
{
    if ($blockerId <= 0 || $blockedId <= 0) {
        return ['ok' => false, 'error' => t('msg_err_invalid_user')];
    }

    $stmt = $pdo->prepare('DELETE FROM user_blocks WHERE blocker_id = :blocker AND blocked_id = :blocked');
    $stmt->execute([':blocker' => $blockerId, ':blocked' => $blockedId]);

    return ['ok' => true];
}

/**
 * List users blocked by $userId.
 */
function getBlockedUsers(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.profile_picture, ub.created_at AS blocked_at
         FROM user_blocks ub
         INNER JOIN users u ON u.id = ub.blocked_id
         WHERE ub.blocker_id = :uid
         ORDER BY ub.created_at DESC'
    );
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetchAll();
}

/**
 * Throttled update of users.last_seen_at to avoid unnecessary DB writes.
 */
function updateUserLastSeen(PDO $pdo, int $userId): void
{
    if ($userId <= 0) {
        return;
    }

    $now = time();
    $lastUpdated = (int) ($_SESSION['last_seen_updated_at'] ?? 0);
    if (($now - $lastUpdated) < MSG_LAST_SEEN_THROTTLE) {
        return;
    }

    try {
        $stmt = $pdo->prepare('UPDATE users SET last_seen_at = NOW() WHERE id = :uid');
        $stmt->execute([':uid' => $userId]);
        $_SESSION['last_seen_updated_at'] = $now;
    } catch (PDOException $e) {
        error_log('updateUserLastSeen error: ' . $e->getMessage());
    }
}

/**
 * Compute presence display data respecting user's show_online_status setting.
 */
function getUserPresence(array $userRow): array
{
    $visible = (int) ($userRow['show_online_status'] ?? 1) === 1;
    if (!$visible || empty($userRow['last_seen_at'])) {
        return [
            'visible'      => $visible,
            'is_online'    => false,
            'last_seen_at' => null,
            'status_text'  => $visible ? t('msg_status_offline') : '',
        ];
    }

    $lastTs = strtotime((string) $userRow['last_seen_at']);
    $isOnline = $lastTs !== false && (time() - $lastTs) <= MSG_ONLINE_THRESHOLD_SEC;

    return [
        'visible'      => true,
        'is_online'    => $isOnline,
        'last_seen_at' => (string) $userRow['last_seen_at'],
        'status_text'  => $isOnline
            ? t('msg_status_online')
            : (t('msg_status_last_seen') . ' ' . date('Y-m-d H:i', (int) $lastTs)),
    ];
}

/**
 * Submit a report for a conversation or specific message.
 */
function reportMessageOrConversation(
    PDO $pdo,
    int $reporterId,
    int $conversationId,
    ?int $messageId,
    string $reason,
    string $details = ''
): array {
    if (!in_array($reason, MSG_REPORT_REASONS, true)) {
        return ['ok' => false, 'error' => t('msg_err_invalid_report_reason')];
    }

    $conv = getConversationForUser($pdo, $conversationId, $reporterId);
    if (!$conv) {
        return ['ok' => false, 'error' => t('msg_err_unauthorized')];
    }

    $reportedUserId = (int) $conv['other_id'];

    if ($messageId !== null && $messageId > 0) {
        $msgStmt = $pdo->prepare(
            'SELECT id FROM messages WHERE id = :mid AND conversation_id = :cid LIMIT 1'
        );
        $msgStmt->execute([':mid' => $messageId, ':cid' => $conversationId]);
        if (!$msgStmt->fetchColumn()) {
            return ['ok' => false, 'error' => t('msg_err_message_not_found')];
        }
    } else {
        $messageId = null;
    }

    $details = trim($details);
    if (mb_strlen($details, 'UTF-8') > 1000) {
        $details = mb_substr($details, 0, 1000, 'UTF-8');
    }

    // Prevent duplicate pending reports for the same target
    $dupStmt = $pdo->prepare(
        'SELECT id FROM message_reports
         WHERE reporter_id = :rid AND conversation_id = :cid
           AND ((:mid1 IS NULL AND message_id IS NULL) OR message_id = :mid2)
           AND status = \'pending\'
         LIMIT 1'
    );
    $dupStmt->execute([
        ':rid'  => $reporterId,
        ':cid'  => $conversationId,
        ':mid1' => $messageId,
        ':mid2' => $messageId,
    ]);
    if ($dupStmt->fetchColumn()) {
        return ['ok' => false, 'error' => t('msg_err_already_reported')];
    }

    $ins = $pdo->prepare(
        'INSERT INTO message_reports (reporter_id, reported_user_id, conversation_id, message_id, reason, details)
         VALUES (:rid, :ruid, :cid, :mid, :reason, :details)'
    );
    $ins->execute([
        ':rid'     => $reporterId,
        ':ruid'    => $reportedUserId,
        ':cid'     => $conversationId,
        ':mid'     => $messageId,
        ':reason'  => $reason,
        ':details' => $details !== '' ? $details : null,
    ]);

    return ['ok' => true];
}

/**
 * Log admin moderation access/action on private messaging content.
 */
function logAdminMessagingAudit(PDO $pdo, int $adminId, string $action, string $targetType, int $targetId, string $details = ''): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details)
             VALUES (:aid, :action, :ttype, :tid, :details)'
        );
        $stmt->execute([
            ':aid'     => $adminId,
            ':action'  => $action,
            ':ttype'   => $targetType,
            ':tid'     => $targetId,
            ':details' => $details !== '' ? $details : null,
        ]);
    } catch (PDOException $e) {
        error_log('logAdminMessagingAudit error: ' . $e->getMessage());
    }
}
