<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/user_auth.php';
require_once __DIR__ . '/../includes/messaging.php';

requireAdminAuth();

$pdo = getDBConnection();
$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$pageTitle = 'بلاغات الرسائل الخاصة';
$activePage = 'messages';

$statusFilter = (string) ($_GET['status'] ?? 'pending');
if (!in_array($statusFilter, ['all', 'pending', 'reviewed', 'resolved'], true)) {
    $statusFilter = 'pending';
}
$viewReportId = isset($_GET['report_id']) ? (int) $_GET['report_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');
    $returnStatus = (string) ($_POST['return_status'] ?? 'pending');
    if (!in_array($returnStatus, ['all', 'pending', 'reviewed', 'resolved'], true)) {
        $returnStatus = 'pending';
    }

    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو الطلب غير صالح.');
        header('Location: messages.php?status=' . urlencode($returnStatus));
        exit;
    }

    if ($action === 'update_report_status') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        $newStatus = (string) ($_POST['new_status'] ?? 'reviewed');
        $adminNotes = trim((string) ($_POST['admin_notes'] ?? ''));

        if (!in_array($newStatus, ['pending', 'reviewed', 'resolved'], true)) {
            $newStatus = 'reviewed';
        }

        $upd = $pdo->prepare(
            'UPDATE message_reports
             SET status = :status, reviewed_by = :admin_id, admin_notes = :notes, reviewed_at = NOW()
             WHERE id = :id'
        );
        $upd->execute([
            ':status'   => $newStatus,
            ':admin_id' => $adminId,
            ':notes'    => $adminNotes !== '' ? $adminNotes : null,
            ':id'       => $reportId,
        ]);

        logAdminMessagingAudit(
            $pdo,
            $adminId,
            'update_report_status_' . $newStatus,
            'message_report',
            $reportId,
            $adminNotes !== '' ? ('Notes: ' . $adminNotes) : 'Updated report status to ' . $newStatus
        );

        setFlashMessage('success', 'تم تحديث حالة البلاغ وتسجيل الإجراء في سجل التدقيق.');
        header('Location: messages.php?status=' . urlencode($returnStatus) . ($reportId > 0 ? '&report_id=' . $reportId : ''));
        exit;
    }

    if ($action === 'delete_reported_message') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        $messageId = (int) ($_POST['message_id'] ?? 0);

        $repStmt = $pdo->prepare('SELECT id, conversation_id, message_id FROM message_reports WHERE id = :rid LIMIT 1');
        $repStmt->execute([':rid' => $reportId]);
        $rep = $repStmt->fetch();

        if ($rep && $messageId > 0) {
            $msgStmt = $pdo->prepare('SELECT id, image_path FROM messages WHERE id = :mid AND conversation_id = :cid LIMIT 1');
            $msgStmt->execute([':mid' => $messageId, ':cid' => (int) $rep['conversation_id']]);
            $msg = $msgStmt->fetch();

            if ($msg) {
                if (!empty($msg['image_path'])) {
                    $fullPath = realpath(__DIR__ . '/../' . $msg['image_path']);
                    $msgRoot = realpath(__DIR__ . '/../assets/uploads/messages');
                    if ($fullPath && $msgRoot && str_starts_with($fullPath, $msgRoot) && is_file($fullPath)) {
                        @unlink($fullPath);
                    }
                }
                $del = $pdo->prepare('DELETE FROM messages WHERE id = :mid');
                $del->execute([':mid' => $messageId]);

                logAdminMessagingAudit(
                    $pdo,
                    $adminId,
                    'delete_reported_message',
                    'message',
                    $messageId,
                    'Deleted reported message #' . $messageId . ' from report #' . $reportId
                );

                setFlashMessage('success', 'تم حذف الرسالة المخالفة بنجاح.');
            }
        }

        header('Location: messages.php?status=' . urlencode($returnStatus) . '&report_id=' . $reportId);
        exit;
    }
}

