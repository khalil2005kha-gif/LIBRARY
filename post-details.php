<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/community.php';

currentLang();
$pdo = getDBConnection();
$currentUserId = isUserLoggedIn() ? (int) $_SESSION['user_id'] : 0;
$postId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$post = getCommunityPostById($pdo, $postId, $currentUserId);
if (!$post) {
    setFrontendFlash('error', t('community_err_post_not_found'));
    header('Location: community.php');
    exit;
}

$commentsTree = getPostCommentsTree($pdo, $postId);
$csrfToken = getFrontendCsrfToken();
$activeNav = 'community';
$pageMetaTitle = t('community_post_details_title');
$flash = getFrontendFlash();

require __DIR__ . '/includes/header.php';
?>
<main class="community-main"
      data-csrf-token="<?php echo h($csrfToken); ?>"
      data-logged-in="<?php echo $currentUserId > 0 ? '1' : '0'; ?>">
    <div class="container community-narrow-container">
        <div class="community-breadcrumb">
            <a href="community.php" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                <span><?php echo h(t('community_back_to_feed')); ?></span>
            </a>
        </div>

        <?php if ($flash): ?>
            <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                <span><?php echo h($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <?php
        $isDetailView = true;
        require __DIR__ . '/includes/community_post_card.php';
        ?>

        <section id="comments" class="panel-card post-comments-section">
            <h2 class="panel-card-title">
                <i class="fa-regular fa-comments" aria-hidden="true"></i>
                <span><?php echo h(t('community_comments_heading')); ?></span>
                <span class="comments-badge-count js-comments-section-count"><?php echo (int) $post['comments_count']; ?></span>
            </h2>

            <?php if ($currentUserId > 0): ?>
                <form method="POST" action="community-action.php" class="comment-compose-form js-comment-form" data-post-id="<?php echo $postId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                    <input type="hidden" name="action" value="add_comment">
                    <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                    <input type="hidden" name="return_url" value="post-details.php?id=<?php echo $postId; ?>#comments">
                    <div class="form-group">
                        <textarea name="content"
                                  rows="3"
                                  maxlength="2000"
                                  required
                                  class="form-control"
                                  placeholder="<?php echo h(t('community_write_comment_placeholder')); ?>"></textarea>
                    </div>
                    <div class="comment-compose-actions">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            <span><?php echo h(t('community_post_comment_btn')); ?></span>
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <div class="comment-login-prompt">
                    <p><?php echo h(t('community_login_to_comment')); ?></p>
                    <a href="login.php" class="btn btn-primary btn-sm"><?php echo h(t('nav_login')); ?></a>
                </div>
            <?php endif; ?>

            <div id="commentsTreeList" class="comments-tree-list">
                <?php if (empty($commentsTree)): ?>
                    <p class="comments-empty-text" id="commentsEmptyText"><?php echo h(t('community_no_comments')); ?></p>
                <?php else: ?>
                    <?php foreach ($commentsTree as $comment): ?>
                        <?php
                        $cId = (int) $comment['id'];
                        $cAuthorId = (int) $comment['user_id'];
                        $cAvatar = frontendCoverSrc($comment['author_avatar'] ?? null);
                        $cInitial = mb_substr((string) $comment['author_name'], 0, 1, 'UTF-8');
                        $cIsOwner = $currentUserId > 0 && $currentUserId === $cAuthorId;
                        ?>
                        <div class="comment-item" data-comment-id="<?php echo $cId; ?>">
                            <div class="comment-row">
                                <a href="user-profile.php?id=<?php echo $cAuthorId; ?>" class="comment-avatar">
                                    <?php if ($cAvatar !== ''): ?>
                                        <img src="<?php echo h($cAvatar); ?>" alt="">
                                    <?php else: ?>
                                        <span><?php echo h($cInitial); ?></span>
                                    <?php endif; ?>
                                </a>
                                <div class="comment-body">
                                    <div class="comment-bubble">
                                        <div class="comment-header">
                                            <a href="user-profile.php?id=<?php echo $cAuthorId; ?>" class="comment-author">
                                                <?php echo h((string) $comment['author_name']); ?>
                                            </a>
                                            <time class="comment-time"><?php echo h(date('Y-m-d H:i', strtotime((string) $comment['created_at']))); ?></time>
                                        </div>
                                        <div class="comment-text js-comment-text"><?php echo nl2br(h((string) $comment['content'])); ?></div>
                                    </div>

                                    <div class="comment-actions-row">
                                        <?php if ($currentUserId > 0): ?>
                                            <button type="button" class="comment-action-link js-toggle-reply" data-comment-id="<?php echo $cId; ?>">
                                                <?php echo h(t('community_reply_btn')); ?>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($cIsOwner): ?>
                                            <button type="button" class="comment-action-link js-toggle-edit-comment" data-comment-id="<?php echo $cId; ?>">
                                                <?php echo h(t('community_edit_btn')); ?>
                                            </button>
                                            <form method="POST" action="community-action.php" class="inline-form js-delete-comment-form" data-confirm="<?php echo h(t('community_confirm_delete_comment')); ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                                <input type="hidden" name="action" value="delete_comment">
                                                <input type="hidden" name="comment_id" value="<?php echo $cId; ?>">
                                                <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                                                <input type="hidden" name="return_url" value="post-details.php?id=<?php echo $postId; ?>#comments">
                                                <button type="submit" class="comment-action-link comment-action-danger">
                                                    <?php echo h(t('community_delete_btn')); ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($cIsOwner): ?>
                                        <form method="POST" action="community-action.php" class="comment-inline-form js-edit-comment-form" data-comment-id="<?php echo $cId; ?>" hidden>
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                            <input type="hidden" name="action" value="edit_comment">
                                            <input type="hidden" name="comment_id" value="<?php echo $cId; ?>">
                                            <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                                            <input type="hidden" name="return_url" value="post-details.php?id=<?php echo $postId; ?>#comments">
                                            <textarea name="content" rows="2" maxlength="2000" required class="form-control"><?php echo h((string) $comment['content']); ?></textarea>
                                            <div class="inline-form-actions">
                                                <button type="button" class="btn btn-outline btn-xs js-cancel-edit-comment"><?php echo h(t('community_cancel')); ?></button>
                                                <button type="submit" class="btn btn-primary btn-xs"><?php echo h(t('community_save_changes')); ?></button>
                                            </div>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($currentUserId > 0): ?>
                                        <form method="POST" action="community-action.php" class="comment-inline-form js-reply-form" data-parent-id="<?php echo $cId; ?>" hidden>
                                            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                            <input type="hidden" name="action" value="add_comment">
                                            <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                                            <input type="hidden" name="parent_id" value="<?php echo $cId; ?>">
                                            <input type="hidden" name="return_url" value="post-details.php?id=<?php echo $postId; ?>#comments">
                                            <textarea name="content" rows="2" maxlength="2000" required class="form-control" placeholder="<?php echo h(t('community_write_reply_placeholder')); ?>"></textarea>
                                            <div class="inline-form-actions">
                                                <button type="button" class="btn btn-outline btn-xs js-cancel-reply"><?php echo h(t('community_cancel')); ?></button>
                                                <button type="submit" class="btn btn-primary btn-xs"><?php echo h(t('community_reply_btn')); ?></button>
                                            </div>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (!empty($comment['replies'])): ?>
                                        <div class="comment-replies-list">
                                            <?php foreach ($comment['replies'] as $reply): ?>
                                                <?php
                                                $rId = (int) $reply['id'];
                                                $rAuthorId = (int) $reply['user_id'];
                                                $rAvatar = frontendCoverSrc($reply['author_avatar'] ?? null);
                                                $rInitial = mb_substr((string) $reply['author_name'], 0, 1, 'UTF-8');
                                                $rIsOwner = $currentUserId > 0 && $currentUserId === $rAuthorId;
                                                ?>
                                                <div class="comment-item comment-reply-item" data-comment-id="<?php echo $rId; ?>">
                                                    <div class="comment-row">
                                                        <a href="user-profile.php?id=<?php echo $rAuthorId; ?>" class="comment-avatar comment-avatar-sm">
                                                            <?php if ($rAvatar !== ''): ?>
                                                                <img src="<?php echo h($rAvatar); ?>" alt="">
                                                            <?php else: ?>
                                                                <span><?php echo h($rInitial); ?></span>
                                                            <?php endif; ?>
                                                        </a>
                                                        <div class="comment-body">
                                                            <div class="comment-bubble">
                                                                <div class="comment-header">
                                                                    <a href="user-profile.php?id=<?php echo $rAuthorId; ?>" class="comment-author">
                                                                        <?php echo h((string) $reply['author_name']); ?>
                                                                    </a>
                                                                    <time class="comment-time"><?php echo h(date('Y-m-d H:i', strtotime((string) $reply['created_at']))); ?></time>
                                                                </div>
                                                                <div class="comment-text js-comment-text"><?php echo nl2br(h((string) $reply['content'])); ?></div>
                                                            </div>
                                                            <?php if ($rIsOwner): ?>
                                                                <div class="comment-actions-row">
                                                                    <button type="button" class="comment-action-link js-toggle-edit-comment" data-comment-id="<?php echo $rId; ?>">
                                                                        <?php echo h(t('community_edit_btn')); ?>
                                                                    </button>
                                                                    <form method="POST" action="community-action.php" class="inline-form js-delete-comment-form" data-confirm="<?php echo h(t('community_confirm_delete_comment')); ?>">
                                                                        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                                                        <input type="hidden" name="action" value="delete_comment">
                                                                        <input type="hidden" name="comment_id" value="<?php echo $rId; ?>">
                                                                        <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                                                                        <input type="hidden" name="return_url" value="post-details.php?id=<?php echo $postId; ?>#comments">
                                                                        <button type="submit" class="comment-action-link comment-action-danger">
                                                                            <?php echo h(t('community_delete_btn')); ?>
                                                                        </button>
                                                                    </form>
                                                                </div>
                                                                <form method="POST" action="community-action.php" class="comment-inline-form js-edit-comment-form" data-comment-id="<?php echo $rId; ?>" hidden>
                                                                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                                                    <input type="hidden" name="action" value="edit_comment">
                                                                    <input type="hidden" name="comment_id" value="<?php echo $rId; ?>">
                                                                    <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                                                                    <input type="hidden" name="return_url" value="post-details.php?id=<?php echo $postId; ?>#comments">
                                                                    <textarea name="content" rows="2" maxlength="2000" required class="form-control"><?php echo h((string) $reply['content']); ?></textarea>
                                                                    <div class="inline-form-actions">
                                                                        <button type="button" class="btn btn-outline btn-xs js-cancel-edit-comment"><?php echo h(t('community_cancel')); ?></button>
                                                                        <button type="submit" class="btn btn-primary btn-xs"><?php echo h(t('community_save_changes')); ?></button>
                                                                    </div>
                                                                </form>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</main>
<?php require __DIR__ . '/includes/community_report_modal.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
<script src="assets/js/community.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/community.js'); ?>"></script>
</body>
</html>
