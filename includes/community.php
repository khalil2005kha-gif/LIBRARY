<?php

declare(strict_types=1);

require_once __DIR__ . '/points.php';

const POST_UPLOAD_DIR        = __DIR__ . '/../assets/uploads/posts/';
const POST_UPLOAD_REL_PREFIX = 'assets/uploads/posts/';
const MAX_POST_IMAGES        = 6;
const MAX_POST_IMAGE_BYTES   = 5 * 1024 * 1024; // 5 MB

const COMMUNITY_REACTIONS = ['like', 'love', 'haha', 'wow', 'sad', 'support'];
const COMMUNITY_REPORT_REASONS = ['spam', 'harassment', 'inappropriate', 'misinformation', 'other'];

function getReactionMeta(): array
{
    return [
        'like'    => ['emoji' => '👍', 'label_key' => 'reaction_like'],
        'love'    => ['emoji' => '❤️', 'label_key' => 'reaction_love'],
        'haha'    => ['emoji' => '😂', 'label_key' => 'reaction_haha'],
        'wow'     => ['emoji' => '😮', 'label_key' => 'reaction_wow'],
        'sad'     => ['emoji' => '😢', 'label_key' => 'reaction_sad'],
        'support' => ['emoji' => '🤝', 'label_key' => 'reaction_support'],
    ];
}

function normalizeUploadedFilesArray(array $fileInput): array
{
    if (empty($fileInput) || !isset($fileInput['name'])) {
        return [];
    }

    if (!is_array($fileInput['name'])) {
        if (($fileInput['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        return [$fileInput];
    }

    $normalized = [];
    $count = count($fileInput['name']);
    for ($i = 0; $i < $count; $i++) {
        $err = (int) ($fileInput['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $normalized[] = [
            'name'     => (string) ($fileInput['name'][$i] ?? ''),
            'type'     => (string) ($fileInput['type'][$i] ?? ''),
            'tmp_name' => (string) ($fileInput['tmp_name'][$i] ?? ''),
            'error'    => $err,
            'size'     => (int) ($fileInput['size'][$i] ?? 0),
        ];
    }

    return $normalized;
}

function validateAndUploadPostImages(array $files, int $maxAllowed = MAX_POST_IMAGES): array
{
    if (empty($files)) {
        return ['ok' => true, 'paths' => []];
    }

    if (count($files) > $maxAllowed) {
        return ['ok' => false, 'error' => t('community_err_images_limit')];
    }

    $allowedExts  = ['jpg', 'jpeg', 'png', 'webp'];
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!is_dir(POST_UPLOAD_DIR)) {
        mkdir(POST_UPLOAD_DIR, 0755, true);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $savedPaths = [];

    foreach ($files as $file) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            cleanupUploadedPostImages($savedPaths);
            return ['ok' => false, 'error' => t('community_err_image_upload')];
        }

        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > MAX_POST_IMAGE_BYTES) {
            cleanupUploadedPostImages($savedPaths);
            return ['ok' => false, 'error' => t('community_err_image_size')];
        }

        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            cleanupUploadedPostImages($savedPaths);
            return ['ok' => false, 'error' => t('community_err_image_type')];
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            cleanupUploadedPostImages($savedPaths);
            return ['ok' => false, 'error' => t('community_err_image_invalid')];
        }

        $mime = (string) $finfo->file($tmpName);
        if (!isset($allowedMimes[$mime]) || @getimagesize($tmpName) === false) {
            cleanupUploadedPostImages($savedPaths);
            return ['ok' => false, 'error' => t('community_err_image_invalid')];
        }

        // Use MIME-derived extension for safety, never trust original filename
        $safeExt = $allowedMimes[$mime];
        $filename = bin2hex(random_bytes(16)) . '.' . $safeExt;
        $dest = POST_UPLOAD_DIR . $filename;

        if (!move_uploaded_file($tmpName, $dest)) {
            cleanupUploadedPostImages($savedPaths);
            return ['ok' => false, 'error' => t('community_err_image_upload')];
        }

        $savedPaths[] = POST_UPLOAD_REL_PREFIX . $filename;
    }

    return ['ok' => true, 'paths' => $savedPaths];
}

