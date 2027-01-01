<?php

$activePage = $activePage ?? 'dashboard';
?>
<div id="sidebarOverlay" class="sidebar-overlay" aria-hidden="true"></div>

<aside id="adminSidebar" class="sidebar" aria-label="القائمة الجانبية">
    <div class="sidebar-brand">
        <div class="sidebar-brand-icon" aria-hidden="true">
            <img src="../assets/images/logo.svg" alt="" style="width:100%;height:100%;border-radius:inherit;display:block;">
        </div>
        <div class="sidebar-brand-text">
            <span class="sidebar-brand-title">KHALIL LIBRARY</span>
            <span class="sidebar-brand-sub">لوحة الإدارة</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>">
            <i class="fa-solid fa-gauge-high" aria-hidden="true"></i>
            <span>لوحة التحكم</span>
        </a>

        <a href="books.php" class="nav-link <?php echo $activePage === 'books' ? 'active' : ''; ?>">
            <i class="fa-solid fa-book" aria-hidden="true"></i>
            <span>الكتب</span>
        </a>

        <a href="gaza_research.php" class="nav-link <?php echo $activePage === 'gaza_research' ? 'active' : ''; ?>">
            <i class="fa-solid fa-file-shield" aria-hidden="true"></i>
            <span>أبحاث واستيراد ملفات غزة PDF</span>
        </a>

        <a href="categories.php" class="nav-link <?php echo $activePage === 'categories' ? 'active' : ''; ?>">
            <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
            <span>التصنيفات</span>
        </a>

        <a href="users.php" class="nav-link <?php echo $activePage === 'users' ? 'active' : ''; ?>">
            <i class="fa-solid fa-users" aria-hidden="true"></i>
            <span>المستخدمون</span>
        </a>

        <a href="comments.php" class="nav-link <?php echo $activePage === 'comments' ? 'active' : ''; ?>">
            <i class="fa-solid fa-comments" aria-hidden="true"></i>
            <span>التعليقات</span>
        </a>

        <a href="community.php" class="nav-link <?php echo $activePage === 'community' ? 'active' : ''; ?>">
            <i class="fa-solid fa-users" aria-hidden="true"></i>
            <span>المجتمع</span>
        </a>

        <a href="messages.php" class="nav-link <?php echo $activePage === 'messages' ? 'active' : ''; ?>">
            <i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i>
            <span>بلاغات الرسائل</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="logout.php" class="nav-link nav-link-logout">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
            <span>تسجيل الخروج</span>
        </a>
    </div>
</aside>
