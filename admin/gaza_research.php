<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/gaza_research.php';

requireAdminAuth();

$pdo = getDBConnection();
$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$pageTitle = 'أبحاث واستيراد ملفات غزة PDF';
$activePage = 'gaza_research';

// Secure admin-only inline preview for locally imported PDFs before publishing
if (isset($_GET['preview_id']) && is_numeric($_GET['preview_id'])) {
    $previewId = (int) $_GET['preview_id'];
    $stmt = $pdo->prepare('SELECT title, local_pdf_path FROM gaza_pdf_research WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $previewId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['local_pdf_path'])) {
        http_response_code(404);
        exit('الملف غير متوفر للمعاينة المحلية.');
    }
    $fullPath = realpath(__DIR__ . '/../' . $row['local_pdf_path']);
    $pdfRoot = realpath(__DIR__ . '/../' . GAZA_PDF_UPLOAD_REL_DIR);
    if (!$fullPath || !$pdfRoot || !str_starts_with($fullPath, $pdfRoot) || !is_file($fullPath)) {
        http_response_code(404);
        exit('ملف PDF غير موجود على الخادم.');
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($fullPath));
    header('Content-Disposition: inline; filename="research-' . $previewId . '.pdf"');
    header('X-Content-Type-Options: nosniff');
    readfile($fullPath);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو رمز الأمان غير صالح.');
        header('Location: gaza_research.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $redirectStatus = trim((string) ($_POST['current_status'] ?? ''));
    $redirectUrl = 'gaza_research.php' . ($redirectStatus !== '' ? '?status=' . urlencode($redirectStatus) : '');

    if ($action === 'discover') {
        @set_time_limit(120);
        $query = trim((string) ($_POST['query'] ?? ''));
        $lang = (string) ($_POST['lang'] ?? 'all');
        if (!in_array($lang, ['all', 'ar', 'en'], true)) {
            $lang = 'all';
        }
        $limit = max(5, min(100, (int) ($_POST['limit'] ?? 50)));

        $res = gazaResearchRunDiscovery($pdo, $query, $lang, $limit);
        setFlashMessage(
            'success',
            sprintf('تم البحث بنجاح: تم اكتشاف وإضافة %d وثيقة جديدة (وتجاهل %d وثيقة مكررة).', $res['inserted'], $res['skipped_duplicates'])
        );
        header('Location: gaza_research.php');
        exit;
    }

    if ($action === 'import_one') {
        @set_time_limit(90);
        $id = (int) ($_POST['id'] ?? 0);
        $res = gazaResearchImportToPending($pdo, $id);
        setFlashMessage($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($action === 'approve_one') {
        $id = (int) ($_POST['id'] ?? 0);
        $catId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
        $notes = trim((string) ($_POST['review_notes'] ?? ''));
        $res = gazaResearchApprove($pdo, $id, $adminId, $catId, $notes);
        setFlashMessage($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($action === 'publish_one') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = gazaResearchPublish($pdo, $id, $adminId);
        setFlashMessage($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($action === 'reject_one') {
        $id = (int) ($_POST['id'] ?? 0);
        $notes = trim((string) ($_POST['review_notes'] ?? ''));
        $res = gazaResearchReject($pdo, $id, $adminId, $notes);
        setFlashMessage($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($action === 'bulk_action') {
        @set_time_limit(180);
        $bulkType = (string) ($_POST['bulk_type'] ?? '');
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['selected_ids'] ?? []))));
        if (empty($ids)) {
            setFlashMessage('error', 'يرجى تحديد وثيقة واحدة على الأقل.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        $okCount = 0;
        $failCount = 0;
        foreach ($ids as $id) {
            $res = match ($bulkType) {
                'import'  => gazaResearchImportToPending($pdo, $id),
                'approve' => gazaResearchApprove($pdo, $id, $adminId),
                'publish' => gazaResearchPublish($pdo, $id, $adminId),
                'reject'  => gazaResearchReject($pdo, $id, $adminId),
                default   => ['ok' => false],
            };
            if (!empty($res['ok'])) {
                $okCount++;
            } else {
                $failCount++;
            }
        }
        setFlashMessage(
            $okCount > 0 ? 'success' : 'error',
            sprintf('تم تنفيذ الإجراء الجماعي: نجحت %d عملية، وتعذرت %d عملية.', $okCount, $failCount)
        );
        header('Location: ' . $redirectUrl);
        exit;
    }
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, GAZA_RESEARCH_STATUSES, true)) {
    $statusFilter = '';
}
$searchQ = trim((string) ($_GET['q'] ?? ''));
$langFilter = trim((string) ($_GET['lang'] ?? ''));

$countsByStatus = array_fill_keys(GAZA_RESEARCH_STATUSES, 0);
$totalAll = 0;
foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM gaza_pdf_research GROUP BY status') as $r) {
    $st = (string) $r['status'];
    $cnt = (int) $r['cnt'];
    if (isset($countsByStatus[$st])) {
        $countsByStatus[$st] = $cnt;
    }
    $totalAll += $cnt;
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC')->fetchAll();

$where = ['1=1'];
$params = [];
if ($statusFilter !== '') {
    $where[] = 'r.status = :status';
    $params[':status'] = $statusFilter;
}
if ($langFilter === 'ar' || $langFilter === 'en') {
    $where[] = 'r.language = :lang';
    $params[':lang'] = $langFilter;
}
if ($searchQ !== '') {
    $where[] = '(r.title LIKE :q1 OR r.author_or_org LIKE :q2 OR r.source_name LIKE :q3)';
    $like = '%' . $searchQ . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

$sql = 'SELECT r.*, c.name AS category_name
        FROM gaza_pdf_research r
        LEFT JOIN categories c ON c.id = r.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY r.id DESC
        LIMIT 120';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

$csrfToken = generateCsrfToken();
$flash = getFlashMessage();

function gazaStatusBadgeClass(string $status): string
{
    return match ($status) {
        'Published'      => 'badge-success',
        'Approved'       => 'badge-info',
        'Pending Review' => 'badge-warning',
        'Link Only'      => 'badge-secondary',
        'Rejected'       => 'badge-danger',
        default          => 'badge-primary',
    };
}

require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-wrapper">
        <?php require __DIR__ . '/includes/header.php'; ?>

        <main class="dashboard-content">
            <?php if ($flash !== null): ?>
                <div class="alert-banner <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>">
                    <span>
                        <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                        <?php echo e($flash['message']); ?>
                    </span>
                </div>
            <?php endif; ?>

            <section class="gaza-stats-grid">
                <a href="gaza_research.php" class="gaza-stat-card">
                    <div style="font-size:0.85rem; color:#64748b;">إجمالي السجلات</div>
                    <div style="font-size:1.5rem; font-weight:800; color:#1e293b;"><?php echo $totalAll; ?></div>
                </a>
                <a href="?status=Discovered" class="gaza-stat-card">
                    <div style="font-size:0.85rem; color:#64748b;">مكتشفة (Discovered)</div>
                    <div style="font-size:1.5rem; font-weight:800; color:#0284c7;"><?php echo $countsByStatus['Discovered']; ?></div>
                </a>
                <a href="?status=Pending+Review" class="gaza-stat-card">
                    <div style="font-size:0.85rem; color:#64748b;">بانتظار المراجعة</div>
                    <div style="font-size:1.5rem; font-weight:800; color:#d97706;"><?php echo $countsByStatus['Pending Review']; ?></div>
                </a>
                <a href="?status=Approved" class="gaza-stat-card">
                    <div style="font-size:0.85rem; color:#64748b;">معتمدة (Approved)</div>
                    <div style="font-size:1.5rem; font-weight:800; color:#2563eb;"><?php echo $countsByStatus['Approved']; ?></div>
                </a>
                <a href="?status=Published" class="gaza-stat-card">
                    <div style="font-size:0.85rem; color:#64748b;">منشورة محلياً</div>
                    <div style="font-size:1.5rem; font-weight:800; color:#16a34a;"><?php echo $countsByStatus['Published']; ?></div>
                </a>
                <a href="?status=Link+Only" class="gaza-stat-card">
                    <div style="font-size:0.85rem; color:#64748b;">روابط خارجية فقط</div>
                    <div style="font-size:1.5rem; font-weight:800; color:#475569;"><?php echo $countsByStatus['Link Only']; ?></div>
                </a>
            </section>

            <section class="card-panel gaza-panel">
                <h2 style="margin:0 0 12px; font-size:1.05rem;">
                    <i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i>
                    البحث الآلي عن وثائق وأبحاث غزة (مصادر مفتوحة موثوقة)
                </h2>
                <form method="POST" action="gaza_research.php" class="js-loading-form gaza-discover-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                    <input type="hidden" name="action" value="discover">
                    <div class="gaza-discover-query">
                        <label for="discoverQuery" style="display:block; font-size:0.85rem; margin-bottom:4px;">كلمات البحث (اختياري — اتركه فارغاً للبحث الشامل)</label>
                        <input type="text" id="discoverQuery" name="query" class="input-control" placeholder="مثال: Gaza healthcare reconstruction OR تقارير غزة">
                    </div>
                    <div class="gaza-discover-lang">
                        <label for="discoverLang" style="display:block; font-size:0.85rem; margin-bottom:4px;">اللغة</label>
                        <select id="discoverLang" name="lang" class="input-control">
                            <option value="all">العربية والإنجليزية</option>
                            <option value="ar">العربية فقط</option>
                            <option value="en">الإنجليزية فقط</option>
                        </select>
                    </div>
                    <div class="gaza-discover-limit">
                        <label for="discoverLimit" style="display:block; font-size:0.85rem; margin-bottom:4px;">الحد الأقصى</label>
                        <input type="number" id="discoverLimit" name="limit" class="input-control" min="5" max="100" value="50">
                    </div>
                    <div class="gaza-discover-submit">
                        <button type="submit" class="btn btn-primary" data-loading-text="جاري البحث في المصادر...">
                            <span class="btn-spinner" aria-hidden="true"></span>
                            <span class="btn-label"><i class="fa-solid fa-satellite-dish"></i> بدء البحث والاكتشاف</span>
                        </button>
                    </div>
                </form>
                <p style="margin:10px 0 0; font-size:0.82rem; color:#64748b;">
                    يتم البحث في مستودعات OpenAlex وDOAJ وCrossref مع التحقق من الصلة بغزة وفحص التراخيص (CC / Public Domain) ومنع التكرار، ولا يتم نشر أي وثيقة تلقائياً.
                </p>
            </section>

            <section class="card-panel gaza-panel">
                <form method="GET" action="gaza_research.php" class="gaza-filter-form">
                    <div class="gaza-filter-q">
                        <input type="text" name="q" value="<?php echo e($searchQ); ?>" class="input-control" placeholder="تصفية بالعنوان أو المنظمة...">
                    </div>
                    <div class="gaza-filter-status">
                        <select name="status" class="input-control">
                            <option value="">كل الحالات</option>
                            <?php foreach (GAZA_RESEARCH_STATUSES as $st): ?>
                                <option value="<?php echo e($st); ?>" <?php echo $statusFilter === $st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="gaza-filter-lang">
                        <select name="lang" class="input-control">
                            <option value="">كل اللغات</option>
                            <option value="ar" <?php echo $langFilter === 'ar' ? 'selected' : ''; ?>>العربية</option>
                            <option value="en" <?php echo $langFilter === 'en' ? 'selected' : ''; ?>>الإنجليزية</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary btn-sm">تصفية</button>
                </form>

                <?php if (empty($items)): ?>
                    <div style="padding:30px; text-align:center; color:#64748b;">
                        لا توجد وثائق مطابقة حالياً. استخدم نموذج البحث أعلاه لاكتشاف وثائق جديدة.
                    </div>
                <?php else: ?>
                    <form method="POST" action="gaza_research.php" id="bulkResearchForm">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                        <input type="hidden" name="action" value="bulk_action">
                        <input type="hidden" name="current_status" value="<?php echo e($statusFilter); ?>">

                        <div class="gaza-bulk-bar">
                            <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:0.85rem;">
                                <input type="checkbox" id="selectAllDocs"> تحديد الكل
                            </label>
                            <select name="bulk_type" class="input-control gaza-bulk-select" required>
                                <option value="">-- إجراء جماعي للمحدد --</option>
                                <option value="import">استيراد PDF للمراجعة (Pending Review)</option>
                                <option value="approve">اعتماد المحدد (Approve)</option>
                                <option value="publish">نشر المعتمد في المكتبة (Publish)</option>
                                <option value="reject">رفض المحدد (Reject)</option>
                            </select>
                            <button type="submit" class="btn btn-primary btn-sm">تنفيذ على المحدد</button>
                        </div>

                        <div class="data-table-wrapper">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th style="width:36px;"></th>
                                        <th>الوثيقة والمصدر</th>
                                        <th>اللغة / التاريخ</th>
                                        <th>الترخيص</th>
                                        <th>الحالة</th>
                                        <th>الإجراءات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items as $item): ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" name="selected_ids[]" value="<?php echo (int) $item['id']; ?>" class="doc-checkbox">
                                            </td>
                                            <td style="max-width:340px;">
                                                <div style="font-weight:700; color:#1e293b; margin-bottom:4px;">
                                                    <?php echo e($item['title']); ?>
                                                </div>
                                                <div style="font-size:0.8rem; color:#475569;">
                                                    <i class="fa-solid fa-building-columns"></i> <?php echo e($item['author_or_org']); ?>
                                                    &bull; <span><?php echo e($item['source_name']); ?></span>
                                                </div>
                                                <div style="font-size:0.78rem; color:#64748b; margin-top:3px;">
                                                    التصنيف: <strong><?php echo e($item['category_name'] ?? 'غير مصنف'); ?></strong>
                                                    <?php if (!empty($item['page_count'])): ?>
                                                        &bull; <?php echo (int) $item['page_count']; ?> صفحة
                                                    <?php endif; ?>
                                                    <?php if (!empty($item['file_size_bytes'])): ?>
                                                        &bull; <?php echo number_format(((int) $item['file_size_bytes']) / 1048576, 2); ?> MB
                                                    <?php endif; ?>
                                                </div>
                                                <div style="margin-top:4px; display:flex; gap:10px; flex-wrap:wrap; font-size:0.78rem;">
                                                    <a href="<?php echo e($item['source_url']); ?>" target="_blank" rel="noopener noreferrer">رابط المصدر <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                                                    <?php if (!empty($item['local_pdf_path'])): ?>
                                                        <a href="gaza_research.php?preview_id=<?php echo (int) $item['id']; ?>" target="_blank" style="color:#16a34a; font-weight:600;">معاينة PDF المحلي <i class="fa-solid fa-file-pdf"></i></a>
                                                    <?php elseif (!empty($item['pdf_url'])): ?>
                                                        <a href="<?php echo e($item['pdf_url']); ?>" target="_blank" rel="noopener noreferrer" style="color:#0284c7;">معاينة رابط PDF <i class="fa-solid fa-file-pdf"></i></a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td style="font-size:0.82rem;">
                                                <span style="display:inline-block; padding:2px 8px; border-radius:999px; background:#e2e8f0; font-weight:600;">
                                                    <?php echo $item['language'] === 'ar' ? 'العربية' : 'English'; ?>
                                                </span>
                                                <div style="margin-top:4px; color:#64748b;"><?php echo e($item['publication_date'] ?? '-'); ?></div>
                                            </td>
                                            <td style="font-size:0.8rem;">
                                                <?php if ((int) $item['redistribution_allowed'] === 1): ?>
                                                    <span style="color:#15803d; font-weight:700;"><i class="fa-solid fa-circle-check"></i> <?php echo e($item['license_type'] ?? 'Open'); ?></span>
                                                <?php else: ?>
                                                    <span style="color:#b45309; font-weight:600;"><i class="fa-solid fa-link"></i> <?php echo e($item['license_type'] ?? 'Link Only'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo gazaStatusBadgeClass((string) $item['status']); ?>">
                                                    <?php echo e($item['status']); ?>
                                                </span>
                                                <?php if (!empty($item['book_id'])): ?>
                                                    <div style="font-size:0.75rem; margin-top:4px;">
                                                        <a href="../book-details.php?id=<?php echo (int) $item['book_id']; ?>" target="_blank">كتاب #<?php echo (int) $item['book_id']; ?></a>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="display:flex; flex-direction:column; gap:5px;">
                                                    <?php if ($item['status'] === 'Discovered' && (int) $item['redistribution_allowed'] === 1): ?>
                                                        <button type="button" class="btn btn-primary btn-sm js-row-action" data-action="import_one" data-id="<?php echo (int) $item['id']; ?>">
                                                            استيراد PDF للمراجعة
                                                        </button>
                                                    <?php endif; ?>

                                                    <?php if ($item['status'] === 'Pending Review'): ?>
                                                        <button type="button" class="btn btn-success btn-sm js-approve-modal"
                                                                data-id="<?php echo (int) $item['id']; ?>"
                                                                data-title="<?php echo e($item['title']); ?>"
                                                                data-cat="<?php echo (int) ($item['category_id'] ?? 0); ?>">
                                                            اعتماد (Approve)
                                                        </button>
                                                    <?php endif; ?>

                                                    <?php if ($item['status'] === 'Approved'): ?>
                                                        <button type="button" class="btn btn-primary btn-sm js-row-action" data-action="publish_one" data-id="<?php echo (int) $item['id']; ?>">
                                                            نشر في المكتبة (Publish)
                                                        </button>
                                                    <?php endif; ?>

                                                    <?php if ($item['status'] !== 'Published' && $item['status'] !== 'Rejected'): ?>
                                                        <button type="button" class="btn btn-danger btn-sm js-row-action" data-action="reject_one" data-id="<?php echo (int) $item['id']; ?>">
                                                            رفض
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <form method="POST" action="gaza_research.php" id="singleActionForm" style="display:none;">
        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
        <input type="hidden" name="action" id="singleActionType">
        <input type="hidden" name="id" id="singleActionId">
        <input type="hidden" name="current_status" value="<?php echo e($statusFilter); ?>">
    </form>

    <div id="approveModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="approveModalTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="approveModalTitle" class="modal-title">مراجعة واعتماد الوثيقة</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="gaza_research.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="approve_one">
                <input type="hidden" name="id" id="approveDocId">
                <input type="hidden" name="current_status" value="<?php echo e($statusFilter); ?>">
                <div class="modal-body">
                    <p id="approveDocTitle" style="font-weight:700; margin-bottom:12px;"></p>
                    <div class="form-field">
                        <label for="approveCatId">التصنيف في المكتبة</label>
                        <select id="approveCatId" name="category_id" class="input-control">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo (int) $cat['id']; ?>"><?php echo e($cat['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="approveNotes">ملاحظات المراجعة (اختياري)</label>
                        <textarea id="approveNotes" name="review_notes" class="textarea-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary">تأكيد الاعتماد</button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        const selectAll = document.getElementById('selectAllDocs');
        if (selectAll) {
            selectAll.addEventListener('change', () => {
                document.querySelectorAll('.doc-checkbox').forEach((cb) => {
                    cb.checked = selectAll.checked;
                });
            });
        }

        document.querySelectorAll('.js-row-action').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('singleActionType').value = btn.dataset.action;
                document.getElementById('singleActionId').value = btn.dataset.id;
                document.getElementById('singleActionForm').submit();
            });
        });

        document.querySelectorAll('.js-approve-modal').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('approveDocId').value = btn.dataset.id;
                document.getElementById('approveDocTitle').textContent = btn.dataset.title;
                if (btn.dataset.cat) {
                    document.getElementById('approveCatId').value = btn.dataset.cat;
                }
                document.getElementById('approveModal').classList.add('is-open');
            });
        });
    </script>
</body>
</html>