$stats = [
    'pending'  => (int) $pdo->query("SELECT COUNT(*) FROM message_reports WHERE status = 'pending'")->fetchColumn(),
    'reviewed' => (int) $pdo->query("SELECT COUNT(*) FROM message_reports WHERE status = 'reviewed'")->fetchColumn(),
    'resolved' => (int) $pdo->query("SELECT COUNT(*) FROM message_reports WHERE status = 'resolved'")->fetchColumn(),
    'total'    => (int) $pdo->query('SELECT COUNT(*) FROM message_reports')->fetchColumn(),
];

$viewReport = null;
$contextMessages = [];
if ($viewReportId > 0) {
    $rStmt = $pdo->prepare(
        'SELECT mr.*,
                reporter.name AS reporter_name,
                reported.name AS reported_name,
                adm.name AS reviewer_name
         FROM message_reports mr
         INNER JOIN users reporter ON reporter.id = mr.reporter_id
         INNER JOIN users reported ON reported.id = mr.reported_user_id
         LEFT JOIN admins adm ON adm.id = mr.reviewed_by
         WHERE mr.id = :id
         LIMIT 1'
    );
    $rStmt->execute([':id' => $viewReportId]);
    $viewReport = $rStmt->fetch();

    if ($viewReport) {
        logAdminMessagingAudit(
            $pdo,
            $adminId,
            'inspect_report',
            'message_report',
            $viewReportId,
            'Inspected report #' . $viewReportId . ' (conversation #' . (int) $viewReport['conversation_id'] . ')'
        );

        $ctxStmt = $pdo->prepare(
            'SELECT m.id, m.sender_id, m.message_type, m.message_content, m.image_path, m.created_at,
                    u.name AS sender_name
             FROM messages m
             INNER JOIN users u ON u.id = m.sender_id
             WHERE m.conversation_id = :cid
             ORDER BY m.id DESC
             LIMIT 30'
        );
        $ctxStmt->execute([':cid' => (int) $viewReport['conversation_id']]);
        $contextMessages = array_reverse($ctxStmt->fetchAll());
    }
}

$whereSql = $statusFilter !== 'all' ? 'WHERE mr.status = :status' : '';
$listStmt = $pdo->prepare(
    "SELECT mr.id, mr.reporter_id, mr.reported_user_id, mr.conversation_id, mr.message_id,
            mr.reason, mr.details, mr.status, mr.created_at,
            reporter.name AS reporter_name,
            reported.name AS reported_name
     FROM message_reports mr
     INNER JOIN users reporter ON reporter.id = mr.reporter_id
     INNER JOIN users reported ON reported.id = mr.reported_user_id
     {$whereSql}
     ORDER BY mr.created_at DESC, mr.id DESC
     LIMIT 60"
);
if ($statusFilter !== 'all') {
    $listStmt->bindValue(':status', $statusFilter, PDO::PARAM_STR);
}
$listStmt->execute();
$reports = $listStmt->fetchAll();

$auditLogs = $pdo->query(
    'SELECT l.*, a.name AS admin_name
     FROM admin_audit_logs l
     INNER JOIN admins a ON a.id = l.admin_id
     ORDER BY l.id DESC
     LIMIT 15'
)->fetchAll();

