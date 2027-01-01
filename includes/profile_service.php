<?php

declare(strict_types=1);

const AVATAR_UPLOAD_DIR = __DIR__ . '/../assets/uploads/avatars/';
const MAX_AVATAR_BYTES  = 2 * 1024 * 1024;

/**
 * Validates and saves an uploaded user avatar image.
 *
 * @return array{ok: bool, path?: string, error?: string}
 */
function handleAvatarUpload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => t('err_avatar_save')];
    }

    if (($file['size'] ?? 0) > MAX_AVATAR_BYTES) {
        return ['ok' => false, 'error' => t('err_avatar_size')];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => t('err_avatar_type')];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowedMimes, true) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => t('err_avatar_invalid')];
    }

    if (!is_dir(AVATAR_UPLOAD_DIR)) {
        mkdir(AVATAR_UPLOAD_DIR, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = AVATAR_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => t('err_avatar_save')];
    }

    return ['ok' => true, 'path' => 'assets/uploads/avatars/' . $filename];
}

/**
 * Deletes an old avatar file safely if it resides under assets/uploads/avatars/.
 */
function deleteOldAvatar(?string $relativePath): void
{
    if (empty($relativePath)) {
        return;
    }
    $normalized = str_replace('\\', '/', $relativePath);
    if (!str_starts_with($normalized, 'assets/uploads/avatars/')) {
        return;
    }
    $projectRoot = dirname(__DIR__);
    $fullPath = realpath($projectRoot . '/' . $normalized);
    $avatarsRoot = realpath($projectRoot . '/assets/uploads/avatars');
    if ($fullPath && $avatarsRoot && str_starts_with($fullPath, $avatarsRoot) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

/**
 * Fetches the authenticated user's profile row.
 */
function getProfileUser(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, name, email, profile_picture, password, message_privacy, show_online_status, created_at
         FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    return $stmt->fetch() ?: null;
}

/**
 * Processes POST actions submitted from profile.php and sets flash messages.
 */
function handleProfilePostAction(PDO $pdo, int $userId, array $user, array $post, array $files): void
{
    $csrfToken = $post['csrf_token'] ?? '';
    $action = (string) ($post['action'] ?? '');

    if (!verifyFrontendCsrfToken($csrfToken)) {
        setFrontendFlash('error', t('err_csrf'));
        return;
    }

    if ($action === 'update_profile') {
        handleProfileUpdateAction($pdo, $userId, $user, $post, $files);
    } elseif ($action === 'change_password') {
        handlePasswordChangeAction($pdo, $userId, $user, $post);
    } elseif ($action === 'update_messaging_privacy') {
        handleMessagingPrivacyAction($pdo, $userId, $post);
    } elseif ($action === 'unblock_user') {
        $targetId = (int) ($post['blocked_user_id'] ?? 0);
        $res = unblockUser($pdo, $userId, $targetId);
        setFrontendFlash(
            $res['ok'] ? 'success' : 'error',
            $res['ok'] ? t('msg_user_unblocked') : ($res['error'] ?? t('msg_err_generic'))
        );
    }
}

/**
 * Updates user name, email, and optional avatar.
 */
function handleProfileUpdateAction(PDO $pdo, int $userId, array $user, array $post, array $files): void
{
    $name = trim((string) ($post['name'] ?? ''));
    $email = trim((string) ($post['email'] ?? ''));

    if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
        setFrontendFlash('error', t('err_name_short'));
        return;
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        setFrontendFlash('error', t('err_email_invalid'));
        return;
    }

    $dupStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(:email) AND id != :id');
    $dupStmt->execute([':email' => $email, ':id' => $userId]);
    if ((int) $dupStmt->fetchColumn() > 0) {
        setFrontendFlash('error', t('err_email_exists'));
        return;
    }

    $avatarRes = handleAvatarUpload($files['profile_picture'] ?? []);
    if (!$avatarRes['ok']) {
        setFrontendFlash('error', $avatarRes['error']);
        return;
    }

    $newAvatar = $avatarRes['path'] ?? $user['profile_picture'];

    try {
        $updStmt = $pdo->prepare(
            'UPDATE users SET name = :name, email = :email, profile_picture = :avatar WHERE id = :id'
        );
        $updStmt->execute([
            ':name'   => $name,
            ':email'  => $email,
            ':avatar' => $newAvatar,
            ':id'     => $userId,
        ]);

        if (!empty($avatarRes['path']) && !empty($user['profile_picture'])) {
            deleteOldAvatar($user['profile_picture']);
        }

        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        $_SESSION['user_avatar'] = (string) ($newAvatar ?? '');

        setFrontendFlash('success', t('msg_profile_updated'));
    } catch (PDOException $e) {
        if (!empty($avatarRes['path'])) {
            deleteOldAvatar($avatarRes['path']);
        }
        error_log('Profile update error: ' . $e->getMessage());
        setFrontendFlash('error', t('err_register_failed'));
    }
}

/**
 * Validates and updates the user's password.
 */
function handlePasswordChangeAction(PDO $pdo, int $userId, array $user, array $post): void
{
    $currentPassword = (string) ($post['current_password'] ?? '');
    $newPassword = (string) ($post['new_password'] ?? '');
    $confirmPassword = (string) ($post['confirm_password'] ?? '');

    if ($currentPassword === '' || !password_verify($currentPassword, $user['password'])) {
        setFrontendFlash('error', t('err_current_password'));
        return;
    }
    if (strlen($newPassword) < 6) {
        setFrontendFlash('error', t('err_password_min'));
        return;
    }
    if ($newPassword !== $confirmPassword) {
        setFrontendFlash('error', t('err_password_mismatch'));
        return;
    }

    try {
        $pwStmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
        $pwStmt->execute([
            ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':id'       => $userId,
        ]);
        setFrontendFlash('success', t('msg_password_updated'));
    } catch (PDOException $e) {
        error_log('Password change error: ' . $e->getMessage());
        setFrontendFlash('error', t('err_login_failed'));
    }
}

/**
 * Updates messaging privacy and online status visibility settings.
 */
function handleMessagingPrivacyAction(PDO $pdo, int $userId, array $post): void
{
    $privacy = (string) ($post['message_privacy'] ?? 'everyone');
    if (!in_array($privacy, MSG_PRIVACY_OPTIONS, true)) {
        $privacy = 'everyone';
    }
    $showOnline = isset($post['show_online_status']) && $post['show_online_status'] === '1' ? 1 : 0;

    try {
        $upd = $pdo->prepare(
            'UPDATE users SET message_privacy = :priv, show_online_status = :online WHERE id = :id'
        );
        $upd->execute([
            ':priv'   => $privacy,
            ':online' => $showOnline,
            ':id'     => $userId,
        ]);
        setFrontendFlash('success', t('msg_privacy_saved'));
    } catch (PDOException $e) {
        error_log('Messaging privacy update error: ' . $e->getMessage());
        setFrontendFlash('error', t('msg_err_generic'));
    }
}

/**
 * Loads all data required to render the profile page views.
 */
function loadProfileViewData(PDO $pdo, int $userId, array $user, array $query): array
{
    $activeListTab = ($query['list_tab'] ?? 'favorites') === 'reading' ? 'reading' : 'favorites';
    $favPage = max(1, (int) ($query['fav_page'] ?? 1));
    $readPage = max(1, (int) ($query['read_page'] ?? 1));
    $savedPostsPage = max(1, (int) ($query['saved_posts_page'] ?? 1));

    return [
        'flash'                => getFrontendFlash(),
        'csrfToken'            => getFrontendCsrfToken(),
        'avatarSrc'            => frontendCoverSrc($user['profile_picture'] ?? null),
        'initial'              => mb_substr((string) $user['name'], 0, 1, 'UTF-8'),
        'pointsSummary'        => getUserPointsSummary($pdo, $userId),
        'activeListTab'        => $activeListTab,
        'favPage'              => $favPage,
        'readPage'             => $readPage,
        'listCounts'           => getUserBookListCounts($pdo, $userId),
        'favoritesData'        => getUserBookListItems($pdo, $userId, BOOK_LIST_FAVORITE, $favPage, 6),
        'readingListData'      => getUserBookListItems($pdo, $userId, BOOK_LIST_WANT_TO_READ, $readPage, 6),
        'userReadingTotals'    => getUserReadingTotals($pdo, $userId),
        'recentReadingHistory' => getUserRecentReadingHistory($pdo, $userId, 6),
        'savedPostsPage'       => $savedPostsPage,
        'savedPostsFeed'       => getCommunityFeedPosts($pdo, $userId, 'latest', $savedPostsPage, 5, null, $userId),
        'blockedUsers'         => getBlockedUsers($pdo, $userId),
    ];
}
