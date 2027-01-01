<section class="panel-card">
    <h2 class="panel-card-title">
        <i class="fa-solid fa-user-pen" aria-hidden="true"></i>
        <?php echo h(t('profile_edit_heading')); ?>
    </h2>

    <form method="POST" action="profile.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
        <input type="hidden" name="action" value="update_profile">

        <div class="form-group">
            <label for="profileName" class="form-label"><?php echo h(t('full_name_label')); ?></label>
            <div class="input-wrapper">
                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-user"></i></span>
                <input
                    type="text"
                    id="profileName"
                    name="name"
                    class="form-control"
                    value="<?php echo h($user['name']); ?>"
                    minlength="2"
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label for="profileEmail" class="form-label"><?php echo h(t('email_label')); ?></label>
            <div class="input-wrapper">
                <span class="input-icon" aria-hidden="true"><i class="fa-solid fa-envelope"></i></span>
                <input
                    type="email"
                    id="profileEmail"
                    name="email"
                    class="form-control ltr"
                    value="<?php echo h($user['email']); ?>"
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label for="profileAvatar" class="form-label"><?php echo h(t('profile_picture_label')); ?></label>
            <input
                type="file"
                id="profileAvatar"
                name="profile_picture"
                class="form-control form-control-file"
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            >
            <span class="form-hint-text"><?php echo h(t('profile_picture_hint')); ?></span>
        </div>

        <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <span><?php echo h(t('save_changes')); ?></span>
        </button>
    </form>
</section>
