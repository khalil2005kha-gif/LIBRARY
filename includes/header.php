<?php

$activeNav = $activeNav ?? 'home';
$langCode = currentLang();
$dir = isRtl() ? 'rtl' : 'ltr';
$fullTitle = isset($pageMetaTitle) && $pageMetaTitle !== ''
    ? $pageMetaTitle . ' | ' . t('site_name')
    : t('site_name') . ' | ' . t('site_title_suffix');

$isLoggedIn = isUserLoggedIn();
$currentUserName = $_SESSION['user_name'] ?? '';
$userInitial = $currentUserName !== '' ? mb_substr($currentUserName, 0, 1, 'UTF-8') : 'U';
$userAvatarSrc = '';
$navUnreadMessages = 0;

$navCategories = [];
if (function_exists('getDBConnection')) {
    try {
        $navPdo = getDBConnection();
        $navCategories = $navPdo->query('SELECT id, name FROM categories ORDER BY id ASC')->fetchAll();

        if ($isLoggedIn) {
            if (!array_key_exists('user_avatar', $_SESSION)) {
                $avStmt = $navPdo->prepare('SELECT profile_picture FROM users WHERE id = :id LIMIT 1');
                $avStmt->execute([':id' => (int) $_SESSION['user_id']]);
                $_SESSION['user_avatar'] = (string) ($avStmt->fetchColumn() ?: '');
            }
            $userAvatarSrc = frontendCoverSrc((string) ($_SESSION['user_avatar'] ?? ''));
            require_once __DIR__ . '/messaging.php';
            updateUserLastSeen($navPdo, (int) $_SESSION['user_id']);
            $navUnreadMessages = getUnreadMessagesCount($navPdo, (int) $_SESSION['user_id']);
        }
    } catch (PDOException $e) {
        error_log('Header categories query error: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo h($langCode); ?>" dir="<?php echo h($dir); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($fullTitle); ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Amiri:wght@700&family=Cairo:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/components.css?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/components.css'); ?>">
    <link rel="stylesheet" href="assets/css/frontend.css?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/frontend.css'); ?>">
</head>
<body>
<div id="liquidPageTransition" class="liquid-transition-overlay" aria-hidden="true">
    <svg class="liquid-wave-svg" viewBox="0 0 1440 320" preserveAspectRatio="none">
        <defs>
            <linearGradient id="liquidWaveGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#531828"/>
                <stop offset="55%" stop-color="#6B2135"/>
                <stop offset="100%" stop-color="#8C2D47"/>
            </linearGradient>
        </defs>
        <path class="liquid-wave-path" fill="url(#liquidWaveGrad)" d="M0,160 C320,280 620,40 960,160 C1200,240 1350,120 1440,140 L1440,320 L0,320 Z"></path>
    </svg>
    <div class="liquid-transition-fill"></div>
</div>
<script>
try {
    if (sessionStorage.getItem('khalil_liquid_nav') === '1') {
        document.getElementById('liquidPageTransition').classList.add('is-entering');
    }
} catch (e) {}
</script>
<header class="site-header">
    <div class="container navbar">
        <a href="index.php" class="navbar-brand">
            <span class="brand-logo" aria-hidden="true">
                <img src="assets/images/logo.svg" alt="" class="brand-logo-img">
            </span>
            <span class="brand-name"><?php echo h(t('site_name')); ?></span>
        </a>

        <button type="button" id="mobileMenuBtn" class="mobile-menu-btn" aria-label="<?php echo h(t('nav_menu_open')); ?>" aria-expanded="false">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>

        <nav id="navbarMenu" class="navbar-menu" aria-label="Main Navigation">
            <ul class="nav-links">
                <li>
                    <a href="index.php" class="nav-item <?php echo $activeNav === 'home' ? 'active' : ''; ?>">
                        <?php echo h(t('nav_home')); ?>
                    </a>
                </li>

                <li class="nav-dropdown" id="booksDropdown">
                    <button type="button" class="nav-item nav-dropdown-toggle <?php echo $activeNav === 'books' ? 'active' : ''; ?>" aria-expanded="false">
                        <span><?php echo h(t('nav_books')); ?></span>
                        <i class="fa-solid fa-chevron-down nav-dropdown-arrow" aria-hidden="true"></i>
                    </button>
                    <ul class="nav-dropdown-menu">
                        <li>
                            <a href="books.php" class="nav-dropdown-item">
                                <i class="fa-solid fa-book" aria-hidden="true"></i>
                                <span><?php echo h(t('nav_all_books')); ?></span>
                            </a>
                        </li>
                        <?php if (!empty($navCategories)): ?>
                            <li class="nav-dropdown-divider" role="separator"></li>
                            <?php foreach ($navCategories as $navCat): ?>
                                <li>
                                    <a href="books.php?category_id=<?php echo (int) $navCat['id']; ?>" class="nav-dropdown-item">
                                        <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                                        <span><?php echo h($navCat['name']); ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </li>

                <li>
                    <a href="community.php" class="nav-item <?php echo $activeNav === 'community' ? 'active' : ''; ?>">
                        <?php echo h(t('nav_community')); ?>
                    </a>
                </li>

                <?php if ($isLoggedIn): ?>
                    <li>
                        <a href="messages.php" class="nav-item nav-messages-link <?php echo $activeNav === 'messages' ? 'active' : ''; ?>">
                            <span><?php echo h(t('nav_messages')); ?></span>
                            <span id="navMessagesBadge" class="nav-unread-badge <?php echo $navUnreadMessages > 0 ? '' : 'hidden'; ?>">
                                <?php echo $navUnreadMessages > 99 ? '99+' : $navUnreadMessages; ?>
                            </span>
                        </a>
                    </li>
                <?php endif; ?>

                <li>
                    <a href="statistics.php" class="nav-item <?php echo $activeNav === 'statistics' ? 'active' : ''; ?>">
                        <?php echo h(t('nav_statistics')); ?>
                    </a>
                </li>

                <li>
                    <a href="leaderboard.php" class="nav-item <?php echo $activeNav === 'leaderboard' ? 'active' : ''; ?>">
                        <?php echo h(t('nav_leaderboard')); ?>
                    </a>
                </li>
            </ul>

            <div class="nav-actions">
                <a href="<?php echo h(getLangSwitchUrl()); ?>" class="lang-switch-btn" title="<?php echo h(t('lang_switch_title')); ?>">
                    <i class="fa-solid fa-language" aria-hidden="true"></i>
                    <span><?php echo h(t('lang_switch_label')); ?></span>
                </a>

                <?php if ($isLoggedIn): ?>
                    <a href="profile.php" class="user-pill no-underline" title="<?php echo h(t('profile_page_title')); ?>">
                        <span class="user-pill-avatar" aria-hidden="true">
                            <?php if ($userAvatarSrc !== ''): ?>
                                <img src="<?php echo h($userAvatarSrc); ?>" alt="<?php echo h($currentUserName); ?>">
                            <?php else: ?>
                                <?php echo h($userInitial); ?>
                            <?php endif; ?>
                        </span>
                        <span class="user-pill-name"><?php echo h($currentUserName); ?></span>
                    </a>
                    <a href="logout.php" class="btn btn-outline-danger btn-sm">
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                        <span><?php echo h(t('nav_logout')); ?></span>
                    </a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline btn-sm <?php echo $activeNav === 'login' ? 'active' : ''; ?>">
                        <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                        <span><?php echo h(t('nav_login')); ?></span>
                    </a>
                    <a href="register.php" class="btn btn-primary btn-sm <?php echo $activeNav === 'register' ? 'active' : ''; ?>">
                        <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                        <span><?php echo h(t('nav_register')); ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</header>
