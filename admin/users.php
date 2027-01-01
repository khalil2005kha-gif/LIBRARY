<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireAdminAuth();

$pdo = getDBConnection();
$pageTitle = 'إدارة المستخدمين';
$activePage = 'users';

const USERS_PER_PAGE = 15;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو الطلب غير صالح.');
        header('Location: users.php');
        exit;
    }

    if ($action === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlashMessage('error', 'يرجى إدخال الاسم وبريد إلكتروني صحيح.');
        } elseif (strlen($password) < 6) {
            setFlashMessage('error', 'يجب أن تتكون كلمة المرور من 6 أحرف على الأقل.');
        } else {
            try {
                $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(:email)');
                $checkStmt->execute([':email' => $email]);
                if ((int) $checkStmt->fetchColumn() > 0) {
                    setFlashMessage('error', 'البريد الإلكتروني مستخدم بالفعل لحساب آخر.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (name, email, password) VALUES (:name, :email, :password)'
                    );
                    $stmt->execute([
                        ':name'     => $name,
                        ':email'    => $email,
                        ':password' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    setFlashMessage('success', 'تمت إضافة المستخدم بنجاح.');
                }
            } catch (PDOException $e) {
                error_log('User add error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء إضافة المستخدم.');
            }
        }
    } elseif ($action === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($id <= 0 || $name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlashMessage('error', 'بيانات التعديل غير صالحة.');
        } elseif ($password !== '' && strlen($password) < 6) {
            setFlashMessage('error', 'كلمة المرور الجديدة يجب أن تكون 6 أحرف على الأقل.');
        } else {
            try {
                $checkStmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(:email) AND id != :id'
                );
                $checkStmt->execute([':email' => $email, ':id' => $id]);
                if ((int) $checkStmt->fetchColumn() > 0) {
                    setFlashMessage('error', 'البريد الإلكتروني مستخدم بالفعل لحساب آخر.');
                } else {
                    if ($password !== '') {
                        $stmt = $pdo->prepare(
                            'UPDATE users SET name = :name, email = :email, password = :password WHERE id = :id'
                        );
                        $stmt->execute([
                            ':name'     => $name,
                            ':email'    => $email,
                            ':password' => password_hash($password, PASSWORD_DEFAULT),
                            ':id'       => $id,
                        ]);
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE users SET name = :name, email = :email WHERE id = :id'
                        );
                        $stmt->execute([
                            ':name'  => $name,
                            ':email' => $email,
                            ':id'    => $id,
                        ]);
                    }
                    setFlashMessage('success', 'تم تحديث بيانات المستخدم بنجاح.');
                }
            } catch (PDOException $e) {
                error_log('User edit error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء تحديث بيانات المستخدم.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            setFlashMessage('error', 'معرّف المستخدم غير صالح.');
        } else {
            try {
                $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $stmt->execute([':id' => $id]);
                setFlashMessage('success', 'تم حذف المستخدم بنجاح.');
            } catch (PDOException $e) {
                error_log('User delete error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء حذف المستخدم.');
            }
        }
    }

    header('Location: users.php');
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$currentPage = max(1, (int) ($_GET['page'] ?? 1));

$totalUsers = 0;
$totalPages = 1;
$users = [];

try {
    $whereSql = '';
    $params = [];

    if ($search !== '') {
        $whereSql = ' WHERE name LIKE :q_name OR email LIKE :q_email';
        $like = '%' . $search . '%';
        $params[':q_name'] = $like;
        $params[':q_email'] = $like;
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users' . $whereSql);
    $countStmt->execute($params);
    $totalUsers = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalUsers / USERS_PER_PAGE));
    if ($currentPage > $totalPages) {
        $currentPage = $totalPages;
    }
    $offset = ($currentPage - 1) * USERS_PER_PAGE;

    $listSql = 'SELECT id, name, email, created_at FROM users' . $whereSql
        . ' ORDER BY id DESC LIMIT :limit OFFSET :offset';
    $listStmt = $pdo->prepare($listSql);

    foreach ($params as $key => $val) {
        $listStmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', USERS_PER_PAGE, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $users = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Users fetch error: ' . $e->getMessage());
}