$csrfToken = generateCsrfToken();
$flash = getFlashMessage();

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/sidebar.php';
?>
<div class="main-wrapper">
    <?php require __DIR__ . '/includes/header.php'; ?>

    <main class="main-content">
        <?php if ($flash): ?>
            <div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : 'error'; ?>" role="alert">
                <?php echo e($flash['message']); ?>
            </div>
        <?php endif; ?>

        <!-- Stats -->
        <section class="stats-grid" style="margin-bottom: 24px;">
            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(234, 179, 8, 0.14); color: #b45309;">
                    <i class="fa-solid fa-clock" aria-hidden="true"></i>
                </div>
                <div class="stat-info">
                    <span class="stat-label">بلاغات قيد الانتظار</span>
                    <strong class="stat-value"><?php echo $stats['pending']; ?></strong>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(59, 130, 246, 0.14); color: #1d4ed8;">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                </div>
                <div class="stat-info">
                    <span class="stat-label">قيد المراجعة</span>
                    <strong class="stat-value"><?php echo $stats['reviewed']; ?></strong>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(34, 197, 94, 0.14); color: #15803d;">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                </div>
                <div class="stat-info">
                    <span class="stat-label">تم حلها</span>
                    <strong class="stat-value"><?php echo $stats['resolved']; ?></strong>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fa-solid fa-flag" aria-hidden="true"></i>
                </div>
                <div class="stat-info">
                    <span class="stat-label">إجمالي البلاغات</span>
                    <strong class="stat-value"><?php echo $stats['total']; ?></strong>
                </div>
            </div>
        </section>

        <?php if ($viewReport): ?>
            <section class="card" style="margin-bottom: 24px;">
                <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <h2 class="card-title">مراجعة البلاغ #<?php echo (int) $viewReport['id']; ?></h2>
                    <a href="messages.php?status=<?php echo urlencode($statusFilter); ?>" class="btn btn-outline btn-sm">العودة للقائمة</a>
                </div>
                <div class="card-body">
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:12px; margin-bottom:18px; padding:12px; background:#f9fafb; border-radius:8px;">
                        <div><strong>المُبلِّغ:</strong> <?php echo e($viewReport['reporter_name']); ?></div>
                        <div><strong>المُبلَّغ عنه:</strong> <?php echo e($viewReport['reported_name']); ?> (#<?php echo (int) $viewReport['reported_user_id']; ?>)</div>
                        <div><strong>السبب:</strong> <?php echo e($viewReport['reason']); ?></div>
                        <div><strong>الحالة:</strong> <?php echo e($viewReport['status']); ?></div>
                        <?php if (!empty($viewReport['details'])): ?>
                            <div style="grid-column: 1 / -1;"><strong>التفاصيل:</strong> <?php echo e($viewReport['details']); ?></div>
                        <?php endif; ?>
                    </div>

                    <h3 style="font-size:1rem; margin-bottom:10px;">سياق المحادثة المُبلَّغ عنها (آخر 30 رسالة)</h3>
                    <div style="max-height:360px; overflow-y:auto; border:1px solid #e5e7eb; border-radius:8px; padding:12px; display:flex; flex-direction:column; gap:8px; margin-bottom:18px;">
                        <?php if (empty($contextMessages)): ?>
                            <p class="text-muted">لا توجد رسائل في هذه المحادثة.</p>
                        <?php else: ?>
                            <?php foreach ($contextMessages as $cm): ?>
                                <?php $isReportedMsg = (int) ($viewReport['message_id'] ?? 0) === (int) $cm['id']; ?>
                                <div style="padding:10px; border-radius:8px; border:1px solid <?php echo $isReportedMsg ? '#dc2626' : '#e5e7eb'; ?>; background: <?php echo $isReportedMsg ? '#fef2f2' : '#fff'; ?>;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; font-size:0.82rem; color:#6b7280; margin-bottom:4px;">
                                        <strong><?php echo e($cm['sender_name']); ?> <?php echo $isReportedMsg ? '(الرسالة المُبلَّغ عنها)' : ''; ?></strong>
                                        <span><?php echo e($cm['created_at']); ?></span>
                                    </div>
                                    <?php if ($cm['message_type'] === 'image' && !empty($cm['image_path'])): ?>
                                        <div style="margin:6px 0;">
                                            <img src="../message-media.php?id=<?php echo (int) $cm['id']; ?>" alt="صورة مرفقة" style="max-width:220px; border-radius:6px; border:1px solid #e5e7eb;">
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($cm['message_content'])): ?>
                                        <p style="margin:0;"><?php echo nl2br(e($cm['message_content'])); ?></p>
                                    <?php endif; ?>
                                    <?php if ($isReportedMsg): ?>
                                        <form method="POST" action="messages.php" style="margin-top:8px;" onsubmit="return confirm('حذف هذه الرسالة نهائياً؟');">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                                            <input type="hidden" name="action" value="delete_reported_message">
                                            <input type="hidden" name="report_id" value="<?php echo (int) $viewReport['id']; ?>">
                                            <input type="hidden" name="message_id" value="<?php echo (int) $cm['id']; ?>">
                                            <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">حذف الرسالة المخالفة</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="messages.php" style="display:flex; flex-direction:column; gap:12px;">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                        <input type="hidden" name="action" value="update_report_status">
                        <input type="hidden" name="report_id" value="<?php echo (int) $viewReport['id']; ?>">
                        <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">

                        <div class="form-group">
                            <label for="newStatusSelect" class="form-label">تحديث الحالة</label>
                            <select id="newStatusSelect" name="new_status" class="form-control" style="max-width:260px;">
                                <option value="pending" <?php echo $viewReport['status'] === 'pending' ? 'selected' : ''; ?>>قيد الانتظار (Pending)</option>
                                <option value="reviewed" <?php echo $viewReport['status'] === 'reviewed' ? 'selected' : ''; ?>>تمت المراجعة (Reviewed)</option>
                                <option value="resolved" <?php echo $viewReport['status'] === 'resolved' ? 'selected' : ''; ?>>تم الحل (Resolved)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="adminNotesInput" class="form-label">ملاحظات المشرف</label>
                            <textarea id="adminNotesInput" name="admin_notes" class="form-control" rows="2"><?php echo e($viewReport['admin_notes'] ?? ''); ?></textarea>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary btn-sm">حفظ الحالة</button>
                            <a href="users.php?q=<?php echo urlencode((string) $viewReport['reported_name']); ?>" class="btn btn-outline btn-sm">إدارة حساب العضو</a>
                        </div>
                    </form>
                </div>
            </section>
        <?php endif; ?>

        <!-- Reports Table -->
        <section class="card" style="margin-bottom: 24px;">
            <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <h2 class="card-title">بلاغات الرسائل والمحادثات</h2>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="messages.php?status=pending" class="btn btn-sm <?php echo $statusFilter === 'pending' ? 'btn-primary' : 'btn-outline'; ?>">قيد الانتظار</a>
                    <a href="messages.php?status=reviewed" class="btn btn-sm <?php echo $statusFilter === 'reviewed' ? 'btn-primary' : 'btn-outline'; ?>">تمت المراجعة</a>
                    <a href="messages.php?status=resolved" class="btn btn-sm <?php echo $statusFilter === 'resolved' ? 'btn-primary' : 'btn-outline'; ?>">تم الحل</a>
                    <a href="messages.php?status=all" class="btn btn-sm <?php echo $statusFilter === 'all' ? 'btn-primary' : 'btn-outline'; ?>">الكل</a>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($reports)): ?>
                    <p class="text-muted">لا توجد بلاغات ضمن هذا التصنيف.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>المُبلِّغ</th>
                                    <th>المُبلَّغ عنه</th>
                                    <th>النوع</th>
                                    <th>السبب</th>
                                    <th>الحالة</th>
                                    <th>التاريخ</th>
                                    <th>إجراء</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $rep): ?>
                                    <tr>
                                        <td><?php echo (int) $rep['id']; ?></td>
                                        <td><?php echo e($rep['reporter_name']); ?></td>
                                        <td><?php echo e($rep['reported_name']); ?></td>
                                        <td><?php echo $rep['message_id'] ? 'رسالة محددة' : 'محادثة'; ?></td>
                                        <td><?php echo e($rep['reason']); ?></td>
                                        <td><?php echo e($rep['status']); ?></td>
                                        <td><?php echo e($rep['created_at']); ?></td>
                                        <td>
                                            <a href="messages.php?status=<?php echo urlencode($statusFilter); ?>&report_id=<?php echo (int) $rep['id']; ?>" class="btn btn-primary btn-sm">
                                                فحص ومراجعة
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Recent Admin Audit Log -->
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">سجل تدقيق الوصول الإشرافي (Audit Log)</h2>
            </div>
            <div class="card-body">
                <?php if (empty($auditLogs)): ?>
                    <p class="text-muted">لا توجد سجلات بعد.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>المشرف</th>
                                    <th>الإجراء</th>
                                    <th>الهدف</th>
                                    <th>التفاصيل</th>
                                    <th>الوقت</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($auditLogs as $log): ?>
                                    <tr>
                                        <td><?php echo e($log['admin_name']); ?></td>
                                        <td><?php echo e($log['action']); ?></td>
                                        <td><?php echo e($log['target_type'] . ' #' . (int) $log['target_id']); ?></td>
                                        <td><?php echo e($log['details'] ?? ''); ?></td>
                                        <td><?php echo e($log['created_at']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>
</div>
</body>
</html>
