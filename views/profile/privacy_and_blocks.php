<!-- Messaging Privacy Settings -->
<section class="panel-card" id="messaging-privacy">
    <h2 class="panel-card-title">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <?php echo h(t('msg_privacy_heading')); ?>
    </h2>

    <form method="POST" action="profile.php">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
        <input type="hidden" name="action" value="update_messaging_privacy">

        <div class="form-group">
            <label for="messagePrivacySelect" class="form-label"><?php echo h(t('msg_privacy_who_label')); ?></label>
            <select id="messagePrivacySelect" name="message_privacy" class="form-control">
                <?php $curPrivacy = (string) ($user['message_privacy'] ?? 'everyone'); ?>
                <option value="everyone" <?php echo $curPrivacy === 'everyone' ? 'selected' : ''; ?>><?php echo h(t('msg_privacy_opt_everyone')); ?></option>
                <option value="followers" <?php echo $curPrivacy === 'followers' ? 'selected' : ''; ?>><?php echo h(t('msg_privacy_opt_followers')); ?></option>
                <option value="following" <?php echo $curPrivacy === 'following' ? 'selected' : ''; ?>><?php echo h(t('msg_privacy_opt_following')); ?></option>
                <option value="nobody" <?php echo $curPrivacy === 'nobody' ? 'selected' : ''; ?>><?php echo h(t('msg_privacy_opt_nobody')); ?></option>
            </select>
            <p class="form-hint"><?php echo h(t('msg_privacy_existing_note')); ?></p>
        </div>

        <div class="form-group">
            <label class="checkbox-label">
                <input type="checkbox"
                       name="show_online_status"
                       value="1"
                       <?php echo (int) ($user['show_online_status'] ?? 1) === 1 ? 'checked' : ''; ?>>
                <span><?php echo h(t('msg_privacy_show_online_label')); ?></span>
            </label>
        </div>

        <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <span><?php echo h(t('msg_privacy_save_btn')); ?></span>
        </button>
    </form>
</section>

<!-- Blocked Users List -->
<section class="panel-card" id="blocked-users">
    <h2 class="panel-card-title">
        <i class="fa-solid fa-user-slash" aria-hidden="true"></i>
        <?php echo h(t('msg_blocked_users_heading')); ?>
    </h2>

    <?php if (empty($blockedUsers)): ?>
        <p class="text-muted"><?php echo h(t('msg_blocked_users_empty')); ?></p>
    <?php else: ?>
        <div class="blocked-users-list">
            <?php foreach ($blockedUsers as $bu): ?>
                <?php
                $buAvatar = frontendCoverSrc($bu['profile_picture'] ?? null);
                $buInitial = mb_substr((string) $bu['name'], 0, 1, 'UTF-8');
                ?>
                <div class="blocked-user-row">
                    <div class="blocked-user-info">
                        <span class="blocked-user-avatar">
                            <?php if ($buAvatar !== ''): ?>
                                <img src="<?php echo h($buAvatar); ?>" alt="<?php echo h((string) $bu['name']); ?>">
                            <?php else: ?>
                                <span><?php echo h($buInitial); ?></span>
                            <?php endif; ?>
                        </span>
                        <div>
                            <a href="user-profile.php?id=<?php echo (int) $bu['id']; ?>" class="blocked-user-name">
                                <?php echo h((string) $bu['name']); ?>
                            </a>
                        </div>
                    </div>
                    <form method="POST" action="profile.php">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                        <input type="hidden" name="action" value="unblock_user">
                        <input type="hidden" name="blocked_user_id" value="<?php echo (int) $bu['id']; ?>">
                        <button type="submit" class="btn btn-outline btn-sm">
                            <i class="fa-solid fa-unlock" aria-hidden="true"></i>
                            <span><?php echo h(t('msg_action_unblock')); ?></span>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
