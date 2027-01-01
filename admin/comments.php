<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/points.php';

requireAdminAuth();

$pdo = getDBConnection();
$pageTitle = 'إدارة التعليقات';
$activePage = 'comments';

const ADMIN_COMMENTS_PER_PAGE = 15;

$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'pending', 'approved', 'rejected'], true)) {
    $statusFilter = 'all';
}
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');
    $commentId = (int) ($_POST['comment_id'] ?? 0);

    $redirectParams = [];
    if (isset($_POST['return_status']) && in_array($_POST['return_status'], ['all', 'pending', 'approved', 'rejected'], true)) {
        $redirectParams['status'] = $_POST['return_status'];
    }
    if (!empty($_POST['return_q'])) {
        $redirectParams['q'] = trim((string) $_POST['return_q']);
    }
    $redirectUrl = 'comments.php' . (!empty($redirectParams) ? '?' . http_build_query($redirectParams) : '');

    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو الطلب غير صالح.');
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($commentId <= 0) {
        setFlashMessage('error', 'معرّف التعليق غير صالح.');
        header('Location: ' . $redirectUrl);
        exit;
    }

    try {
        $cStmt = $pdo->prepare('SELECT id, user_id, status FROM book_comments WHERE id = :id LIMIT 1');
        $cStmt->execute([':id' => $commentId]);
        $commentRow = $cStmt->fetch();

        if (!$commentRow) {
            setFlashMessage('error', 'التعليق غير موجود.');
        } elseif ($action === 'approve') {
            $pdo->beginTransaction();

            $updStmt = $pdo->prepare("UPDATE book_comments SET status = 'approved' WHERE id = :id");
            $updStmt->execute([':id' => $commentId]);

            $pointsResult = awardCommentPoints($pdo, (int) $commentRow['user_id'], $commentId);
            if ($pointsResult['reason'] === 'error' || $pointsResult['reason'] === 'user_not_found') {
                throw new RuntimeException('Failed to award comment points.');
            }

            $pdo->commit();

            if ($pointsResult['awarded']) {
                setFlashMessage('success', 'تمت الموافقة على التعليق ونشره، وتم منح القارئ 10 نقاط.');
            } else {
                setFlashMessage('success', 'تمت الموافقة على التعليق ونشره.');
            }
        } elseif ($action === 'reject') {
            $updStmt = $pdo->prepare("UPDATE book_comments SET status = 'rejected' WHERE id = :id");
            $updStmt->execute([':id' => $commentId]);
            setFlashMessage('success', 'تم رفض التعليق ولن يظهر للزوار.');
        } elseif ($action === 'delete') {
            $delStmt = $pdo->prepare('DELETE FROM book_comments WHERE id = :id');
            $delStmt->execute([':id' => $commentId]);
            setFlashMessage('success', 'تم حذف التعليق بنجاح.');
        } else {
            setFlashMessage('error', 'إجراء غير صالح.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Admin comments action error: ' . $e->getMessage());
        setFlashMessage('error', 'حدث خطأ أثناء تنفيذ العملية.');
    }

    header('Location: ' . $redirectUrl);
    exit;
}

$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
try {
    $cntRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM book_comments GROUP BY status')->fetchAll();
    foreach ($cntRows as $r) {
        $st = (string) $r['status'];
        $cnt = (int) $r['cnt'];
        if (isset($counts[$st])) {
            $counts[$st] = $cnt;
        }
        $counts['all'] += $cnt;
    }
} catch (PDOException $e) {
    error_log('Admin comments counts error: ' . $e->getMessage());
}

$whereParts = [];
$params = [];

if ($statusFilter !== 'all') {
    $whereParts[] = 'c.status = :status';
    $params[':status'] = $statusFilter;
}

