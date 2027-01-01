<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/user_auth.php';
require_once __DIR__ . '/../includes/community.php';

requireAdminAuth();

$pdo = getDBConnection();
$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$pageTitle = 'إدارة المجتمع';
$activePage = 'community';

$tab = ($_GET['tab'] ?? 'posts') === 'reports' ? 'reports' : 'posts';
$search = trim((string) ($_GET['q'] ?? ''));
$reportStatus = (string) ($_GET['report_status'] ?? 'pending');
if (!in_array($reportStatus, ['all', 'pending', 'resolved', 'dismissed'], true)) {
    $reportStatus = 'pending';
}
$viewPostId = isset($_GET['post_id']) ? (int) $_GET['post_id'] : 0;
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');
    $returnTab = ($_POST['return_tab'] ?? 'posts') === 'reports' ? 'reports' : 'posts';
    $redirectUrl = 'community.php?tab=' . $returnTab;

    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو الطلب غير صالح.');
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($action === 'delete_post') {
        $postId = (int) ($_POST['post_id'] ?? 0);
        $res = deleteCommunityPost($pdo, $postId, null, true);
        if ($res['ok']) {
            setFlashMessage('success', 'تم حذف المنشور وجميع مرفقاته بنجاح.');
        } else {
            setFlashMessage('error', 'تعذر حذف المنشور.');
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($action === 'delete_comment') {
        $commentId = (int) ($_POST['comment_id'] ?? 0);
        $postId = (int) ($_POST['post_id'] ?? 0);
        $res = deletePostComment($pdo, $commentId, null, true);
        setFlashMessage($res['ok'] ? 'success' : 'error', $res['ok'] ? 'تم حذف التعليق بنجاح.' : 'تعذر حذف التعليق.');
        header('Location: community.php?tab=posts&post_id=' . $postId);
        exit;
    }

    if ($action === 'resolve_report' || $action === 'dismiss_report') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        $newStatus = $action === 'resolve_report' ? 'resolved' : 'dismissed';
        $stmt = $pdo->prepare(
            'UPDATE post_reports
             SET status = :status, reviewed_by = :admin_id, resolved_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            ':status'   => $newStatus,
            ':admin_id' => $adminId,
            ':id'       => $reportId,
        ]);
        setFlashMessage('success', $newStatus === 'resolved' ? 'تم تحديد البلاغ كمحلول.' : 'تم رفض البلاغ.');
        header('Location: community.php?tab=reports&report_status=' . urlencode((string) ($_POST['return_report_status'] ?? 'pending')));
        exit;
    }
}

