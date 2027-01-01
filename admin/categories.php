<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireAdminAuth();

$pdo = getDBConnection();
$pageTitle = 'إدارة التصنيفات';
$activePage = 'categories';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو الطلب غير صالح.');
        header('Location: categories.php');
        exit;
    }

    if ($action === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if ($name === '') {
            setFlashMessage('error', 'يرجى إدخال اسم التصنيف.');
        } else {
            try {
                $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE LOWER(name) = LOWER(:name)');
                $checkStmt->execute([':name' => $name]);
                if ((int) $checkStmt->fetchColumn() > 0) {
                    setFlashMessage('error', 'يوجد تصنيف بهذا الاسم بالفعل.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO categories (name, description) VALUES (:name, :description)'
                    );
                    $stmt->execute([
                        ':name'        => $name,
                        ':description' => $description !== '' ? $description : null,
                    ]);
                    setFlashMessage('success', 'تمت إضافة التصنيف بنجاح.');
                }
            } catch (PDOException $e) {
                error_log('Category add error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء إضافة التصنيف.');
            }
        }
    } elseif ($action === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if ($id <= 0 || $name === '') {
            setFlashMessage('error', 'بيانات التعديل غير صالحة.');
        } else {
            try {
                $checkStmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM categories WHERE LOWER(name) = LOWER(:name) AND id != :id'
                );
                $checkStmt->execute([':name' => $name, ':id' => $id]);
                if ((int) $checkStmt->fetchColumn() > 0) {
                    setFlashMessage('error', 'يوجد تصنيف آخر بهذا الاسم بالفعل.');
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE categories SET name = :name, description = :description WHERE id = :id'
                    );
                    $stmt->execute([
                        ':name'        => $name,
                        ':description' => $description !== '' ? $description : null,
                        ':id'          => $id,
                    ]);
                    setFlashMessage('success', 'تم تحديث التصنيف بنجاح.');
                }
            } catch (PDOException $e) {
                error_log('Category edit error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء تحديث التصنيف.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            setFlashMessage('error', 'معرّف التصنيف غير صالح.');
        } else {
            try {

                $pdo->beginTransaction();
                $detachStmt = $pdo->prepare('UPDATE books SET category_id = NULL WHERE category_id = :id');
                $detachStmt->execute([':id' => $id]);

                $delStmt = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                $delStmt->execute([':id' => $id]);
                $pdo->commit();

                setFlashMessage('success', 'تم حذف التصنيف بنجاح مع الحفاظ على الكتب المرتبطة به.');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Category delete error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء حذف التصنيف.');
            }
        }
    }

    header('Location: categories.php');
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$categories = [];

try {
    $sql = 'SELECT c.id, c.name, c.description, c.created_at, COUNT(b.id) AS books_count
            FROM categories c
            LEFT JOIN books b ON b.category_id = c.id';
    $params = [];

    if ($search !== '') {
        $sql .= ' WHERE c.name LIKE :q_name OR c.description LIKE :q_desc';
        $like = '%' . $search . '%';
        $params[':q_name'] = $like;
        $params[':q_desc'] = $like;
    }

    $sql .= ' GROUP BY c.id, c.name, c.description, c.created_at ORDER BY c.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $categories = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Categories fetch error: ' . $e->getMessage());
}

