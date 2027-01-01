<section class="panel-card">
    <h2 class="panel-card-title">
        <i class="fa-solid fa-key" aria-hidden="true"></i>
        <?php echo h(t('change_password_heading')); ?>
    </h2>

    <form method="POST" action="profile.php">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
        <input type="hidden" name="action" value="change_password">

        <div class="form-group">
            <label for="currentPassword" class="form-label"><?php echo h(t('current_password_label')); ?></label>
            <div class="input-wrapper">
                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></span>
                <input
                    type="password"
                    id="currentPassword"
                    name="current_password"
                    class="form-control ltr has-toggle"
                    required
                >
                <button type="button" class="toggle-password js-toggle-password" data-target="currentPassword" aria-label="<?php echo h(t('show_password_aria')); ?>">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="form-group">
            <label for="newPassword" class="form-label"><?php echo h(t('new_password_label')); ?></label>
            <div class="input-wrapper">
                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
                <input
                    type="password"
                    id="newPassword"
                    name="new_password"
                    class="form-control ltr has-toggle"
                    minlength="6"
                    placeholder="<?php echo h(t('password_placeholder_min')); ?>"
                    required
                >
                <button type="button" class="toggle-password js-toggle-password" data-target="newPassword" aria-label="<?php echo h(t('show_password_aria')); ?>">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="form-group">
            <label for="confirmNewPassword" class="form-label"><?php echo h(t('confirm_password_label')); ?></label>
            <div class="input-wrapper">
                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
                <input
                    type="password"
                    id="confirmNewPassword"
                    name="confirm_password"
                    class="form-control ltr has-toggle"
                    minlength="6"
                    placeholder="<?php echo h(t('confirm_password_ph')); ?>"
                    required
                >
                <button type="button" class="toggle-password js-toggle-password" data-target="confirmNewPassword" aria-label="<?php echo h(t('show_password_aria')); ?>">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-key" aria-hidden="true"></i>
            <span><?php echo h(t('change_password_btn')); ?></span>
        </button>
    </form>
</section>
