<!-- Active Chat Pane -->
<section class="messaging-chat-pane" aria-label="<?php echo h(t('msg_chat_area')); ?>">
    <?php if (!$activeConv): ?>
        <div class="chat-no-selection">
            <div class="chat-no-selection-icon">
                <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
            </div>
            <h2><?php echo h(t('msg_select_conv_title')); ?></h2>
            <p><?php echo h(t('msg_select_conv_desc')); ?></p>
        </div>
    <?php else: ?>
        <?php
        $otherId = (int) $activeConv['other_id'];
        $otherName = (string) $activeConv['other_name'];
        $otherAvatar = frontendCoverSrc($activeConv['other_avatar'] ?? null);
        $otherInitial = mb_substr($otherName, 0, 1, 'UTF-8');
        $presence = $activeConv['presence'];
        $isBlocked = (bool) $activeConv['blocked'];
        $blockedByMe = (bool) $activeConv['blocked_by_me'];
        $blockedByOther = (bool) $activeConv['blocked_by_other'];
        ?>
        <header class="chat-header">
            <div class="chat-header-user">
                <a href="messages.php" class="chat-back-btn" aria-label="<?php echo h(t('msg_back_to_inbox')); ?>">
                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </a>
                <a href="user-profile.php?id=<?php echo $otherId; ?>" class="chat-header-avatar">
                    <?php if ($otherAvatar !== ''): ?>
                        <img src="<?php echo h($otherAvatar); ?>" alt="<?php echo h($otherName); ?>">
                    <?php else: ?>
                        <span><?php echo h($otherInitial); ?></span>
                    <?php endif; ?>
                    <span id="chatHeaderDot" class="presence-dot <?php echo $presence['is_online'] ? 'online' : 'hidden'; ?>"></span>
                </a>
                <div class="chat-header-meta">
                    <a href="user-profile.php?id=<?php echo $otherId; ?>" class="chat-header-name">
                        <?php echo h($otherName); ?>
                    </a>
                    <span id="chatPresenceText" class="chat-header-status <?php echo $presence['is_online'] ? 'is-online' : ''; ?>">
                        <?php echo h($presence['status_text']); ?>
                    </span>
                </div>
            </div>

            <div class="chat-header-actions">
                <button type="button"
                        id="chatBlockBtn"
                        class="btn btn-outline btn-sm"
                        data-user-id="<?php echo $otherId; ?>"
                        data-blocked="<?php echo $blockedByMe ? '1' : '0'; ?>">
                    <i class="fa-solid <?php echo $blockedByMe ? 'fa-unlock' : 'fa-ban'; ?>" aria-hidden="true"></i>
                    <span><?php echo h($blockedByMe ? t('msg_action_unblock') : t('msg_action_block')); ?></span>
                </button>

                <button type="button"
                        id="chatReportConvBtn"
                        class="btn btn-outline btn-sm"
                        title="<?php echo h(t('msg_action_report_conv')); ?>">
                    <i class="fa-regular fa-flag" aria-hidden="true"></i>
                    <span class="hide-on-xs"><?php echo h(t('msg_action_report_conv')); ?></span>
                </button>

                <button type="button"
                        id="chatDeleteConvBtn"
                        class="btn btn-outline-danger btn-sm"
                        title="<?php echo h(t('msg_action_delete_conv')); ?>">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                    <span class="hide-on-xs"><?php echo h(t('msg_action_delete_conv')); ?></span>
                </button>
            </div>
        </header>

        <!-- Messages History -->
        <div class="chat-messages-area" id="chatMessagesArea">
            <?php if (empty($initialMessages)): ?>
                <div class="chat-empty-state" id="chatEmptyState">
                    <i class="fa-regular fa-hand-wave" aria-hidden="true"></i>
                    <p><?php echo h(t('msg_empty_chat')); ?></p>
                </div>
            <?php else: ?>
                <?php foreach ($initialMessages as $msg): ?>
                    <?php
                    $isMine = (bool) $msg['is_mine'];
                    $mType = (string) $msg['message_type'];
                    $statusClass = $msg['status'] === 'seen' ? 'is-seen' : '';
                    $statusTitle = $msg['status'] === 'seen'
                        ? t('msg_status_seen')
                        : ($msg['status'] === 'delivered' ? t('msg_status_delivered') : t('msg_status_sent'));
                    ?>
                    <div class="chat-msg-row <?php echo $isMine ? 'is-mine' : 'is-theirs'; ?>"
                         data-message-id="<?php echo (int) $msg['id']; ?>">
                        <div class="chat-bubble <?php echo $mType === 'emoji' ? 'is-emoji-only' : ''; ?>">
                            <?php if ($mType === 'image' && !empty($msg['image_url'])): ?>
                                <button type="button"
                                        class="chat-image-trigger"
                                        data-image-src="<?php echo h((string) $msg['image_url']); ?>">
                                    <img src="<?php echo h((string) $msg['image_url']); ?>"
                                         alt="<?php echo h(t('msg_image_alt')); ?>"
                                         loading="lazy">
                                </button>
                                <?php if ($msg['message_content'] !== ''): ?>
                                    <p class="chat-bubble-text"><?php echo nl2br(h((string) $msg['message_content'])); ?></p>
                                <?php endif; ?>
                            <?php elseif ($mType === 'emoji'): ?>
                                <div class="chat-emoji-large"><?php echo h((string) $msg['message_content']); ?></div>
                            <?php else: ?>
                                <p class="chat-bubble-text"><?php echo nl2br(h((string) $msg['message_content'])); ?></p>
                            <?php endif; ?>

                            <div class="chat-bubble-meta">
                                <span class="chat-bubble-time"><?php echo h((string) $msg['time_label']); ?></span>
                                <?php if ($isMine): ?>
                                    <span class="chat-read-tick <?php echo $statusClass; ?>"
                                          title="<?php echo h($statusTitle); ?>">
                                        <i class="fa-solid <?php echo $msg['status'] === 'sent' ? 'fa-check' : 'fa-check-double'; ?>" aria-hidden="true"></i>
                                    </span>
                                <?php else: ?>
                                    <button type="button"
                                            class="chat-msg-report-btn"
                                            data-message-id="<?php echo (int) $msg['id']; ?>"
                                            title="<?php echo h(t('msg_action_report_msg')); ?>">
                                        <i class="fa-regular fa-flag" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Error / Block Banner -->
        <div id="chatErrorBanner" class="chat-error-banner hidden" role="alert"></div>

        <div id="chatBlockedBanner" class="chat-blocked-banner <?php echo $isBlocked ? '' : 'hidden'; ?>">
            <i class="fa-solid fa-ban" aria-hidden="true"></i>
            <span id="chatBlockedText">
                <?php echo h($blockedByMe ? t('msg_blocked_by_me_notice') : ($blockedByOther ? t('msg_blocked_by_other_notice') : '')); ?>
            </span>
        </div>

        <!-- Image Preview Strip -->
        <div id="chatImagePreviewBar" class="chat-image-preview-bar hidden">
            <div class="chat-preview-thumb-wrap">
                <img id="chatImagePreviewImg" src="" alt="">
                <button type="button" id="chatClearImageBtn" class="chat-clear-image-btn" aria-label="<?php echo h(t('msg_remove_image')); ?>">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <span id="chatImagePreviewName" class="chat-preview-name"></span>
        </div>

        <!-- Composer -->
        <form id="chatComposerForm" class="chat-composer <?php echo $isBlocked ? 'is-disabled' : ''; ?>" enctype="multipart/form-data">
            <input type="file"
                   id="chatImageInput"
                   name="image"
                   accept="image/jpeg,image/png,image/webp"
                   class="sr-only">

            <div class="chat-emoji-wrap">
                <button type="button"
                        id="chatEmojiToggle"
                        class="chat-tool-btn"
                        title="<?php echo h(t('msg_emoji_btn')); ?>"
                        <?php echo $isBlocked ? 'disabled' : ''; ?>>
                    <i class="fa-regular fa-face-smile" aria-hidden="true"></i>
                </button>
                <div id="chatEmojiPicker" class="chat-emoji-picker hidden" role="dialog" aria-label="<?php echo h(t('msg_emoji_btn')); ?>">
                    <?php
                    $emojis = ['😀','😂','😍','🥰','😊','🙏','👍','👏','❤️','🔥','✨','📚','📖','🎉','🤝','😢','😮','🤔','👌','💯'];
                    foreach ($emojis as $em):
                    ?>
                        <button type="button" class="emoji-pick-btn" data-emoji="<?php echo h($em); ?>"><?php echo h($em); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <button type="button"
                    id="chatImageBtn"
                    class="chat-tool-btn"
                    title="<?php echo h(t('msg_image_btn')); ?>"
                    <?php echo $isBlocked ? 'disabled' : ''; ?>>
                <i class="fa-regular fa-image" aria-hidden="true"></i>
            </button>

            <textarea id="chatMessageInput"
                      class="chat-input"
                      rows="1"
                      maxlength="2000"
                      placeholder="<?php echo h(t('msg_input_placeholder')); ?>"
                      <?php echo $isBlocked ? 'disabled' : ''; ?>></textarea>

            <button type="submit"
                    id="chatSendBtn"
                    class="btn btn-primary btn-sm chat-send-btn"
                    <?php echo $isBlocked ? 'disabled' : ''; ?>>
                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                <span><?php echo h(t('msg_send_btn')); ?></span>
            </button>
        </form>
    <?php endif; ?>
</section>
