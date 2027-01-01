<?php

declare(strict_types=1);

/**
 * Reusable post card partial.
 * Expects: $post (array), $csrfToken (string), $currentUserId (int), $isDetailView (bool, optional)
 */
$isDetailView = $isDetailView ?? false;
$postId = (int) $post['id'];
$authorId = (int) $post['user_id'];
$authorName = (string) ($post['author_name'] ?? '');
$authorInitial = $authorName !== '' ? mb_substr($authorName, 0, 1, 'UTF-8') : 'U';
$authorAvatar = frontendCoverSrc($post['author_avatar'] ?? null);
$isOwner = $currentUserId > 0 && $currentUserId === $authorId;
$reactionMeta = getReactionMeta();
$userReaction = $post['user_reaction'] ?? null;
$postUrl = 'post-details.php?id=' . $postId;
$isEdited = !empty($post['updated_at']) && !empty($post['created_at']) && $post['updated_at'] !== $post['created_at'];
$images = $post['images'] ?? [];
$imgCount = count($images);
$gridClass = $imgCount === 1 ? 'grid-1' : ($imgCount === 2 ? 'grid-2' : ($imgCount === 3 ? 'grid-3' : 'grid-4'));
?>
<article class="community-post-card" data-post-id="<?php echo $postId; ?>">
    <header class="post-card-header">
        <div class="post-author-wrap">
            <a href="user-profile.php?id=<?php echo $authorId; ?>" class="post-author-avatar" aria-label="<?php echo h($authorName); ?>">
                <?php if ($authorAvatar !== ''): ?>
                    <img src="<?php echo h($authorAvatar); ?>" alt="<?php echo h($authorName); ?>">
                <?php else: ?>
                    <span><?php echo h($authorInitial); ?></span>
                <?php endif; ?>
            </a>
            <div class="post-author-meta">
                <div class="post-author-line">
                    <a href="user-profile.php?id=<?php echo $authorId; ?>" class="post-author-name">
                        <?php echo h($authorName); ?>
                    </a>
                    <span class="post-author-points" title="<?php echo h(t('points_total_label')); ?>">
                        <i class="fa-solid fa-star" aria-hidden="true"></i>
                        <?php echo (int) ($post['author_points'] ?? 0); ?>
                    </span>
                </div>
                <div class="post-time-line">
                    <a href="<?php echo h($postUrl); ?>" class="post-time-link">
                        <time datetime="<?php echo h((string) $post['created_at']); ?>">
                            <?php echo h(date('Y-m-d H:i', strtotime((string) $post['created_at']))); ?>
                        </time>
                    </a>
                    <?php if ($isEdited): ?>
                        <span class="post-edited-badge"><?php echo h(t('community_edited')); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="post-card-menu">
            <?php if ($isOwner): ?>
                <a href="edit-post.php?id=<?php echo $postId; ?>" class="post-icon-btn" title="<?php echo h(t('community_edit_post')); ?>">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                </a>
                <form method="POST" action="community-action.php" class="inline-form js-delete-post-form" data-confirm="<?php echo h(t('community_confirm_delete_post')); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
                    <input type="hidden" name="action" value="delete_post">
                    <input type="hidden" name="post_id" value="<?php echo $postId; ?>">
                    <input type="hidden" name="return_url" value="<?php echo h($isDetailView ? 'community.php' : ($_SERVER['REQUEST_URI'] ?? 'community.php')); ?>">
                    <button type="submit" class="post-icon-btn post-icon-danger" title="<?php echo h(t('community_delete_post')); ?>">
                        <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                    </button>
                </form>
            <?php elseif ($currentUserId > 0): ?>
                <button type="button" class="post-icon-btn js-open-report-modal" data-post-id="<?php echo $postId; ?>" title="<?php echo h(t('community_report_post')); ?>">
                    <i class="fa-regular fa-flag" aria-hidden="true"></i>
                </button>
            <?php endif; ?>
        </div>
    </header>

    <?php if (!empty($post['content'])): ?>
        <div class="post-card-content">
            <?php echo nl2br(h((string) $post['content'])); ?>
        </div>
    <?php endif; ?>

    <?php if ($imgCount > 0): ?>
        <div class="post-images-grid <?php echo h($gridClass); ?>">
            <?php foreach ($images as $idx => $img): ?>
                <?php
                $imgSrc = frontendCoverSrc($img['image_path'] ?? '');
                if ($imgSrc === '') {
                    continue;
                }
                $isExtraOverlay = !$isDetailView && $imgCount > 4 && $idx === 3;
                if (!$isDetailView && $idx >= 4) {
                    break;
                }
                ?>
                <a href="<?php echo $isDetailView ? h($imgSrc) : h($postUrl); ?>"
                   <?php echo $isDetailView ? 'target="_blank" rel="noopener"' : ''; ?>
                   class="post-image-item">
                    <img src="<?php echo h($imgSrc); ?>" alt="<?php echo h(t('community_post_image_alt')); ?>" loading="lazy">
                    <?php if ($isExtraOverlay): ?>
                        <span class="post-image-more">+<?php echo $imgCount - 4; ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="post-stats-bar">
        <div class="post-reactions-summary js-reactions-summary" data-post-id="<?php echo $postId; ?>">
            <?php if ((int) $post['reactions_total'] > 0): ?>
                <span class="reaction-emojis">
                    <?php
                    $shown = 0;
                    foreach ($reactionMeta as $rKey => $rInfo) {
                        if (!empty($post['reaction_counts'][$rKey])) {
                            echo '<span class="reaction-emoji-pill" title="' . h(t($rInfo['label_key'])) . ': ' . (int) $post['reaction_counts'][$rKey] . '">' . $rInfo['emoji'] . '</span>';
                            $shown++;
                            if ($shown >= 3) {
                                break;
                            }
                        }
                    }
                    ?>
                </span>
                <span class="reaction-count-text"><?php echo (int) $post['reactions_total']; ?></span>
            <?php endif; ?>
        </div>

        <a href="<?php echo h($postUrl); ?>#comments" class="post-comments-count-link js-comments-count" data-post-id="<?php echo $postId; ?>">
            <span><?php echo (int) $post['comments_count']; ?></span>
            <span><?php echo h(t('community_comments_label')); ?></span>
        </a>
    </div>

    <footer class="post-actions-bar">
        <div class="reaction-picker-wrap">
            <?php
            $activeEmoji = $userReaction && isset($reactionMeta[$userReaction]) ? $reactionMeta[$userReaction]['emoji'] : '';
            $activeLabel = $userReaction && isset($reactionMeta[$userReaction]) ? t($reactionMeta[$userReaction]['label_key']) : t('community_react_btn');
            ?>
            <button type="button"
                    class="post-action-btn js-reaction-trigger <?php echo $userReaction ? 'active-reaction' : ''; ?>"
                    data-post-id="<?php echo $postId; ?>"
                    data-default-reaction="like"
                    aria-expanded="false">
                <?php if ($activeEmoji !== ''): ?>
                    <span class="btn-emoji"><?php echo $activeEmoji; ?></span>
                <?php else: ?>
                    <i class="fa-regular fa-thumbs-up" aria-hidden="true"></i>
                <?php endif; ?>
                <span><?php echo h($activeLabel); ?></span>
            </button>

            <div class="reaction-popover" role="menu" aria-label="<?php echo h(t('community_choose_reaction')); ?>">
                <?php foreach ($reactionMeta as $rKey => $rInfo): ?>
                    <button type="button"
                            class="reaction-option-btn js-react-btn <?php echo $userReaction === $rKey ? 'selected' : ''; ?>"
                            data-post-id="<?php echo $postId; ?>"
                            data-reaction="<?php echo h($rKey); ?>"
                            title="<?php echo h(t($rInfo['label_key'])); ?>">
                        <span><?php echo $rInfo['emoji']; ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <a href="<?php echo h($postUrl); ?>#comments" class="post-action-btn">
            <i class="fa-regular fa-comment" aria-hidden="true"></i>
            <span><?php echo h(t('community_comment_btn')); ?></span>
        </a>

        <button type="button"
                class="post-action-btn js-save-post-btn <?php echo !empty($post['is_saved']) ? 'saved' : ''; ?>"
                data-post-id="<?php echo $postId; ?>">
            <i class="<?php echo !empty($post['is_saved']) ? 'fa-solid' : 'fa-regular'; ?> fa-bookmark" aria-hidden="true"></i>
            <span><?php echo h(!empty($post['is_saved']) ? t('community_saved_btn') : t('community_save_btn')); ?></span>
        </button>

        <button type="button"
                class="post-action-btn js-share-post-btn"
                data-post-url="<?php echo h($postUrl); ?>"
                data-post-title="<?php echo h($authorName . ' - ' . t('site_name')); ?>">
            <i class="fa-solid fa-share-nodes" aria-hidden="true"></i>
            <span><?php echo h(t('community_share_btn')); ?></span>
        </button>
    </footer>
</article>
