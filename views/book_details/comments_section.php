<section id="comments-section" class="panel-card mt-24" aria-labelledby="commentsHeading">
    <h2 id="commentsHeading" class="panel-card-title">
        <i class="fa-solid fa-comments" aria-hidden="true"></i>
        <?php echo h(t('comments_heading')); ?> (<?php echo (int) $totalComments; ?>)
    </h2>

    <?php if ($flash !== null && ($_GET['tab'] ?? '') !== 'rating'): ?>
        <div class="alert-box <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
            <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
            <span><?php echo h($flash['message']); ?></span>
        </div>
    <?php endif; ?>

    <?php if (isUserLoggedIn()): ?>
        <form method="POST" action="book-details.php?id=<?php echo (int) $bookId; ?>" class="comment-form">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
            <input type="hidden" name="action" value="add_comment">
            <input type="hidden" name="book_id" value="<?php echo (int) $bookId; ?>">

            <div class="form-group">
                <textarea
                    name="comment"
                    class="form-control comment-textarea"
                    rows="3"
                    minlength="2"
                    maxlength="2000"
                    placeholder="<?php echo h(t('comment_placeholder')); ?>"
                    required
                ></textarea>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                <span><?php echo h(t('submit_comment_btn')); ?></span>
            </button>
        </form>
    <?php else: ?>
        <?php $loginReturnUrl = 'login.php?redirect=' . urlencode('book-details.php?id=' . $bookId . '#comments-section'); ?>
        <div class="alert-box alert-info" role="status">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <div>
                <?php echo h(t('comment_login_notice')); ?>
                <a href="<?php echo h($loginReturnUrl); ?>" class="inline-alert-link"><?php echo h(t('nav_login')); ?></a>
                <?php echo h(t('pdf_or')); ?>
                <a href="register.php" class="inline-alert-link"><?php echo h(t('nav_register')); ?></a>
            </div>
        </div>
    <?php endif; ?>

    <?php if (empty($comments)): ?>
        <div class="empty-box mt-20"><?php echo h(t('no_comments_yet')); ?></div>
    <?php else: ?>
        <div class="comments-list">
            <?php
            $loggedInUserId = isUserLoggedIn() ? (int) $_SESSION['user_id'] : 0;
            foreach ($comments as $item):
                $isOwner = $loggedInUserId > 0 && $loggedInUserId === (int) $item['user_id'];
                $itemAvatar = frontendCoverSrc($item['user_avatar'] ?? null);
                $itemInitial = mb_substr((string) $item['user_name'], 0, 1, 'UTF-8');
                $isEdited = !empty($item['updated_at']) && $item['updated_at'] !== $item['created_at'];
            ?>
                <article class="comment-card" id="comment-<?php echo (int) $item['id']; ?>">
                    <header class="comment-card-header">
                        <div class="comment-author-info">
                            <div class="comment-avatar" aria-hidden="true">
                                <?php if ($itemAvatar !== ''): ?>
                                    <img src="<?php echo h($itemAvatar); ?>" alt="<?php echo h($item['user_name']); ?>">
                                <?php else: ?>
                                    <?php echo h($itemInitial); ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <strong class="comment-author-name"><?php echo h($item['user_name']); ?></strong>
                                <div class="comment-date">
                                    <time datetime="<?php echo h($item['created_at']); ?>">
                                        <?php echo h(date('Y-m-d H:i', strtotime((string) $item['created_at']))); ?>
                                    </time>
                                    <?php if ($isEdited): ?>
                                        <span class="comment-edited-tag">(<?php echo h(t('comment_edited_badge')); ?>)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($isOwner): ?>
                            <div class="comment-owner-actions">
                                <button
                                    type="button"
                                    class="btn btn-outline btn-sm js-edit-comment-btn"
                                    data-comment-id="<?php echo (int) $item['id']; ?>"
                                >
                                    <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                    <span><?php echo h(t('comment_edit_btn')); ?></span>
                                </button>
                                <form
                                    method="POST"
                                    action="book-details.php?id=<?php echo (int) $bookId; ?>"
                                    class="inline-form js-delete-comment-form"
                                    data-confirm="<?php echo h(t('comment_delete_confirm')); ?>"
                                >
                                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                                    <input type="hidden" name="action" value="delete_comment">
                                    <input type="hidden" name="book_id" value="<?php echo (int) $bookId; ?>">
                                    <input type="hidden" name="comment_id" value="<?php echo (int) $item['id']; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                        <span><?php echo h(t('comment_delete_btn')); ?></span>
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </header>

                    <p class="comment-body" id="commentBody-<?php echo (int) $item['id']; ?>">
                        <?php echo nl2br(h($item['comment'])); ?>
                    </p>

                    <?php if ($isOwner): ?>
                        <form
                            method="POST"
                            action="book-details.php?id=<?php echo (int) $bookId; ?>"
                            class="comment-edit-form"
                            id="commentEditForm-<?php echo (int) $item['id']; ?>"
                            hidden
                        >
                            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                            <input type="hidden" name="action" value="edit_comment">
                            <input type="hidden" name="book_id" value="<?php echo (int) $bookId; ?>">
                            <input type="hidden" name="comment_id" value="<?php echo (int) $item['id']; ?>">
                            <div class="form-group">
                                <textarea
                                    name="comment"
                                    class="form-control comment-textarea"
                                    rows="3"
                                    minlength="2"
                                    maxlength="2000"
                                    required
                                ><?php echo h($item['comment']); ?></textarea>
                            </div>
                            <div class="comment-edit-actions">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                    <span><?php echo h(t('comment_save_btn')); ?></span>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline btn-sm js-cancel-comment-edit"
                                    data-comment-id="<?php echo (int) $item['id']; ?>"
                                >
                                    <span><?php echo h(t('comment_cancel_btn')); ?></span>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalCommentPages > 1): ?>
            <nav class="pagination-wrap" aria-label="Comments Pagination">
                <?php $prevCPage = max(1, $commentPage - 1); ?>
                <a href="book-details.php?id=<?php echo (int) $bookId; ?>&cpage=<?php echo $prevCPage; ?>#comments-section" class="page-btn <?php echo $commentPage <= 1 ? 'disabled' : ''; ?>">
                    <?php echo h(t('pagination_prev')); ?>
                </a>

                <?php for ($cp = 1; $cp <= $totalCommentPages; $cp++): ?>
                    <a href="book-details.php?id=<?php echo (int) $bookId; ?>&cpage=<?php echo $cp; ?>#comments-section" class="page-btn <?php echo $cp === $commentPage ? 'active' : ''; ?>">
                        <?php echo $cp; ?>
                    </a>
                <?php endfor; ?>

                <?php $nextCPage = min($totalCommentPages, $commentPage + 1); ?>
                <a href="book-details.php?id=<?php echo (int) $bookId; ?>&cpage=<?php echo $nextCPage; ?>#comments-section" class="page-btn <?php echo $commentPage >= $totalCommentPages ? 'disabled' : ''; ?>">
                    <?php echo h(t('pagination_next')); ?>
                </a>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
