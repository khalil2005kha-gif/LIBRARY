<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/community.php';

currentLang();
requireUserAuth();

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
$activeNav = 'community';
$pageMetaTitle = t('community_create_post_title');

$errors = [];
$contentValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $contentValue = trim((string) ($_POST['content'] ?? ''));

    if (!verifyFrontendCsrfToken($csrfToken)) {
        $errors[] = t('err_csrf');
    } else {
        $files = normalizeUploadedFilesArray($_FILES['images'] ?? []);
        $uploadResult = validateAndUploadPostImages($files, MAX_POST_IMAGES);

        if (!$uploadResult['ok']) {
            $errors[] = $uploadResult['error'];
        } else {
            $createResult = createCommunityPost($pdo, $userId, $contentValue, $uploadResult['paths']);
            if (!$createResult['ok']) {
                $errors[] = $createResult['error'];
            } else {
                $msg = t('community_post_published');
                if (($createResult['points_awarded'] ?? 0) > 0) {
                    $msg .= ' (+' . (int) $createResult['points_awarded'] . ' ' . t('points_unit') . ')';
                }
                setFrontendFlash('success', $msg);
                header('Location: post-details.php?id=' . (int) $createResult['post_id']);
                exit;
            }
        }
    }
}

$csrfToken = getFrontendCsrfToken();
require __DIR__ . '/includes/header.php';
?>
<main class="community-main">
    <div class="container community-narrow-container">
        <div class="community-breadcrumb">
            <a href="community.php" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                <span><?php echo h(t('community_back_to_feed')); ?></span>
            </a>
        </div>

        <section class="panel-card community-form-card">
            <div class="community-form-header">
                <h1 class="community-page-title">
                    <i class="fa-solid fa-feather-pointed" aria-hidden="true"></i>
                    <span><?php echo h(t('community_create_post_title')); ?></span>
                </h1>
                <p class="community-page-subtitle"><?php echo h(t('community_create_post_subtitle')); ?></p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" role="alert">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <div>
                        <?php foreach ($errors as $err): ?>
                            <p><?php echo h($err); ?></p>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="create-post.php" enctype="multipart/form-data" class="community-post-form" id="createPostForm">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">

                <div class="form-group">
                    <label for="postContent" class="form-label"><?php echo h(t('community_post_content_label')); ?></label>
                    <textarea id="postContent"
                              name="content"
                              rows="6"
                              maxlength="5000"
                              class="form-control community-textarea"
                              placeholder="<?php echo h(t('community_post_placeholder')); ?>"><?php echo h($contentValue); ?></textarea>
                    <div class="form-hint">
                        <span><?php echo h(t('community_post_hint')); ?></span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="postImagesInput" class="form-label">
                        <?php echo h(t('community_images_label')); ?>
                        <span class="label-meta">(<?php echo h(t('community_images_limit_hint')); ?>)</span>
                    </label>

                    <label for="postImagesInput" class="image-dropzone" id="imageDropzone">
                        <i class="fa-regular fa-images" aria-hidden="true"></i>
                        <span><?php echo h(t('community_choose_images')); ?></span>
                        <small><?php echo h(t('community_images_formats_hint')); ?></small>
                        <input type="file"
                               id="postImagesInput"
                               name="images[]"
                               accept="image/jpeg,image/png,image/webp"
                               multiple
                               class="sr-only-input">
                    </label>

                    <div id="imagePreviewGrid" class="image-preview-grid" aria-live="polite"></div>
                </div>

                <div class="community-form-actions">
                    <a href="community.php" class="btn btn-outline"><?php echo h(t('community_cancel')); ?></a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                        <span><?php echo h(t('community_publish_btn')); ?></span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
<script src="assets/js/community.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/community.js'); ?>"></script>
</body>
</html>
