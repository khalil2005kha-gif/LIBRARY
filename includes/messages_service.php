<?php

declare(strict_types=1);

/**
 * Loads all data required to render messages.php for the authenticated user.
 */
function loadMessagesPageData(PDO $pdo, int $userId, array $query): array
{
    $targetUserId = isset($query['user_id']) ? (int) $query['user_id'] : 0;
    $activeConvId = isset($query['c']) ? (int) $query['c'] : 0;
    $searchQuery = trim((string) ($query['q'] ?? ''));

    $startError = '';
    if ($targetUserId > 0) {
        $startRes = getOrCreateConversation($pdo, $userId, $targetUserId);
        if ($startRes['ok']) {
            $activeConvId = (int) $startRes['conversation_id'];
        } else {
            $startError = (string) $startRes['error'];
        }
    }

    $activeConv = null;
    $initialMessages = [];
    if ($activeConvId > 0) {
        $activeConv = getConversationForUser($pdo, $activeConvId, $userId);
        if ($activeConv) {
            markConversationAsRead($pdo, $activeConvId, $userId);
            $msgRes = getConversationMessages($pdo, $activeConvId, $userId, 0, 80);
            if ($msgRes['ok']) {
                $initialMessages = $msgRes['messages'];
            }
        } else {
            $activeConvId = 0;
            $startError = t('msg_err_unauthorized');
        }
    }

    $lastMessageId = 0;
    if (!empty($initialMessages)) {
        $lastMessageId = (int) end($initialMessages)['id'];
    }

    return [
        'searchQuery'     => $searchQuery,
        'activeConvId'    => $activeConvId,
        'activeConv'      => $activeConv,
        'initialMessages' => $initialMessages,
        'startError'      => $startError,
        'conversations'   => getUserConversations($pdo, $userId, $searchQuery, 50),
        'csrfToken'       => getFrontendCsrfToken(),
        'flash'           => getFrontendFlash(),
        'lastMessageId'   => $lastMessageId,
    ];
}

/**
 * Returns translated UI strings passed to assets/js/messaging.js.
 */
function getMessagingJsTranslations(): array
{
    return [
        'preview_image'           => t('msg_preview_image'),
        'status_online'           => t('msg_status_online'),
        'status_offline'          => t('msg_status_offline'),
        'empty_inbox'             => t('msg_empty_inbox'),
        'empty_search'            => t('msg_empty_search'),
        'empty_chat'              => t('msg_empty_chat'),
        'err_generic'             => t('msg_err_generic'),
        'err_image_type'          => t('msg_err_image_type'),
        'err_image_size'          => t('msg_err_image_size'),
        'confirm_block'           => t('msg_confirm_block'),
        'confirm_unblock'         => t('msg_confirm_unblock'),
        'confirm_delete'          => t('msg_confirm_delete'),
        'block_btn'               => t('msg_action_block'),
        'unblock_btn'             => t('msg_action_unblock'),
        'blocked_by_me_notice'    => t('msg_blocked_by_me_notice'),
        'blocked_by_other_notice' => t('msg_blocked_by_other_notice'),
        'report_submitted'        => t('msg_report_submitted'),
        'report_title_conv'       => t('msg_report_modal_title_conv'),
        'report_title_msg'        => t('msg_report_modal_title_msg'),
        'report_action'           => t('msg_action_report_msg'),
        'sending'                 => t('msg_sending'),
        'tick_sent'               => t('msg_status_sent'),
        'tick_delivered'          => t('msg_status_delivered'),
        'tick_seen'               => t('msg_status_seen'),
    ];
}
