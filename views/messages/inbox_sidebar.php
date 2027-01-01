<!-- Conversations Inbox Sidebar -->
<aside class="messaging-sidebar" aria-label="<?php echo h(t('msg_inbox_title')); ?>">
    <div class="messaging-sidebar-header">
        <h1 class="messaging-sidebar-title">
            <i class="fa-solid fa-comments" aria-hidden="true"></i>
            <span><?php echo h(t('msg_inbox_title')); ?></span>
        </h1>
    </div>

    <div class="messaging-search-wrap">
        <i class="fa-solid fa-magnifying-glass messaging-search-icon" aria-hidden="true"></i>
        <input type="search"
               id="inboxSearchInput"
               class="messaging-search-input"
               value="<?php echo h($searchQuery); ?>"
               placeholder="<?php echo h(t('msg_search_placeholder')); ?>"
               autocomplete="off">
    </div>

    <div class="messaging-inbox-list" id="inboxList">
        <?php if (empty($conversations)): ?>
            <div class="messaging-inbox-empty" id="inboxEmptyState">
                <i class="fa-regular fa-comment-dots" aria-hidden="true"></i>
                <p><?php echo h($searchQuery !== '' ? t('msg_empty_search') : t('msg_empty_inbox')); ?></p>
            </div>
        <?php else: ?>
            <?php foreach ($conversations as $conv): ?>
                <?php
                $cId = (int) $conv['conversation_id'];
                $cAvatar = frontendCoverSrc($conv['other_avatar'] ?? null);
                $cInitial = mb_substr((string) $conv['other_name'], 0, 1, 'UTF-8');
                $cPreview = $conv['last_message_type'] === 'image'
                    ? t('msg_preview_image')
                    : truncateText((string) ($conv['last_message_content'] ?? ''), 48);
                $cTime = !empty($conv['last_created_at']) ? date('H:i', strtotime((string) $conv['last_created_at'])) : '';
                $isOnline = (bool) ($conv['presence']['is_online'] ?? false);
                $unread = (int) $conv['unread_count'];
                ?>
                <a href="messages.php?c=<?php echo $cId; ?>"
                   class="inbox-item <?php echo $cId === $activeConvId ? 'active' : ''; ?> <?php echo $unread > 0 ? 'has-unread' : ''; ?>"
                   data-conv-id="<?php echo $cId; ?>">
                    <span class="inbox-avatar-wrap">
                        <?php if ($cAvatar !== ''): ?>
                            <img src="<?php echo h($cAvatar); ?>" alt="<?php echo h((string) $conv['other_name']); ?>">
                        <?php else: ?>
                            <span class="inbox-avatar-initial"><?php echo h($cInitial); ?></span>
                        <?php endif; ?>
                        <?php if ($isOnline): ?>
                            <span class="presence-dot online" title="<?php echo h(t('msg_status_online')); ?>"></span>
                        <?php endif; ?>
                    </span>
                    <span class="inbox-item-body">
                        <span class="inbox-item-top">
                            <strong class="inbox-item-name"><?php echo h((string) $conv['other_name']); ?></strong>
                            <time class="inbox-item-time"><?php echo h($cTime); ?></time>
                        </span>
                        <span class="inbox-item-bottom">
                            <span class="inbox-item-preview"><?php echo h($cPreview); ?></span>
                            <?php if ($unread > 0): ?>
                                <span class="inbox-unread-badge"><?php echo $unread > 99 ? '99+' : $unread; ?></span>
                            <?php endif; ?>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</aside>