function deletePostImageFile(?string $relativePath): void
{
    if (empty($relativePath)) {
        return;
    }
    $normalized = str_replace('\\', '/', $relativePath);
    if (!str_starts_with($normalized, POST_UPLOAD_REL_PREFIX)) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/../' . $normalized);
    $postsRoot = realpath(POST_UPLOAD_DIR);
    if ($fullPath && $postsRoot && str_starts_with($fullPath, $postsRoot) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function cleanupUploadedPostImages(array $paths): void
{
    foreach ($paths as $path) {
        deletePostImageFile($path);
    }
}

function createCommunityPost(PDO $pdo, int $userId, string $content, array $uploadedPaths = []): array
{
    $content = trim($content);
    if ($content === '' && empty($uploadedPaths)) {
        return ['ok' => false, 'error' => t('community_err_empty_post')];
    }

    if (mb_strlen($content, 'UTF-8') > 5000) {
        return ['ok' => false, 'error' => t('community_err_post_too_long')];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO posts (user_id, content) VALUES (:user_id, :content)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':content' => $content !== '' ? $content : null,
        ]);
        $postId = (int) $pdo->lastInsertId();

        if (!empty($uploadedPaths)) {
            $imgStmt = $pdo->prepare(
                'INSERT INTO post_images (post_id, image_path) VALUES (:post_id, :image_path)'
            );
            foreach ($uploadedPaths as $path) {
                $imgStmt->execute([
                    ':post_id'    => $postId,
                    ':image_path' => $path,
                ]);
            }
        }

        $pointsResult = awardCommunityPostPoints($pdo, $userId, $postId);
        $pdo->commit();

        return [
            'ok'             => true,
            'post_id'        => $postId,
            'points_awarded' => (int) ($pointsResult['points'] ?? 0),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        cleanupUploadedPostImages($uploadedPaths);
        error_log('createCommunityPost error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('community_err_post_save')];
    }
}

function updateCommunityPost(
    PDO $pdo,
    int $postId,
    int $userId,
    string $content,
    array $removeImageIds = [],
    array $newUploadedPaths = []
): array {
    $content = trim($content);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, user_id FROM posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $postId]);
        $post = $stmt->fetch();

        if (!$post || (int) $post['user_id'] !== $userId) {
            $pdo->rollBack();
            cleanupUploadedPostImages($newUploadedPaths);
            return ['ok' => false, 'error' => t('community_err_unauthorized')];
        }

        $imgStmt = $pdo->prepare('SELECT id, image_path FROM post_images WHERE post_id = :post_id');
        $imgStmt->execute([':post_id' => $postId]);
        $existingImages = $imgStmt->fetchAll();

        $removeIds = array_map('intval', $removeImageIds);
        $pathsToDelete = [];
        $remainingCount = 0;

        foreach ($existingImages as $img) {
            if (in_array((int) $img['id'], $removeIds, true)) {
                $pathsToDelete[(int) $img['id']] = $img['image_path'];
            } else {
                $remainingCount++;
            }
        }

        if ($remainingCount + count($newUploadedPaths) > MAX_POST_IMAGES) {
            $pdo->rollBack();
            cleanupUploadedPostImages($newUploadedPaths);
            return ['ok' => false, 'error' => t('community_err_images_limit')];
        }

        if ($content === '' && $remainingCount === 0 && empty($newUploadedPaths)) {
            $pdo->rollBack();
            cleanupUploadedPostImages($newUploadedPaths);
            return ['ok' => false, 'error' => t('community_err_empty_post')];
        }

        if (mb_strlen($content, 'UTF-8') > 5000) {
            $pdo->rollBack();
            cleanupUploadedPostImages($newUploadedPaths);
            return ['ok' => false, 'error' => t('community_err_post_too_long')];
        }

        $updStmt = $pdo->prepare('UPDATE posts SET content = :content WHERE id = :id');
        $updStmt->execute([
            ':content' => $content !== '' ? $content : null,
            ':id'      => $postId,
        ]);

        if (!empty($pathsToDelete)) {
            $delIds = array_keys($pathsToDelete);
            $placeholders = implode(',', array_fill(0, count($delIds), '?'));
            $delStmt = $pdo->prepare("DELETE FROM post_images WHERE post_id = ? AND id IN ($placeholders)");
            $delStmt->execute(array_merge([$postId], $delIds));
        }

        if (!empty($newUploadedPaths)) {
            $insStmt = $pdo->prepare('INSERT INTO post_images (post_id, image_path) VALUES (:post_id, :image_path)');
            foreach ($newUploadedPaths as $path) {
                $insStmt->execute([
                    ':post_id'    => $postId,
                    ':image_path' => $path,
                ]);
            }
        }

        $pdo->commit();

        cleanupUploadedPostImages(array_values($pathsToDelete));

        return ['ok' => true, 'post_id' => $postId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        cleanupUploadedPostImages($newUploadedPaths);
        error_log('updateCommunityPost error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('community_err_post_save')];
    }
}

function deleteCommunityPost(PDO $pdo, int $postId, ?int $userId = null, bool $isAdmin = false): array
{
    try {
        $stmt = $pdo->prepare('SELECT id, user_id FROM posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $postId]);
        $post = $stmt->fetch();

        if (!$post) {
            return ['ok' => false, 'error' => t('community_err_post_not_found')];
        }

        if (!$isAdmin && (int) $post['user_id'] !== (int) $userId) {
            return ['ok' => false, 'error' => t('community_err_unauthorized')];
        }

        $imgStmt = $pdo->prepare('SELECT image_path FROM post_images WHERE post_id = :post_id');
        $imgStmt->execute([':post_id' => $postId]);
        $imagePaths = $imgStmt->fetchAll(PDO::FETCH_COLUMN);

        $delStmt = $pdo->prepare('DELETE FROM posts WHERE id = :id');
        $delStmt->execute([':id' => $postId]);

        cleanupUploadedPostImages($imagePaths);

        return ['ok' => true];
    } catch (Throwable $e) {
        error_log('deleteCommunityPost error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('community_err_generic')];
    }
}

function hydrateCommunityPosts(PDO $pdo, array $posts, int $currentUserId = 0): array
{
    if (empty($posts)) {
        return [];
    }

    $postIds = array_map(static fn (array $p): int => (int) $p['id'], $posts);
    $placeholders = implode(',', array_fill(0, count($postIds), '?'));

    // 1. Batch-load images
    $imagesByPost = [];
    $imgStmt = $pdo->prepare(
        "SELECT id, post_id, image_path
         FROM post_images
         WHERE post_id IN ($placeholders)
         ORDER BY id ASC"
    );
    $imgStmt->execute($postIds);
    foreach ($imgStmt->fetchAll() as $img) {
        $imagesByPost[(int) $img['post_id']][] = $img;
    }

    // 2. Batch-load reaction breakdown
    $reactionsByPost = [];
    $rxStmt = $pdo->prepare(
        "SELECT post_id, reaction_type, COUNT(*) AS cnt
         FROM post_reactions
         WHERE post_id IN ($placeholders)
         GROUP BY post_id, reaction_type"
    );
    $rxStmt->execute($postIds);
    foreach ($rxStmt->fetchAll() as $rx) {
        $pid = (int) $rx['post_id'];
        $reactionsByPost[$pid][$rx['reaction_type']] = (int) $rx['cnt'];
    }

    // 3. Batch-load current user's reactions & saved status
    $userReactions = [];
    $userSaved = [];
    if ($currentUserId > 0) {
        $urxStmt = $pdo->prepare(
            "SELECT post_id, reaction_type
             FROM post_reactions
             WHERE user_id = ? AND post_id IN ($placeholders)"
        );
        $urxStmt->execute(array_merge([$currentUserId], $postIds));
        foreach ($urxStmt->fetchAll() as $row) {
            $userReactions[(int) $row['post_id']] = $row['reaction_type'];
        }

        $usvStmt = $pdo->prepare(
            "SELECT post_id
             FROM saved_posts
             WHERE user_id = ? AND post_id IN ($placeholders)"
        );
        $usvStmt->execute(array_merge([$currentUserId], $postIds));
        foreach ($usvStmt->fetchAll(PDO::FETCH_COLUMN) as $savedPid) {
            $userSaved[(int) $savedPid] = true;
        }
    }

    foreach ($posts as &$post) {
        $pid = (int) $post['id'];
        $post['id'] = $pid;
        $post['user_id'] = (int) $post['user_id'];
        $post['images'] = $imagesByPost[$pid] ?? [];
        $post['reaction_counts'] = $reactionsByPost[$pid] ?? [];
        $post['reactions_total'] = array_sum($post['reaction_counts']);
        $post['comments_count'] = (int) ($post['comments_count'] ?? 0);
        $post['user_reaction'] = $userReactions[$pid] ?? null;
        $post['is_saved'] = isset($userSaved[$pid]);
    }
    unset($post);

    return $posts;
}

function getCommunityFeedPosts(
    PDO $pdo,
    int $currentUserId = 0,
    string $sort = 'latest',
    int $page = 1,
    int $perPage = 10,
    ?int $authorId = null,
    ?int $savedByUserId = null
): array {
    $page = max(1, $page);
    $perPage = max(1, min(30, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = [];
    $params = [];
    $joinSaved = '';

    if ($authorId !== null && $authorId > 0) {
        $where[] = 'p.user_id = :author_id';
        $params[':author_id'] = $authorId;
    }

    if ($savedByUserId !== null && $savedByUserId > 0) {
        $joinSaved = 'INNER JOIN saved_posts sp_filter ON sp_filter.post_id = p.id AND sp_filter.user_id = :saved_user_id';
        $params[':saved_user_id'] = $savedByUserId;
    }

    $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

    $countSql = "SELECT COUNT(*) FROM posts p $joinSaved $whereSql";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    if ($total === 0) {
        return [
            'posts'       => [],
            'total'       => 0,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => 1,
        ];
    }

    $orderSql = $sort === 'popular'
        ? 'ORDER BY ((SELECT COUNT(*) FROM post_reactions pr WHERE pr.post_id = p.id) + (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) * 2) DESC, p.created_at DESC, p.id DESC'
        : ($savedByUserId !== null
            ? 'ORDER BY sp_filter.created_at DESC, p.id DESC'
            : 'ORDER BY p.created_at DESC, p.id DESC');

    $sql = "SELECT
                p.id,
                p.user_id,
                p.content,
                p.created_at,
                p.updated_at,
                u.name AS author_name,
                u.profile_picture AS author_avatar,
                u.total_points AS author_points,
                (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) AS comments_count
            FROM posts p
            INNER JOIN users u ON u.id = p.user_id
            $joinSaved
            $whereSql
            $orderSql
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_INT);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $posts = hydrateCommunityPosts($pdo, $stmt->fetchAll(), $currentUserId);

    return [
        'posts'       => $posts,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function getCommunityPostById(PDO $pdo, int $postId, int $currentUserId = 0): ?array
{
    if ($postId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT
            p.id,
            p.user_id,
            p.content,
            p.created_at,
            p.updated_at,
            u.name AS author_name,
            u.profile_picture AS author_avatar,
            u.total_points AS author_points,
            (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) AS comments_count
         FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $postId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $hydrated = hydrateCommunityPosts($pdo, [$row], $currentUserId);
    return $hydrated[0] ?? null;
}

function togglePostReaction(PDO $pdo, int $postId, int $userId, string $reactionType): array
{
    if (!in_array($reactionType, COMMUNITY_REACTIONS, true)) {
        return ['ok' => false, 'error' => t('community_err_invalid_reaction')];
    }

    try {
        $pdo->beginTransaction();

        $postCheck = $pdo->prepare('SELECT 1 FROM posts WHERE id = :id LIMIT 1');
        $postCheck->execute([':id' => $postId]);
        if ($postCheck->fetchColumn() === false) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => t('community_err_post_not_found')];
        }

        $existingStmt = $pdo->prepare(
            'SELECT id, reaction_type FROM post_reactions WHERE post_id = :post_id AND user_id = :user_id LIMIT 1'
        );
        $existingStmt->execute([':post_id' => $postId, ':user_id' => $userId]);
        $existing = $existingStmt->fetch();

        $action = 'added';
        $userReaction = $reactionType;
        $pointsAwarded = 0;

        if ($existing) {
            if ($existing['reaction_type'] === $reactionType) {
                $delStmt = $pdo->prepare('DELETE FROM post_reactions WHERE id = :id');
                $delStmt->execute([':id' => (int) $existing['id']]);
                $action = 'removed';
                $userReaction = null;
            } else {
                $updStmt = $pdo->prepare('UPDATE post_reactions SET reaction_type = :type WHERE id = :id');
                $updStmt->execute([':type' => $reactionType, ':id' => (int) $existing['id']]);
                $action = 'changed';
            }
        } else {
            $insStmt = $pdo->prepare(
                'INSERT INTO post_reactions (post_id, user_id, reaction_type) VALUES (:post_id, :user_id, :type)'
            );
            $insStmt->execute([
                ':post_id' => $postId,
                ':user_id' => $userId,
                ':type'    => $reactionType,
            ]);
            // Awards +1 only on first-ever reaction for this user on this post
            $pointsResult = awardCommunityReactionPoints($pdo, $userId, $postId);
            $pointsAwarded = (int) ($pointsResult['points'] ?? 0);
        }

        $rxStmt = $pdo->prepare(
            'SELECT reaction_type, COUNT(*) AS cnt
             FROM post_reactions
             WHERE post_id = :post_id
             GROUP BY reaction_type'
        );
        $rxStmt->execute([':post_id' => $postId]);
        $counts = [];
        foreach ($rxStmt->fetchAll() as $row) {
            $counts[$row['reaction_type']] = (int) $row['cnt'];
        }

        $pdo->commit();

        return [
            'ok'              => true,
            'action'          => $action,
            'user_reaction'   => $userReaction,
            'reaction_counts' => $counts,
            'reactions_total' => array_sum($counts),
            'points_awarded'  => $pointsAwarded,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('togglePostReaction error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('community_err_generic')];
    }
}

function getPostCommentsTree(PDO $pdo, int $postId): array
{
    $stmt = $pdo->prepare(
        'SELECT
            c.id,
            c.post_id,
            c.user_id,
            c.parent_id,
            c.content,
            c.created_at,
            c.updated_at,
            u.name AS author_name,
            u.profile_picture AS author_avatar
         FROM post_comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.post_id = :post_id
         ORDER BY c.created_at ASC, c.id ASC'
    );
    $stmt->execute([':post_id' => $postId]);
    $rows = $stmt->fetchAll();

    $parents = [];
    $repliesByParent = [];

    foreach ($rows as $row) {
        $row['id'] = (int) $row['id'];
        $row['post_id'] = (int) $row['post_id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['parent_id'] = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;

        if ($row['parent_id'] === null) {
            $row['replies'] = [];
            $parents[$row['id']] = $row;
        } else {
            $repliesByParent[$row['parent_id']][] = $row;
        }
    }

    foreach ($repliesByParent as $parentId => $replies) {
        if (isset($parents[$parentId])) {
            $parents[$parentId]['replies'] = $replies;
        }
    }

    return array_values($parents);
}

function addPostComment(PDO $pdo, int $postId, int $userId, string $content, ?int $parentId = null): array
{
    $content = trim($content);
    if ($content === '') {
        return ['ok' => false, 'error' => t('community_err_empty_comment')];
    }

    if (mb_strlen($content, 'UTF-8') > 2000) {
        return ['ok' => false, 'error' => t('community_err_comment_too_long')];
    }

    try {
        $pdo->beginTransaction();

        $postCheck = $pdo->prepare('SELECT 1 FROM posts WHERE id = :id LIMIT 1');
        $postCheck->execute([':id' => $postId]);
        if ($postCheck->fetchColumn() === false) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => t('community_err_post_not_found')];
        }

        if ($parentId !== null && $parentId > 0) {
            $parentStmt = $pdo->prepare(
                'SELECT id, post_id, parent_id FROM post_comments WHERE id = :id LIMIT 1'
            );
            $parentStmt->execute([':id' => $parentId]);
            $parent = $parentStmt->fetch();

            if (!$parent || (int) $parent['post_id'] !== $postId || $parent['parent_id'] !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => t('community_err_invalid_reply_target')];
            }
        } else {
            $parentId = null;
        }

        $insStmt = $pdo->prepare(
            'INSERT INTO post_comments (post_id, user_id, parent_id, content)
             VALUES (:post_id, :user_id, :parent_id, :content)'
        );
        $insStmt->execute([
            ':post_id'   => $postId,
            ':user_id'   => $userId,
            ':parent_id' => $parentId,
            ':content'   => $content,
        ]);
        $commentId = (int) $pdo->lastInsertId();

        $pointsResult = awardCommunityCommentPoints($pdo, $userId, $commentId);

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM post_comments WHERE post_id = :post_id');
        $countStmt->execute([':post_id' => $postId]);
        $commentsCount = (int) $countStmt->fetchColumn();

        $fetchStmt = $pdo->prepare(
            'SELECT
                c.id, c.post_id, c.user_id, c.parent_id, c.content, c.created_at, c.updated_at,
                u.name AS author_name, u.profile_picture AS author_avatar
             FROM post_comments c
             INNER JOIN users u ON u.id = c.user_id
             WHERE c.id = :id LIMIT 1'
        );
        $fetchStmt->execute([':id' => $commentId]);
        $comment = $fetchStmt->fetch();

        $pdo->commit();

        return [
            'ok'             => true,
            'comment'        => $comment,
            'comments_count' => $commentsCount,
            'points_awarded' => (int) ($pointsResult['points'] ?? 0),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('addPostComment error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('community_err_generic')];
    }
}

function updatePostComment(PDO $pdo, int $commentId, int $userId, string $content): array
{
    $content = trim($content);
    if ($content === '') {
        return ['ok' => false, 'error' => t('community_err_empty_comment')];
    }
    if (mb_strlen($content, 'UTF-8') > 2000) {
        return ['ok' => false, 'error' => t('community_err_comment_too_long')];
    }

    $stmt = $pdo->prepare('SELECT id, user_id FROM post_comments WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $commentId]);
    $comment = $stmt->fetch();

    if (!$comment || (int) $comment['user_id'] !== $userId) {
        return ['ok' => false, 'error' => t('community_err_unauthorized')];
    }

    $upd = $pdo->prepare('UPDATE post_comments SET content = :content WHERE id = :id');
    $upd->execute([':content' => $content, ':id' => $commentId]);

    return ['ok' => true, 'content' => $content];
}

function deletePostComment(PDO $pdo, int $commentId, ?int $userId = null, bool $isAdmin = false): array
{
    $stmt = $pdo->prepare('SELECT id, post_id, user_id FROM post_comments WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $commentId]);
    $comment = $stmt->fetch();

    if (!$comment) {
        return ['ok' => false, 'error' => t('community_err_comment_not_found')];
    }

    if (!$isAdmin && (int) $comment['user_id'] !== (int) $userId) {
        return ['ok' => false, 'error' => t('community_err_unauthorized')];
    }

    $postId = (int) $comment['post_id'];
    $del = $pdo->prepare('DELETE FROM post_comments WHERE id = :id');
    $del->execute([':id' => $commentId]);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM post_comments WHERE post_id = :post_id');
    $countStmt->execute([':post_id' => $postId]);
    $commentsCount = (int) $countStmt->fetchColumn();

    return ['ok' => true, 'post_id' => $postId, 'comments_count' => $commentsCount];
}

function toggleUserFollow(PDO $pdo, int $followerId, int $followingId): array
{
    if ($followerId <= 0 || $followingId <= 0 || $followerId === $followingId) {
        return ['ok' => false, 'error' => t('community_err_cannot_follow_self')];
    }

    $userCheck = $pdo->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
    $userCheck->execute([':id' => $followingId]);
    if ($userCheck->fetchColumn() === false) {
        return ['ok' => false, 'error' => t('community_err_user_not_found')];
    }

    $check = $pdo->prepare(
        'SELECT id FROM user_follows WHERE follower_id = :follower AND following_id = :following LIMIT 1'
    );
    $check->execute([':follower' => $followerId, ':following' => $followingId]);
    $existingId = $check->fetchColumn();

    if ($existingId !== false) {
        $del = $pdo->prepare('DELETE FROM user_follows WHERE id = :id');
        $del->execute([':id' => (int) $existingId]);
        $isFollowing = false;
    } else {
        $ins = $pdo->prepare(
            'INSERT INTO user_follows (follower_id, following_id) VALUES (:follower, :following)'
        );
        $ins->execute([':follower' => $followerId, ':following' => $followingId]);
        $isFollowing = true;
    }

    $stats = getUserFollowStats($pdo, $followingId, $followerId);

    return [
        'ok'              => true,
        'is_following'    => $isFollowing,
        'followers_count' => $stats['followers_count'],
        'following_count' => $stats['following_count'],
    ];
}

function getUserFollowStats(PDO $pdo, int $targetUserId, int $currentUserId = 0): array
{
    $followersStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE following_id = :id');
    $followersStmt->execute([':id' => $targetUserId]);
    $followersCount = (int) $followersStmt->fetchColumn();

    $followingStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE follower_id = :id');
    $followingStmt->execute([':id' => $targetUserId]);
    $followingCount = (int) $followingStmt->fetchColumn();

    $isFollowing = false;
    if ($currentUserId > 0 && $currentUserId !== $targetUserId) {
        $chk = $pdo->prepare(
            'SELECT 1 FROM user_follows WHERE follower_id = :follower AND following_id = :following LIMIT 1'
        );
        $chk->execute([':follower' => $currentUserId, ':following' => $targetUserId]);
        $isFollowing = $chk->fetchColumn() !== false;
    }

    return [
        'followers_count' => $followersCount,
        'following_count' => $followingCount,
        'is_following'    => $isFollowing,
    ];
}

function toggleSavedPost(PDO $pdo, int $postId, int $userId): array
{
    $postCheck = $pdo->prepare('SELECT 1 FROM posts WHERE id = :id LIMIT 1');
    $postCheck->execute([':id' => $postId]);
    if ($postCheck->fetchColumn() === false) {
        return ['ok' => false, 'error' => t('community_err_post_not_found')];
    }

    $check = $pdo->prepare(
        'SELECT id FROM saved_posts WHERE post_id = :post_id AND user_id = :user_id LIMIT 1'
    );
    $check->execute([':post_id' => $postId, ':user_id' => $userId]);
    $existingId = $check->fetchColumn();

    if ($existingId !== false) {
        $del = $pdo->prepare('DELETE FROM saved_posts WHERE id = :id');
        $del->execute([':id' => (int) $existingId]);
        $isSaved = false;
    } else {
        $ins = $pdo->prepare('INSERT INTO saved_posts (post_id, user_id) VALUES (:post_id, :user_id)');
        $ins->execute([':post_id' => $postId, ':user_id' => $userId]);
        $isSaved = true;
    }

    return ['ok' => true, 'is_saved' => $isSaved];
}

function reportCommunityPost(PDO $pdo, int $postId, int $userId, string $reason, string $details = ''): array
{
    if (!in_array($reason, COMMUNITY_REPORT_REASONS, true)) {
        return ['ok' => false, 'error' => t('community_err_invalid_report_reason')];
    }

    $postCheck = $pdo->prepare('SELECT 1 FROM posts WHERE id = :id LIMIT 1');
    $postCheck->execute([':id' => $postId]);
    if ($postCheck->fetchColumn() === false) {
        return ['ok' => false, 'error' => t('community_err_post_not_found')];
    }

    $details = trim($details);
    if (mb_strlen($details, 'UTF-8') > 1000) {
        $details = mb_substr($details, 0, 1000, 'UTF-8');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO post_reports (post_id, user_id, reason, details)
             VALUES (:post_id, :user_id, :reason, :details)'
        );
        $stmt->execute([
            ':post_id' => $postId,
            ':user_id' => $userId,
            ':reason'  => $reason,
            ':details' => $details !== '' ? $details : null,
        ]);

        return ['ok' => true];
    } catch (PDOException $e) {
        $mysqlErrCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
        if ($mysqlErrCode === 1062) {
            return ['ok' => false, 'error' => t('community_err_already_reported')];
        }
        error_log('reportCommunityPost error: ' . $e->getMessage());
        return ['ok' => false, 'error' => t('community_err_generic')];
    }
}
