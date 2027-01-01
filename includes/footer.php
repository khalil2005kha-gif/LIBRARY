<?php

?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand-col">
                <a href="index.php" class="navbar-brand footer-logo">
                    <span class="brand-logo" aria-hidden="true">
                        <i class="fa-solid fa-book-open"></i>
                    </span>
                    <span class="brand-name"><?php echo h(t('site_name')); ?></span>
                </a>
                <p class="footer-desc">
                    <?php echo h(t('footer_desc')); ?>
                </p>
            </div>

            <div>
                <h3 class="footer-heading"><?php echo h(t('footer_quick_links')); ?></h3>
                <ul class="footer-links">
                    <li><a href="index.php"><?php echo h(t('nav_home')); ?></a></li>
                    <li><a href="books.php"><?php echo h(t('footer_browse_books')); ?></a></li>
                    <li><a href="community.php"><?php echo h(t('nav_community')); ?></a></li>
                    <li><a href="statistics.php"><?php echo h(t('nav_statistics')); ?></a></li>
                    <li><a href="leaderboard.php"><?php echo h(t('nav_leaderboard')); ?></a></li>
                </ul>
            </div>

            <div>
                <h3 class="footer-heading"><?php echo h(t('footer_account')); ?></h3>
                <ul class="footer-links">
                    <?php if (isUserLoggedIn()): ?>
                        <li><a href="profile.php"><?php echo h(t('profile_page_title')); ?></a></li>
                        <li><a href="logout.php"><?php echo h(t('nav_logout')); ?></a></li>
                    <?php else: ?>
                        <li><a href="login.php"><?php echo h(t('nav_login')); ?></a></li>
                        <li><a href="register.php"><?php echo h(t('footer_create_account')); ?></a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>&copy; <?php echo date('Y'); ?> <?php echo h(t('site_name')); ?>. <?php echo h(t('footer_rights')); ?></p>
        </div>
    </div>
</footer>