// Community Statistics
$stats = [
    'posts'           => (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
    'comments'        => (int) $pdo->query('SELECT COUNT(*) FROM post_comments')->fetchColumn(),
    'reactions'       => (int) $pdo->query('SELECT COUNT(*) FROM post_reactions')->fetchColumn(),
    'pending_reports' => (int) $pdo->query("SELECT COUNT(*) FROM post_reports WHERE status = 'pending'")->fetchColumn(),
];

$viewPost = null;
$viewPostComments = [];
if ($viewPostId > 0) {
    $viewPost = getCommunityPostById($pdo, $viewPostId, 0);
    if ($viewPost) {
        $viewPostComments = getPostCommentsTree($pdo, $viewPostId);
    }
}

// Posts list
$postsList = [];
$postsTotalPages = 1;
if ($tab === 'posts' && $viewPost === null) {
    $whereSql = '';
    $params = [];
    if ($search !== '') {
        $whereSql = 'WHERE (p.content LIKE :q OR u.name LIKE :q2)';
        $params[':q'] = '%' . $search . '%';
        $params[':q2'] = '%' . $search . '%';
    }
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts p INNER JOIN users u ON u.id = p.user_id $whereSql");
    $countStmt->execute($params);
    $totalPosts = (int) $countStmt->fetchColumn();
    $postsTotalPages = max(1, (int) ceil($totalPosts / $perPage));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT p.id, p.user_id, p.content, p.created_at, u.name AS author_name,
                   (SELECT COUNT(*) FROM post_images pi WHERE pi.post_id = p.id) AS images_count,
                   (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) AS comments_count,
                   (SELECT COUNT(*) FROM post_reactions pr WHERE pr.post_id = p.id) AS reactions_count,
                   (SELECT COUNT(*) FROM post_reports prp WHERE prp.post_id = p.id AND prp.status = 'pending') AS pending_reports
            FROM posts p
            INNER JOIN users u ON u.id = p.user_id
            $whereSql
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $postsList = $stmt->fetchAll();
}

// Reports list
$reportsList = [];
if ($tab === 'reports') {
    $rWhere = $reportStatus !== 'all' ? 'WHERE r.status = :status' : '';
    $rSql = "SELECT r.id, r.post_id, r.user_id, r.reason, r.details, r.status, r.created_at,
                    reporter.name AS reporter_name,
                    p.content AS post_content,
                    author.name AS author_name
             FROM post_reports r
             INNER JOIN users reporter ON reporter.id = r.user_id
             INNER JOIN posts p ON p.id = r.post_id
             INNER JOIN users author ON author.id = p.user_id
             $rWhere
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT 50";
    $rStmt = $pdo->prepare($rSql);
    if ($reportStatus !== 'all') {
        $rStmt->bindValue(':status', $reportStatus, PDO::PARAM_STR);
    }
    $rStmt->execute();
    $reportsList = $rStmt->fetchAll();
}

$flash = getFlashMessage();
$csrfToken = generateCsrfToken();

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/sidebar.php';
?>
    <div class="main-wrapper">
        <?php require __DIR__ . '/includes/header.php'; ?>

        <main class="dashboard-content">
            <?php if ($flash !== null): ?>
                <div class="alert-banner <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                    <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                    <span><?php echo e($flash['message']); ?></span>
                </div>
            <?php endif; ?>

            <section class="stats-grid" style="margin-bottom: 24px;">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-newspaper" aria-hidden="true"></i></div>
                    <div class="stat-info">
                        <span class="stat-value"><?php echo $stats['posts']; ?></span>
                        <span class="stat-label">إجمالي المنشورات</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-comments" aria-hidden="true"></i></div>
                    <div class="stat-info">
                        <span class="stat-value"><?php echo $stats['comments']; ?></span>
                        <span class="stat-label">التعليقات والردود</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-heart" aria-hidden="true"></i></div>
                    <div class="stat-info">
                        <span class="stat-value"><?php echo $stats['reactions']; ?></span>
                        <span class="stat-label">التفاعلات</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-flag" aria-hidden="true"></i></div>
                    <div class="stat-info">
                        <span class="stat-value"><?php echo $stats['pending_reports']; ?></span>
                        <span class="stat-label">بلاغات قيد المراجعة</span>
                    </div>
                </div>
            </section>

            <section class="card-panel">
                <div class="card-panel-header">
                    <h2 class="card-panel-title">
                        <i class="fa-solid fa-users" aria-hidden="true"></i>
                        إدارة مجتمع خليل
                    </h2>
                    <div class="table-actions">
                        <a href="community.php?tab=posts" class="btn btn-sm <?php echo $tab === 'posts' ? 'btn-primary' : 'btn-outline'; ?>">
                            المنشورات (<?php echo $stats['posts']; ?>)
                        </a>
                        <a href="community.php?tab=reports" class="btn btn-sm <?php echo $tab === 'reports' ? 'btn-primary' : 'btn-outline'; ?>">
                            البلاغات (<?php echo $stats['pending_reports']; ?>)
                        </a>
                    </div>
                </div>

                <?php if ($viewPost !== null): ?>
                    <div style="margin-bottom: 18px;">
                        <a href="community.php?tab=posts" class="btn btn-outline btn-sm">العودة إلى جميع المنشورات</a>
                    </div>
                    <div style="border: 1px solid var(--border, #e5e7eb); border-radius: 12px; padding: 18px; margin-bottom: 20px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:12px;flex-wrap:wrap;">
                            <div>
                                <strong><?php echo e((string) $viewPost['author_name']); ?></strong>
                                <span style="color:#6b7280;font-size:0.88rem;margin-inline-start:8px;"><?php echo e((string) $viewPost['created_at']); ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <a href="../post-details.php?id=<?php echo (int) $viewPost['id']; ?>" target="_blank" class="btn btn-outline btn-sm">عرض في الموقع</a>
                                <form method="POST" action="community.php" onsubmit="return confirm('هل أنت متأكد من حذف هذا المنشور؟');">
                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                    <input type="hidden" name="action" value="delete_post">
                                    <input type="hidden" name="post_id" value="<?php echo (int) $viewPost['id']; ?>">
                                    <input type="hidden" name="return_tab" value="posts">
                                    <button type="submit" class="btn btn-danger btn-sm">حذف المنشور</button>
                                </form>
                            </div>
                        </div>
                        <p style="white-space:pre-wrap;margin-bottom:12px;"><?php echo e((string) ($viewPost['content'] ?? '')); ?></p>
                        <?php if (!empty($viewPost['images'])): ?>
                            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                                <?php foreach ($viewPost['images'] as $img): ?>
                                    <img src="../<?php echo e((string) $img['image_path']); ?>" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:8px;">
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <h3 style="margin-bottom:12px;">التعليقات والردود (<?php echo (int) $viewPost['comments_count']; ?>)</h3>
                    <?php if (empty($viewPostComments)): ?>
                        <p style="color:#6b7280;">لا توجد تعليقات على هذا المنشور.</p>
                    <?php else: ?>
                        <?php foreach ($viewPostComments as $c): ?>
                            <div style="border:1px solid #e5e7eb;border-radius:10px;padding:12px;margin-bottom:10px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                                    <div>
                                        <strong><?php echo e((string) $c['author_name']); ?></strong>
                                        <small style="color:#6b7280;margin-inline-start:8px;"><?php echo e((string) $c['created_at']); ?></small>
                                    </div>
                                    <form method="POST" action="community.php" onsubmit="return confirm('حذف التعليق؟');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                        <input type="hidden" name="action" value="delete_comment">
                                        <input type="hidden" name="comment_id" value="<?php echo (int) $c['id']; ?>">
                                        <input type="hidden" name="post_id" value="<?php echo (int) $viewPost['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">حذف</button>
                                    </form>
                                </div>
                                <p style="margin-top:6px;"><?php echo e((string) $c['content']); ?></p>
                                <?php if (!empty($c['replies'])): ?>
                                    <div style="margin-top:10px;padding-inline-start:20px;border-inline-start:2px solid #e5e7eb;">
                                        <?php foreach ($c['replies'] as $r): ?>
                                            <div style="padding:8px 0;display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                                                <div>
                                                    <strong><?php echo e((string) $r['author_name']); ?></strong>
                                                    <small style="color:#6b7280;"><?php echo e((string) $r['created_at']); ?></small>
                                                    <p><?php echo e((string) $r['content']); ?></p>
                                                </div>
                                                <form method="POST" action="community.php" onsubmit="return confirm('حذف الرد؟');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                    <input type="hidden" name="action" value="delete_comment">
                                                    <input type="hidden" name="comment_id" value="<?php echo (int) $r['id']; ?>">
                                                    <input type="hidden" name="post_id" value="<?php echo (int) $viewPost['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">حذف</button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                <?php elseif ($tab === 'posts'): ?>
                    <form method="GET" action="community.php" class="toolbar-form" style="margin-bottom: 18px; display: flex; gap: 10px; flex-wrap: wrap;">
                        <input type="hidden" name="tab" value="posts">
                        <input type="text" name="q" class="form-control" style="max-width: 340px;" placeholder="ابحث في نص المنشور أو اسم الكاتب..." value="<?php echo e($search); ?>">
                        <button type="submit" class="btn btn-primary btn-sm">بحث</button>
                        <?php if ($search !== ''): ?>
                            <a href="community.php?tab=posts" class="btn btn-outline btn-sm">إعادة ضبط</a>
                        <?php endif; ?>
                    </form>

                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>الكاتب</th>
                                    <th>المحتوى</th>
                                    <th>الصور</th>
                                    <th>التفاعلات</th>
                                    <th>التعليقات</th>
                                    <th>البلاغات</th>
                                    <th>التاريخ</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($postsList)): ?>
                                    <tr><td colspan="9" style="text-align:center;">لا توجد منشورات.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($postsList as $p): ?>
                                        <tr>
                                            <td><?php echo (int) $p['id']; ?></td>
                                            <td><?php echo e((string) $p['author_name']); ?></td>
                                            <td><?php echo e(truncateText((string) ($p['content'] ?? '[صور فقط]'), 70)); ?></td>
                                            <td><?php echo (int) $p['images_count']; ?></td>
                                            <td><?php echo (int) $p['reactions_count']; ?></td>
                                            <td><?php echo (int) $p['comments_count']; ?></td>
                                            <td><?php echo (int) $p['pending_reports']; ?></td>
                                            <td><?php echo e(date('Y-m-d H:i', strtotime((string) $p['created_at']))); ?></td>
                                            <td style="display:flex;gap:6px;flex-wrap:wrap;">
                                                <a href="community.php?tab=posts&post_id=<?php echo (int) $p['id']; ?>" class="btn btn-outline btn-sm">التفاصيل</a>
                                                <form method="POST" action="community.php" onsubmit="return confirm('هل أنت متأكد من حذف هذا المنشور؟');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                    <input type="hidden" name="action" value="delete_post">
                                                    <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                                                    <input type="hidden" name="return_tab" value="posts">
                                                    <button type="submit" class="btn btn-danger btn-sm">حذف</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($postsTotalPages > 1): ?>
                        <div class="pagination-wrap" style="margin-top:16px;">
                            <?php for ($p = 1; $p <= $postsTotalPages; $p++): ?>
                                <a href="community.php?tab=posts&page=<?php echo $p; ?>&q=<?php echo urlencode($search); ?>" class="btn btn-sm <?php echo $p === $page ? 'btn-primary' : 'btn-outline'; ?>"><?php echo $p; ?></a>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="table-actions" style="margin-bottom: 16px;">
                        <a href="community.php?tab=reports&report_status=pending" class="btn btn-sm <?php echo $reportStatus === 'pending' ? 'btn-primary' : 'btn-outline'; ?>">قيد المراجعة</a>
                        <a href="community.php?tab=reports&report_status=resolved" class="btn btn-sm <?php echo $reportStatus === 'resolved' ? 'btn-primary' : 'btn-outline'; ?>">تم الحل</a>
                        <a href="community.php?tab=reports&report_status=dismissed" class="btn btn-sm <?php echo $reportStatus === 'dismissed' ? 'btn-primary' : 'btn-outline'; ?>">مرفوضة</a>
                        <a href="community.php?tab=reports&report_status=all" class="btn btn-sm <?php echo $reportStatus === 'all' ? 'btn-primary' : 'btn-outline'; ?>">الكل</a>
                    </div>

                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المبلّغ</th>
                                    <th>السبب</th>
                                    <th>المنشور</th>
                                    <th>الحالة</th>
                                    <th>التاريخ</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($reportsList)): ?>
                                    <tr><td colspan="7" style="text-align:center;">لا توجد بلاغات.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($reportsList as $rep): ?>
                                        <tr>
                                            <td><?php echo (int) $rep['id']; ?></td>
                                            <td><?php echo e((string) $rep['reporter_name']); ?></td>
                                            <td>
                                                <strong><?php echo e((string) $rep['reason']); ?></strong>
                                                <?php if (!empty($rep['details'])): ?>
                                                    <div style="font-size:0.82rem;color:#6b7280;"><?php echo e(truncateText((string) $rep['details'], 60)); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="community.php?tab=posts&post_id=<?php echo (int) $rep['post_id']; ?>">
                                                    #<?php echo (int) $rep['post_id']; ?> - <?php echo e(truncateText((string) ($rep['post_content'] ?? '[صور]'), 45)); ?>
                                                </a>
                                            </td>
                                            <td><?php echo e((string) $rep['status']); ?></td>
                                            <td><?php echo e(date('Y-m-d H:i', strtotime((string) $rep['created_at']))); ?></td>
                                            <td style="display:flex;gap:6px;flex-wrap:wrap;">
                                                <?php if ($rep['status'] === 'pending'): ?>
                                                    <form method="POST" action="community.php">
                                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                        <input type="hidden" name="action" value="resolve_report">
                                                        <input type="hidden" name="report_id" value="<?php echo (int) $rep['id']; ?>">
                                                        <input type="hidden" name="return_report_status" value="<?php echo e($reportStatus); ?>">
                                                        <button type="submit" class="btn btn-primary btn-sm">حل</button>
                                                    </form>
                                                    <form method="POST" action="community.php">
                                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                        <input type="hidden" name="action" value="dismiss_report">
                                                        <input type="hidden" name="report_id" value="<?php echo (int) $rep['id']; ?>">
                                                        <input type="hidden" name="return_report_status" value="<?php echo e($reportStatus); ?>">
                                                        <button type="submit" class="btn btn-outline btn-sm">رفض</button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="POST" action="community.php" onsubmit="return confirm('حذف المنشور المخالف نهائياً؟');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                    <input type="hidden" name="action" value="delete_post">
                                                    <input type="hidden" name="post_id" value="<?php echo (int) $rep['post_id']; ?>">
                                                    <input type="hidden" name="return_tab" value="reports">
                                                    <button type="submit" class="btn btn-danger btn-sm">حذف المنشور</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
    <script src="../assets/js/main.js"></script>
</body>
</html>