$flash = getFlashMessage();
$csrfToken = generateCsrfToken();
require __DIR__ . '/includes/head.php';
require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-wrapper">
        <?php require __DIR__ . '/includes/header.php'; ?>

        <main class="dashboard-content">
            <?php if ($flash !== null): ?>
                <div class="alert-banner <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                    <span><?php echo e($flash['message']); ?></span>
                </div>
            <?php endif; ?>

            <div class="page-toolbar">
                <form method="GET" action="categories.php" class="search-filter-form">
                    <div class="search-input-group">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input
                            type="text"
                            name="q"
                            class="input-control"
                            placeholder="ابحث باسم التصنيف أو الوصف..."
                            value="<?php echo e($search); ?>"
                        >
                    </div>
                    <button type="submit" class="btn btn-secondary">بحث</button>
                    <?php if ($search !== ''): ?>
                        <a href="categories.php" class="btn btn-secondary">إعادة ضبط</a>
                    <?php endif; ?>
                </form>

                <button type="button" class="btn btn-primary" data-modal-open="addCategoryModal">
                    <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                    <span>إضافة تصنيف</span>
                </button>
            </div>

            <section class="card-panel">
                <div class="card-panel-header">
                    <h2 class="card-panel-title">قائمة التصنيفات (<?php echo count($categories); ?>)</h2>
                </div>

                <?php if (empty($categories)): ?>
                    <div class="empty-state">
                        <p>لا توجد تصنيفات مطابقة للعرض حالياً.</p>
                    </div>
                <?php else: ?>
                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th><span class="th-content"><i class="fa-solid fa-hashtag" aria-hidden="true"></i><span>#</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-folder-open" aria-hidden="true"></i><span>اسم التصنيف</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-align-right" aria-hidden="true"></i><span>الوصف</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-book" aria-hidden="true"></i><span>عدد الكتب</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span>تاريخ الإنشاء</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>الإجراءات</span></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $category): ?>
                                    <tr>
                                        <td><?php echo (int) $category['id']; ?></td>
                                        <td><strong><?php echo e($category['name']); ?></strong></td>
                                        <td>
                                            <?php echo $category['description'] ? e($category['description']) : '<span class="badge badge-muted">بدون وصف</span>'; ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-sky"><?php echo (int) $category['books_count']; ?> كتاب</span>
                                        </td>
                                        <td><?php echo e(date('Y-m-d', strtotime((string) $category['created_at']))); ?></td>
                                        <td>
                                            <div class="table-actions">
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-icon-edit js-edit-category"
                                                    data-id="<?php echo (int) $category['id']; ?>"
                                                    data-name="<?php echo e($category['name']); ?>"
                                                    data-description="<?php echo e((string) ($category['description'] ?? '')); ?>"
                                                >
                                                    تعديل
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-icon-delete js-delete-category"
                                                    data-id="<?php echo (int) $category['id']; ?>"
                                                    data-name="<?php echo e($category['name']); ?>"
                                                >
                                                    حذف
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <div id="addCategoryModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="addCatTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="addCatTitle" class="modal-title">إضافة تصنيف جديد</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="categories.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-body">
                    <div class="form-field">
                        <label for="addCatName">اسم التصنيف</label>
                        <input type="text" id="addCatName" name="name" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="addCatDesc">الوصف (اختياري)</label>
                        <textarea id="addCatDesc" name="description" class="textarea-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary" data-loading-text="جاري الحفظ...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">حفظ التصنيف</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="editCategoryModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="editCatTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="editCatTitle" class="modal-title">تعديل التصنيف</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="categories.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="editCatId">
                <div class="modal-body">
                    <div class="form-field">
                        <label for="editCatName">اسم التصنيف</label>
                        <input type="text" id="editCatName" name="name" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="editCatDesc">الوصف (اختياري)</label>
                        <textarea id="editCatDesc" name="description" class="textarea-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary" data-loading-text="جاري التحديث...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">تحديث التصنيف</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteCategoryModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="deleteCatTitle">
        <div class="modal-dialog modal-sm">
            <div class="modal-header">
                <h3 id="deleteCatTitle" class="modal-title">تأكيد الحذف</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="categories.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteCatId">
                <div class="modal-body">
                    <p>هل أنت متأكد من حذف التصنيف <strong id="deleteCatName"></strong>؟ سيتم الإبقاء على الكتب المرتبطة به دون تصنيف.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-danger" data-loading-text="جاري الحذف...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">نعم، احذف</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        document.querySelectorAll('.js-edit-category').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('editCatId').value = btn.dataset.id;
                document.getElementById('editCatName').value = btn.dataset.name;
                document.getElementById('editCatDesc').value = btn.dataset.description;
                document.getElementById('editCategoryModal').classList.add('is-open');
            });
        });

        document.querySelectorAll('.js-delete-category').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('deleteCatId').value = btn.dataset.id;
                document.getElementById('deleteCatName').textContent = btn.dataset.name;
                document.getElementById('deleteCategoryModal').classList.add('is-open');
            });
        });
    </script>
</body>
</html>
