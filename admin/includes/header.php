<?php

$pageTitle = $pageTitle ?? 'لوحة التحكم';
$adminName = $_SESSION['admin_name'] ?? 'المدير';
$adminInitial = mb_substr($adminName, 0, 1, 'UTF-8');
?>
<header class="topbar">
    <div class="topbar-right">
        <button type="button" id="sidebarToggle" class="sidebar-toggle" aria-label="تبديل القائمة الجانبية">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <h1 class="page-heading"><?php echo e($pageTitle); ?></h1>
    </div>

    <div class="topbar-left">
        <a href="../index.php" class="sidebar-toggle" title="الذهاب إلى الصفحة الرئيسية للموقع" aria-label="الذهاب إلى الصفحة الرئيسية للموقع">
            <i class="fa-solid fa-globe" aria-hidden="true"></i>
        </a>
        <div class="admin-badge">
            <div class="admin-avatar" aria-hidden="true"><?php echo e($adminInitial); ?></div>
            <div class="admin-meta">
                <span class="admin-name"><?php echo e($adminName); ?></span>
                <span class="admin-role">مدير النظام</span>
            </div>
        </div>
    </div>
</header>