if ($search !== '') {
    $whereParts[] = '(c.comment LIKE :q1 OR u.name LIKE :q2 OR b.title LIKE :q3)';
    $like = '%' . $search . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

$whereSql = !empty($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$totalRows = 0;
$totalPages = 1;
$comments = [];

try {
    $countSql = "SELECT COUNT(*)
                 FROM book_comments c
                 INNER JOIN users u ON u.id = c.user_id
                 INNER JOIN books b ON b.id = c.book_id
                 {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / ADMIN_COMMENTS_PER_PAGE));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * ADMIN_COMMENTS_PER_PAGE;

    $listSql = "SELECT c.id, c.book_id, c.user_id, c.comment, c.status, c.created_at,
                       u.name AS user_name, u.email AS user_email,
                       b.title AS book_title
                FROM book_comments c
                INNER JOIN users u ON u.id = c.user_id
                INNER JOIN books b ON b.id = c.book_id
                {$whereSql}
                ORDER BY (c.status = 'pending') DESC, c.created_at DESC, c.id DESC
                LIMIT :limit OFFSET :offset";
    $listStmt = $pdo->prepare($listSql);
    foreach ($params as $k => $v) {
        $listStmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', ADMIN_COMMENTS_PER_PAGE, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $comments = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Admin comments list error: ' . $e->getMessage());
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

            <section class="card-panel">
                <div class="card-panel-header">
                    <h2 class="card-panel-title">
                        <i class="fa-solid fa-comments" aria-hidden="true"></i>
                        مراجعة واعتماد التعليقات
                    </h2>
                    <div class="table-actions">
                        <a href="comments.php?status=all" class="btn btn-sm <?php echo $statusFilter === 'all' ? 'btn-primary' : 'btn-outline'; ?>">
                            الكل (<?php echo $counts['all']; ?>)
                        </a>
                        <a href="comments.php?status=pending" class="btn btn-sm <?php echo $statusFilter === 'pending' ? 'btn-primary' : 'btn-outline'; ?>">
                            قيد الانتظار (<?php echo $counts['pending']; ?>)
                        </a>
                        <a href="comments.php?status=approved" class="btn btn-sm <?php echo $statusFilter === 'approved' ? 'btn-primary' : 'btn-outline'; ?>">
                            مقبولة (<?php echo $counts['approved']; ?>)
                        </a>
                        <a href="comments.php?status=rejected" class="btn btn-sm <?php echo $statusFilter === 'rejected' ? 'btn-primary' : 'btn-outline'; ?>">
                            مرفوضة (<?php echo $counts['rejected']; ?>)
                        </a>
                    </div>
                </div>

                <form method="GET" action="comments.php" class="toolbar-form" style="margin-bottom: 18px; display: flex; gap: 10px; flex-wrap: wrap;">
                    <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
                    <input
                        type="text"
                        name="q"
                        class="form-control"
                        style="max-width: 340px;"
                        placeholder="ابحث في نص التعليق أو اسم القارئ أو الكتاب..."
                        value="<?php echo e($search); ?>"
                    >
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <span>بحث</span>
                    </button>
                    <?php if ($search !== ''): ?>
                        <a href="comments.php?status=<?php echo e($statusFilter); ?>" class="btn btn-outline btn-sm">إعادة ضبط</a>
                    <?php endif; ?>
                </form>

                <div class="data-table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>القارئ</th>
                                <th>الكتاب</th>
                                <th>التعليق</th>
                                <th>الحالة</th>
                                <th>التاريخ</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($comments)): ?>
                                <tr>
                                    <td colspan="7" class="text-center">لا توجد تعليقات مطابقة حالياً.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($comments as $item): ?>
                                    <?php
                                    $st = (string) $item['status'];
                                    $badgeClass = $st === 'approved' ? 'badge-sky' : ($st === 'rejected' ? 'badge-bronze' : 'badge-gold');
                                    $statusLabel = $st === 'approved' ? 'مقبول' : ($st === 'rejected' ? 'مرفوض' : 'قيد الانتظار');
                                    ?>
                                    <tr>
                                        <td><?php echo (int) $item['id']; ?></td>
                                        <td>
                                            <strong><?php echo e($item['user_name']); ?></strong>
                                            <div style="font-size: 0.78rem; color: var(--text-muted);" dir="ltr"><?php echo e($item['user_email']); ?></div>
                                        </td>
                                        <td>
                                            <a href="../book-details.php?id=<?php echo (int) $item['book_id']; ?>" target="_blank" rel="noopener">
                                                <?php echo e($item['book_title']); ?>
                                            </a>
                                        </td>
                                        <td style="max-width: 340px; white-space: pre-wrap; word-break: break-word;">
                                            <?php echo e($item['comment']); ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $badgeClass; ?>"><?php echo e($statusLabel); ?></span>
                                        </td>
                                        <td style="white-space: nowrap;">
                                            <?php echo e(date('Y-m-d H:i', strtotime((string) $item['created_at']))); ?>
                                        </td>
                                        <td>
                                            <div class="table-actions">
                                                <?php if ($st !== 'approved'): ?>
                                                    <form method="POST" action="comments.php" style="display: inline;">
                                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                        <input type="hidden" name="action" value="approve">
                                                        <input type="hidden" name="comment_id" value="<?php echo (int) $item['id']; ?>">
                                                        <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
                                                        <input type="hidden" name="return_q" value="<?php echo e($search); ?>">
                                                        <button type="submit" class="btn btn-primary btn-sm" title="موافقة ونشر (+10 نقاط)">
                                                            <i class="fa-solid fa-check" aria-hidden="true"></i>
                                                            <span>موافقة</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($st !== 'rejected'): ?>
                                                    <form method="POST" action="comments.php" style="display: inline;">
                                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                        <input type="hidden" name="action" value="reject">
                                                        <input type="hidden" name="comment_id" value="<?php echo (int) $item['id']; ?>">
                                                        <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
                                                        <input type="hidden" name="return_q" value="<?php echo e($search); ?>">
                                                        <button type="submit" class="btn btn-outline btn-sm" title="رفض">
                                                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                                            <span>رفض</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <form method="POST" action="comments.php" style="display: inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذا التعليق؟');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="comment_id" value="<?php echo (int) $item['id']; ?>">
                                                    <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
                                                    <input type="hidden" name="return_q" value="<?php echo e($search); ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="حذف">
                                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPages > 1): ?>
                    <div class="pagination-wrap" style="margin-top: 18px; display: flex; gap: 6px; flex-wrap: wrap;">
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <?php
                            $pUrl = 'comments.php?' . http_build_query([
                                'status' => $statusFilter,
                                'q'      => $search,
                                'page'   => $p,
                            ]);
                            ?>
                            <a href="<?php echo e($pUrl); ?>" class="btn btn-sm <?php echo $p === $page ? 'btn-primary' : 'btn-outline'; ?>">
                                <?php echo $p; ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>
