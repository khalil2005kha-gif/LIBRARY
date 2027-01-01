<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/community.php';

currentLang();
requireUserAuth();

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
$postId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['post_id'] ?? 0);

$post = getCommunityPostById($pdo, $postId, $userId);
if (!$post || (int) $post['user_id'] !== $userId) {
    setFrontendFlash('error', t('community_err_unauthorized'));
    header('Location: community.php');
    exit;
}

$activeNav = 'community';
$pageMetaTitle = t('community_edit_post');
$errors = [];
$contentValue = (string) ($post['content'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $contentValue = trim((string) ($_POST['content'] ?? ''));
    $removeImageIds = array_map('intval', (array) ($_POST['remove_images'] ?? []));

    if (!verifyFrontendCsrfToken($csrfToken)) {
        $errors[] = t('err_csrf');
    } else {
        $existingRemaining = 0;
        foreach ($post['images'] as $img) {
            if (!in_array((int) $img['id'], $removeImageIds, true)) {
                $existingRemaining++;
            }
        }

        $files = normalizeUploadedFilesArray($_FILES['images'] ?? []);
        $maxNew = max(0, MAX_POST_IMAGES - $existingRemaining);

        if (count($files) > $maxNew) {
            $errors[] = t('community_err_images_limit');
        } else {
            $uploadResult = validateAndUploadPostImages($files, $maxNew);
            if (!$uploadResult['ok']) {
                $errors[] = $uploadResult['error'];
            } else {
                $updateResult = updateCommunityPost(
                    $pdo,
                    $postId,
                    $userId,
                    $contentValue,
                    $removeImageIds,
                    $uploadResult['paths']
                );
                if (!$updateResult['ok']) {
                    $errors[] = $updateResult['error'];
                } else {
                    setFrontendFlash('success', t('community_post_updated'));
                    header('Location: post-details.php?id=' . $postId);
                    exit;
                }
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
            <a href="post-details.php?id=<?php echo $postId; ?>" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                <span><?php echo h(t('community_back_to_post')); ?></span>
            </a>
        </div>

        <section class="panel-card community-form-card">
            <div class="community-form-header">
                <h1 class="community-page-title">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                    <span><?php echo h(t('community_edit_post')); ?></span>
                </h1>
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

            <form method="POST" action="edit-post.php?id=<?php echo $postId; ?>" enctype="multipart/form-data" class="community-post-form">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                <input type="hidden" name="post_id" value="<?php echo $postId; ?>">

                <div class="form-group">
                    <label for="postContent" class="form-label"><?php echo h(t('community_post_content_label')); ?></label>
                    <textarea id="postContent"
                              name="content"
                              rows="6"
                              maxlength="5000"
                              class="form-control community-textarea"><?php echo h($contentValue); ?></textarea>
                </div>

                <?php if (!empty($post['images'])): ?>
                    <div class="form-group">
                        <span class="form-label"><?php echo h(t('community_existing_images')); ?></span>
                        <div class="existing-images-grid">
                            <?php foreach ($post['images'] as $img): ?>
                                <label class="existing-image-card">
                                    <img src="<?php echo h(frontendCoverSrc($img['image_path'])); ?>" alt="">
                                    <span class="remove-existing-check">
                                        <input type="checkbox" name="remove_images[]" value="<?php echo (int) $img['id']; ?>">
                                        <span><?php echo h(t('community_remove_image')); ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="postImagesInput" class="form-label">
                        <?php echo h(t('community_add_more_images')); ?>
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
                    <a href="post-details.php?id=<?php echo $postId; ?>" class="btn btn-outline"><?php echo h(t('community_cancel')); ?></a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                        <span><?php echo h(t('community_save_changes')); ?></span>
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