$buildPageUrl = static function (int $page) use ($search): string {
    $query = ['page' => $page];
    if ($search !== '') {
        $query['q'] = $search;
    }
    return 'users.php?' . http_build_query($query);
};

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
                <form method="GET" action="users.php" class="search-filter-form">
                    <div class="search-input-group">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input
                            type="text"
                            name="q"
                            class="input-control"
                            placeholder="ابحث بالاسم أو البريد الإلكتروني..."
                            value="<?php echo e($search); ?>"
                        >
                    </div>
                    <button type="submit" class="btn btn-secondary">بحث</button>
                    <?php if ($search !== ''): ?>
                        <a href="users.php" class="btn btn-secondary">إعادة ضبط</a>
                    <?php endif; ?>
                </form>

                <button type="button" class="btn btn-primary" data-modal-open="addUserModal">
                    <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                    <span>إضافة مستخدم</span>
                </button>
            </div>

            <section class="card-panel">
                <div class="card-panel-header">
                    <h2 class="card-panel-title">قائمة المستخدمين (<?php echo number_format($totalUsers); ?>)</h2>
                </div>

                <?php if (empty($users)): ?>
                    <div class="empty-state">
                        <p>لا يوجد مستخدمون مطابقون للعرض حالياً.</p>
                    </div>
                <?php else: ?>
                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th><span class="th-content"><i class="fa-solid fa-hashtag" aria-hidden="true"></i><span>#</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-user" aria-hidden="true"></i><span>الاسم</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>البريد الإلكتروني</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span>تاريخ التسجيل</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>الإجراءات</span></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><?php echo (int) $user['id']; ?></td>
                                        <td><strong><?php echo e($user['name']); ?></strong></td>
                                        <td class="ltr-input"><?php echo e($user['email']); ?></td>
                                        <td><?php echo e(date('Y-m-d', strtotime((string) $user['created_at']))); ?></td>
                                        <td>
                                            <div class="table-actions">
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-icon-edit js-edit-user"
                                                    data-id="<?php echo (int) $user['id']; ?>"
                                                    data-name="<?php echo e($user['name']); ?>"
                                                    data-email="<?php echo e($user['email']); ?>"
                                                >
                                                    تعديل
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-icon-delete js-delete-user"
                                                    data-id="<?php echo (int) $user['id']; ?>"
                                                    data-name="<?php echo e($user['name']); ?>"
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

                    <?php if ($totalPages > 1): ?>
                        <div class="pagination-bar">
                            <span class="pagination-info">
                                صفحة <?php echo $currentPage; ?> من <?php echo $totalPages; ?>
                            </span>
                            <nav class="pagination" aria-label="ترقيم الصفحات">
                                <a
                                    href="<?php echo e($buildPageUrl(max(1, $currentPage - 1))); ?>"
                                    class="page-link <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>"
                                >السابق</a>

                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                    <a
                                        href="<?php echo e($buildPageUrl($p)); ?>"
                                        class="page-link <?php echo $p === $currentPage ? 'active' : ''; ?>"
                                    ><?php echo $p; ?></a>
                                <?php endfor; ?>

                                <a
                                    href="<?php echo e($buildPageUrl(min($totalPages, $currentPage + 1))); ?>"
                                    class="page-link <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>"
                                >التالي</a>
                            </nav>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <div id="addUserModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="addUserTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="addUserTitle" class="modal-title">إضافة مستخدم جديد</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="users.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-body">
                    <div class="form-field">
                        <label for="addUserName">الاسم الكامل</label>
                        <input type="text" id="addUserName" name="name" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="addUserEmail">البريد الإلكتروني</label>
                        <input type="email" id="addUserEmail" name="email" class="input-control ltr-input" required>
                    </div>
                    <div class="form-field">
                        <label for="addUserPassword">كلمة المرور</label>
                        <input type="password" id="addUserPassword" name="password" class="input-control ltr-input" minlength="6" required>
                        <span class="form-hint">6 أحرف على الأقل</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary" data-loading-text="جاري الحفظ...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">حفظ المستخدم</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="editUserModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="editUserTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="editUserTitle" class="modal-title">تعديل بيانات المستخدم</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="users.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="editUserId">
                <div class="modal-body">
                    <div class="form-field">
                        <label for="editUserName">الاسم الكامل</label>
                        <input type="text" id="editUserName" name="name" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="editUserEmail">البريد الإلكتروني</label>
                        <input type="email" id="editUserEmail" name="email" class="input-control ltr-input" required>
                    </div>
                    <div class="form-field">
                        <label for="editUserPassword">كلمة المرور الجديدة (اختياري)</label>
                        <input type="password" id="editUserPassword" name="password" class="input-control ltr-input" minlength="6">
                        <span class="form-hint">اتركه فارغاً للإبقاء على كلمة المرور الحالية</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary" data-loading-text="جاري التحديث...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">تحديث البيانات</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteUserModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="deleteUserTitle">
        <div class="modal-dialog modal-sm">
            <div class="modal-header">
                <h3 id="deleteUserTitle" class="modal-title">تأكيد الحذف</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="users.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteUserId">
                <div class="modal-body">
                    <p>هل أنت متأكد من رغبتك في حذف المستخدم <strong id="deleteUserName"></strong>؟ لا يمكن التراجع عن هذا الإجراء.</p>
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
        document.querySelectorAll('.js-edit-user').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('editUserId').value = btn.dataset.id;
                document.getElementById('editUserName').value = btn.dataset.name;
                document.getElementById('editUserEmail').value = btn.dataset.email;
                document.getElementById('editUserPassword').value = '';
                document.getElementById('editUserModal').classList.add('is-open');
            });
        });

        document.querySelectorAll('.js-delete-user').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('deleteUserId').value = btn.dataset.id;
                document.getElementById('deleteUserName').textContent = btn.dataset.name;
                document.getElementById('deleteUserModal').classList.add('is-open');
            });
        });
    </script>
</body>
</html>
