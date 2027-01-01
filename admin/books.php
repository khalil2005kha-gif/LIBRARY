<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireAdminAuth();

$pdo = getDBConnection();
$pageTitle = 'إدارة الكتب';
$activePage = 'books';

const COVER_UPLOAD_DIR = __DIR__ . '/../assets/uploads/covers/';
const PDF_UPLOAD_DIR   = __DIR__ . '/../assets/uploads/pdfs/';
const MAX_COVER_BYTES  = 5 * 1024 * 1024;
const MAX_PDF_BYTES    = 25 * 1024 * 1024;

function resolveCoverSrc(?string $cover): string
{
    if (empty($cover)) {
        return '';
    }
    if (preg_match('#^https?://#i', $cover)) {
        return $cover;
    }
    return '../' . ltrim($cover, '/');
}

function validateCoverUrl(string $url): array
{
    $url = trim($url);
    if ($url === '') {
        return ['ok' => true];
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return ['ok' => false, 'error' => 'رابط صورة الغلاف غير صالح.'];
    }

    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return ['ok' => false, 'error' => 'يجب أن يبدأ رابط الصورة بـ http:// أو https://'];
    }

    return ['ok' => true, 'url' => $url];
}

function validatePurchaseFields(array $post): array
{
    $priceRaw = trim((string) ($post['price'] ?? ''));
    $currency = strtoupper(trim((string) ($post['currency'] ?? 'USD')));
    $purchaseLocation = trim((string) ($post['purchase_location'] ?? ''));
    $purchaseUrl = trim((string) ($post['purchase_url'] ?? ''));

    $price = null;
    if ($priceRaw !== '') {
        if (!is_numeric($priceRaw) || (float) $priceRaw < 0 || (float) $priceRaw > 9999999.99) {
            return ['ok' => false, 'error' => 'يرجى إدخال سعر صحيح (رقم موجب أو صفر).'];
        }
        $price = round((float) $priceRaw, 2);
    }

    if ($currency === '') {
        $currency = 'USD';
    } elseif (!preg_match('/^[A-Z]{2,10}$/', $currency)) {
        return ['ok' => false, 'error' => 'رمز العملة غير صالح (مثال: USD, SAR, EUR).'];
    }

    if (mb_strlen($purchaseLocation, 'UTF-8') > 255) {
        return ['ok' => false, 'error' => 'اسم مكان الشراء يجب ألا يتجاوز 255 حرفاً.'];
    }

    if ($purchaseUrl !== '') {
        if (mb_strlen($purchaseUrl, 'UTF-8') > 500 || !filter_var($purchaseUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'رابط الشراء غير صالح.'];
        }
        $scheme = strtolower((string) parse_url($purchaseUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'error' => 'يجب أن يبدأ رابط الشراء بـ http:// أو https://'];
        }
    }

    return [
        'ok'                => true,
        'price'             => $price,
        'currency'          => $currency,
        'purchase_location' => $purchaseLocation !== '' ? $purchaseLocation : null,
        'purchase_url'      => $purchaseUrl !== '' ? $purchaseUrl : null,
    ];
}

function handleCoverUpload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'حدث خطأ أثناء رفع صورة الغلاف.'];
    }

    if (($file['size'] ?? 0) > MAX_COVER_BYTES) {
        return ['ok' => false, 'error' => 'حجم صورة الغلاف يجب ألا يتجاوز 5 ميجابايت.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'صيغة صورة الغلاف غير مدعومة. الصيغ المسموحة: JPG, PNG, WEBP.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowedMimes, true) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'الملف المرفوع ليس صورة صالحة.'];
    }

    if (!is_dir(COVER_UPLOAD_DIR)) {
        mkdir(COVER_UPLOAD_DIR, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = COVER_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'تعذر حفظ صورة الغلاف على الخادم.'];
    }

    return ['ok' => true, 'path' => 'assets/uploads/covers/' . $filename];
}

function handlePdfUpload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'حدث خطأ أثناء رفع ملف PDF.'];
    }

    if (($file['size'] ?? 0) > MAX_PDF_BYTES) {
        return ['ok' => false, 'error' => 'حجم ملف PDF يجب ألا يتجاوز 25 ميجابايت.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
        return ['ok' => false, 'error' => 'يُسمح برفع ملفات PDF فقط.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if ($mime !== 'application/pdf') {
        return ['ok' => false, 'error' => 'الملف المرفوع ليس ملف PDF صالحاً.'];
    }

    if (!is_dir(PDF_UPLOAD_DIR)) {
        mkdir(PDF_UPLOAD_DIR, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.pdf';
    $dest = PDF_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'تعذر حفظ ملف PDF على الخادم.'];
    }

    return ['ok' => true, 'path' => 'assets/uploads/pdfs/' . $filename];
}

function deleteUploadedAsset(?string $relativePath): void
{
    if (empty($relativePath)) {
        return;
    }
    $normalized = str_replace('\\', '/', $relativePath);
    if (!str_starts_with($normalized, 'assets/uploads/')) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/../' . $normalized);
    $uploadsRoot = realpath(__DIR__ . '/../assets/uploads');
    if ($fullPath && $uploadsRoot && str_starts_with($fullPath, $uploadsRoot) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'انتهت صلاحية الجلسة أو الطلب غير صالح.');
        header('Location: books.php');
        exit;
    }

    if ($action === 'add') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $author = trim((string) ($_POST['author'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $categoryId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
        $coverMode = ($_POST['cover_mode'] ?? 'upload') === 'url' ? 'url' : 'upload';
        $coverUrl = trim((string) ($_POST['cover_url'] ?? ''));

        if ($title === '' || $author === '') {
            setFlashMessage('error', 'يرجى إدخال عنوان الكتاب واسم المؤلف.');
            header('Location: books.php');
            exit;
        }

        $purchaseRes = validatePurchaseFields($_POST);
        if (!$purchaseRes['ok']) {
            setFlashMessage('error', $purchaseRes['error']);
            header('Location: books.php');
            exit;
        }

        $finalCover = null;
        $uploadedCoverPath = null;

        if ($coverMode === 'url') {
            $urlRes = validateCoverUrl($coverUrl);
            if (!$urlRes['ok']) {
                setFlashMessage('error', $urlRes['error']);
                header('Location: books.php');
                exit;
            }
            $finalCover = $urlRes['url'] ?? null;
        } else {
            $coverRes = handleCoverUpload($_FILES['cover_image'] ?? []);
            if (!$coverRes['ok']) {
                setFlashMessage('error', $coverRes['error']);
                header('Location: books.php');
                exit;
            }
            $uploadedCoverPath = $coverRes['path'] ?? null;
            $finalCover = $uploadedCoverPath;
        }

        $pdfRes = handlePdfUpload($_FILES['pdf_file'] ?? []);
        if (!$pdfRes['ok']) {
            deleteUploadedAsset($uploadedCoverPath);
            setFlashMessage('error', $pdfRes['error']);
            header('Location: books.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO books (title, author, description, cover_image, pdf_file, category_id, price, currency, purchase_location, purchase_url)
                 VALUES (:title, :author, :description, :cover_image, :pdf_file, :category_id, :price, :currency, :purchase_location, :purchase_url)'
            );
            $stmt->execute([
                ':title'             => $title,
                ':author'            => $author,
                ':description'       => $description !== '' ? $description : null,
                ':cover_image'       => $finalCover,
                ':pdf_file'          => $pdfRes['path'] ?? null,
                ':category_id'       => $categoryId,
                ':price'             => $purchaseRes['price'],
                ':currency'          => $purchaseRes['currency'],
                ':purchase_location' => $purchaseRes['purchase_location'],
                ':purchase_url'      => $purchaseRes['purchase_url'],
            ]);
            setFlashMessage('success', 'تمت إضافة الكتاب بنجاح.');
        } catch (PDOException $e) {
            deleteUploadedAsset($uploadedCoverPath);
            deleteUploadedAsset($pdfRes['path'] ?? null);
            error_log('Book add error: ' . $e->getMessage());
            setFlashMessage('error', 'حدث خطأ أثناء إضافة الكتاب.');
        }
    } elseif ($action === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $author = trim((string) ($_POST['author'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $categoryId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
        $coverMode = ($_POST['cover_mode'] ?? 'upload') === 'url' ? 'url' : 'upload';
        $coverUrl = trim((string) ($_POST['cover_url'] ?? ''));

        if ($id <= 0 || $title === '' || $author === '') {
            setFlashMessage('error', 'بيانات تعديل الكتاب غير صالحة.');
            header('Location: books.php');
            exit;
        }

        $purchaseRes = validatePurchaseFields($_POST);
        if (!$purchaseRes['ok']) {
            setFlashMessage('error', $purchaseRes['error']);
            header('Location: books.php');
            exit;
        }

        $existingStmt = $pdo->prepare('SELECT cover_image, pdf_file FROM books WHERE id = :id LIMIT 1');
        $existingStmt->execute([':id' => $id]);
        $existingBook = $existingStmt->fetch();

        if (!$existingBook) {
            setFlashMessage('error', 'الكتاب المطلوب غير موجود.');
            header('Location: books.php');
            exit;
        }

        $newCoverPath = $existingBook['cover_image'];
        $coverReplaced = false;
        $uploadedCoverPath = null;

        if ($coverMode === 'url') {
            if ($coverUrl !== '') {
                $urlRes = validateCoverUrl($coverUrl);
                if (!$urlRes['ok']) {
                    setFlashMessage('error', $urlRes['error']);
                    header('Location: books.php');
                    exit;
                }
                if ($urlRes['url'] !== $existingBook['cover_image']) {
                    $newCoverPath = $urlRes['url'];
                    $coverReplaced = true;
                }
            }
        } else {
            $coverRes = handleCoverUpload($_FILES['cover_image'] ?? []);
            if (!$coverRes['ok']) {
                setFlashMessage('error', $coverRes['error']);
                header('Location: books.php');
                exit;
            }
            if (!empty($coverRes['path'])) {
                $uploadedCoverPath = $coverRes['path'];
                $newCoverPath = $uploadedCoverPath;
                $coverReplaced = true;
            }
        }

        $pdfRes = handlePdfUpload($_FILES['pdf_file'] ?? []);
        if (!$pdfRes['ok']) {
            deleteUploadedAsset($uploadedCoverPath);
            setFlashMessage('error', $pdfRes['error']);
            header('Location: books.php');
            exit;
        }

        $newPdfPath = $pdfRes['path'] ?? $existingBook['pdf_file'];

        try {
            $stmt = $pdo->prepare(
                'UPDATE books
                 SET title = :title,
                     author = :author,
                     description = :description,
                     cover_image = :cover_image,
                     pdf_file = :pdf_file,
                     category_id = :category_id,
                     price = :price,
                     currency = :currency,
                     purchase_location = :purchase_location,
                     purchase_url = :purchase_url
                 WHERE id = :id'
            );
            $stmt->execute([
                ':title'             => $title,
                ':author'            => $author,
                ':description'       => $description !== '' ? $description : null,
                ':cover_image'       => $newCoverPath,
                ':pdf_file'          => $newPdfPath,
                ':category_id'       => $categoryId,
                ':price'             => $purchaseRes['price'],
                ':currency'          => $purchaseRes['currency'],
                ':purchase_location' => $purchaseRes['purchase_location'],
                ':purchase_url'      => $purchaseRes['purchase_url'],
                ':id'                => $id,
            ]);

            if ($coverReplaced && !empty($existingBook['cover_image'])) {
                deleteUploadedAsset($existingBook['cover_image']);
            }
            if (!empty($pdfRes['path']) && !empty($existingBook['pdf_file'])) {
                deleteUploadedAsset($existingBook['pdf_file']);
            }

            setFlashMessage('success', 'تم تحديث بيانات الكتاب بنجاح.');
        } catch (PDOException $e) {
            deleteUploadedAsset($uploadedCoverPath);
            if (!empty($pdfRes['path'])) {
                deleteUploadedAsset($pdfRes['path']);
            }
            error_log('Book edit error: ' . $e->getMessage());
            setFlashMessage('error', 'حدث خطأ أثناء تحديث بيانات الكتاب.');
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            setFlashMessage('error', 'معرّف الكتاب غير صالح.');
        } else {
            try {
                $existingStmt = $pdo->prepare('SELECT cover_image, pdf_file FROM books WHERE id = :id LIMIT 1');
                $existingStmt->execute([':id' => $id]);
                $existingBook = $existingStmt->fetch();

                $delStmt = $pdo->prepare('DELETE FROM books WHERE id = :id');
                $delStmt->execute([':id' => $id]);

                if ($existingBook) {
                    deleteUploadedAsset($existingBook['cover_image'] ?? null);
                    deleteUploadedAsset($existingBook['pdf_file'] ?? null);
                }

                setFlashMessage('success', 'تم حذف الكتاب بنجاح.');
            } catch (PDOException $e) {
                error_log('Book delete error: ' . $e->getMessage());
                setFlashMessage('error', 'حدث خطأ أثناء حذف الكتاب.');
            }
        }
    }

    header('Location: books.php');
    exit;
}

$categories = [];
try {
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
} catch (PDOException $e) {
    error_log('Categories list error: ' . $e->getMessage());
}

$search = trim((string) ($_GET['q'] ?? ''));
$filterCategory = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int) $_GET['category_id'] : 0;
$books = [];

try {
    $sql = 'SELECT b.id, b.title, b.author, b.description, b.cover_image, b.pdf_file, b.category_id,
                   b.price, b.currency, b.purchase_location, b.purchase_url, b.created_at,
                   c.name AS category_name
            FROM books b
            LEFT JOIN categories c ON c.id = b.category_id
            WHERE 1=1';
    $params = [];

    if ($search !== '') {
        $sql .= ' AND (b.title LIKE :q_title OR b.author LIKE :q_author)';
        $like = '%' . $search . '%';
        $params[':q_title'] = $like;
        $params[':q_author'] = $like;
    }

    if ($filterCategory > 0) {
        $sql .= ' AND b.category_id = :category_id';
        $params[':category_id'] = $filterCategory;
    }

    $sql .= ' ORDER BY b.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $books = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Books fetch error: ' . $e->getMessage());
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
                <form method="GET" action="books.php" class="search-filter-form">
                    <div class="search-input-group">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input
                            type="text"
                            name="q"
                            class="input-control"
                            placeholder="ابحث بعنوان الكتاب أو المؤلف..."
                            value="<?php echo e($search); ?>"
                        >
                    </div>

                    <select name="category_id" class="select-control" aria-label="تصفية حسب التصنيف">
                        <option value="">جميع التصنيفات</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo (int) $cat['id']; ?>" <?php echo $filterCategory === (int) $cat['id'] ? 'selected' : ''; ?>>
                                <?php echo e($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn btn-secondary">تطبيق</button>
                    <?php if ($search !== '' || $filterCategory > 0): ?>
                        <a href="books.php" class="btn btn-secondary">إعادة ضبط</a>
                    <?php endif; ?>
                </form>

                <button type="button" id="openAddBookBtn" class="btn btn-primary" data-modal-open="addBookModal">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    <span>إضافة كتاب</span>
                </button>
            </div>

            <section class="card-panel">
                <div class="card-panel-header">
                    <h2 class="card-panel-title">قائمة الكتب (<?php echo count($books); ?>)</h2>
                </div>

                <?php if (empty($books)): ?>
                    <div class="empty-state">
                        <p>لا توجد كتب مطابقة للعرض حالياً.</p>
                    </div>
                <?php else: ?>
                    <div class="data-table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th><span class="th-content"><i class="fa-solid fa-image" aria-hidden="true"></i><span>الغلاف</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-book" aria-hidden="true"></i><span>عنوان الكتاب</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-user-pen" aria-hidden="true"></i><span>المؤلف</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-folder-open" aria-hidden="true"></i><span>التصنيف</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-tag" aria-hidden="true"></i><span>السعر</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span>ملف PDF</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span>تاريخ الإضافة</span></span></th>
                                    <th><span class="th-content"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>الإجراءات</span></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($books as $book): ?>
                                    <?php
                                        $coverSrc = resolveCoverSrc($book['cover_image'] ?? null);
                                        $isExternalCover = !empty($book['cover_image']) && preg_match('#^https?://#i', (string) $book['cover_image']);
                                        $pdfName = !empty($book['pdf_file']) ? basename((string) $book['pdf_file']) : '';
                                    ?>
                                    <tr>
                                        <td>
                                            <?php if ($coverSrc !== ''): ?>
                                                <img
                                                    src="<?php echo e($coverSrc); ?>"
                                                    alt="<?php echo e($book['title']); ?>"
                                                    class="book-cover-thumb"
                                                >
                                            <?php else: ?>
                                                <div class="book-cover-placeholder" aria-hidden="true">
                                                    <i class="fa-solid fa-book"></i>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?php echo e($book['title']); ?></strong></td>
                                        <td><?php echo e($book['author']); ?></td>
                                        <td>
                                            <?php if (!empty($book['category_name'])): ?>
                                                <span class="badge badge-sky"><?php echo e($book['category_name']); ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-muted">بدون تصنيف</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($book['price'] !== null && $book['price'] !== ''): ?>
                                                <span class="badge badge-sky"><?php echo e(number_format((float) $book['price'], 2) . ' ' . ($book['currency'] ?: 'USD')); ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-muted">غير محدد</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($book['pdf_file'])): ?>
                                                <a href="../pdf.php?id=<?php echo (int) $book['id']; ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">
                                                    عرض PDF
                                                </a>
                                            <?php else: ?>
                                                <span class="badge badge-muted">لا يوجد</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo e(date('Y-m-d', strtotime((string) $book['created_at']))); ?></td>
                                        <td>
                                            <div class="table-actions">
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-icon-edit js-edit-book"
                                                    data-id="<?php echo (int) $book['id']; ?>"
                                                    data-title="<?php echo e($book['title']); ?>"
                                                    data-author="<?php echo e($book['author']); ?>"
                                                    data-description="<?php echo e((string) ($book['description'] ?? '')); ?>"
                                                    data-category-id="<?php echo (int) ($book['category_id'] ?? 0); ?>"
                                                    data-price="<?php echo $book['price'] !== null ? e((string) $book['price']) : ''; ?>"
                                                    data-currency="<?php echo e((string) ($book['currency'] ?? 'USD')); ?>"
                                                    data-purchase-location="<?php echo e((string) ($book['purchase_location'] ?? '')); ?>"
                                                    data-purchase-url="<?php echo e((string) ($book['purchase_url'] ?? '')); ?>"
                                                    data-cover-src="<?php echo e($coverSrc); ?>"
                                                    data-cover-raw="<?php echo e((string) ($book['cover_image'] ?? '')); ?>"
                                                    data-cover-is-url="<?php echo $isExternalCover ? '1' : '0'; ?>"
                                                    data-pdf-file="<?php echo e((string) ($book['pdf_file'] ?? '')); ?>"
                                                    data-pdf-name="<?php echo e($pdfName); ?>"
                                                >
                                                    تعديل
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-icon-delete js-delete-book"
                                                    data-id="<?php echo (int) $book['id']; ?>"
                                                    data-title="<?php echo e($book['title']); ?>"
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

    <div id="addBookModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="addBookTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="addBookTitle" class="modal-title">إضافة كتاب جديد</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="books.php" enctype="multipart/form-data" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="cover_mode" id="addCoverMode" value="upload">
                <div class="modal-body">
                    <div class="form-field">
                        <label for="addBookName">عنوان الكتاب</label>
                        <input type="text" id="addBookName" name="title" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="addBookAuthor">اسم المؤلف</label>
                        <input type="text" id="addBookAuthor" name="author" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="addBookCategory">التصنيف</label>
                        <select id="addBookCategory" name="category_id" class="input-control">
                            <option value="">-- اختر التصنيف (اختياري) --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo (int) $cat['id']; ?>"><?php echo e($cat['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="addBookDesc">نبذة عن الكتاب (اختياري)</label>
                        <textarea id="addBookDesc" name="description" class="textarea-control" rows="3"></textarea>
                    </div>

                    <div class="form-field">
                        <label>غلاف الكتاب</label>
                        <div class="cover-tabs" data-cover-switcher="add">
                            <button type="button" class="cover-tab active" data-mode="upload">رفع صورة من الجهاز</button>
                            <button type="button" class="cover-tab" data-mode="url">رابط صورة (URL)</button>
                        </div>

                        <div id="addCoverUploadPanel" class="cover-panel active">
                            <input type="file" id="addBookCoverFile" name="cover_image" class="input-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                            <span class="form-hint">JPG, PNG, WEBP — الحد الأقصى 5 ميجابايت</span>
                        </div>

                        <div id="addCoverUrlPanel" class="cover-panel">
                            <input type="url" id="addBookCoverUrl" name="cover_url" class="input-control ltr-input" placeholder="https://example.com/cover.jpg">
                            <span class="form-hint">أدخل رابطاً مباشراً لصورة الغلاف</span>
                        </div>

                        <div id="addCoverPreviewBox" class="cover-preview-box">
                            <img id="addCoverPreviewImg" src="" alt="معاينة الغلاف" class="cover-preview-img">
                            <span class="cover-preview-label">معاينة صورة الغلاف</span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="addBookPdf">ملف الكتاب (PDF)</label>
                        <input type="file" id="addBookPdf" name="pdf_file" class="input-control" accept=".pdf,application/pdf">
                        <span class="form-hint">الحد الأقصى 25 ميجابايت</span>
                    </div>

                    <div class="form-field">
                        <label for="addBookPrice">سعر الكتاب (اختياري)</label>
                        <input type="number" id="addBookPrice" name="price" class="input-control ltr-input" step="0.01" min="0" placeholder="25.00">
                    </div>
                    <div class="form-field">
                        <label for="addBookCurrency">العملة</label>
                        <select id="addBookCurrency" name="currency" class="input-control">
                            <option value="USD">USD</option>
                            <option value="SAR">SAR</option>
                            <option value="AED">AED</option>
                            <option value="JOD">JOD</option>
                            <option value="EGP">EGP</option>
                            <option value="EUR">EUR</option>
                            <option value="GBP">GBP</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="addBookPurchaseLocation">مكان الشراء / اسم المتجر (اختياري)</label>
                        <input type="text" id="addBookPurchaseLocation" name="purchase_location" class="input-control" maxlength="255" placeholder="مثال: مكتبة خليل">
                    </div>
                    <div class="form-field">
                        <label for="addBookPurchaseUrl">رابط الشراء (اختياري)</label>
                        <input type="url" id="addBookPurchaseUrl" name="purchase_url" class="input-control ltr-input" maxlength="500" placeholder="https://example.com/book">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary" data-loading-text="جاري الحفظ...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">حفظ الكتاب</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="editBookModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="editBookTitle">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 id="editBookTitle" class="modal-title">تعديل بيانات الكتاب</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="books.php" enctype="multipart/form-data" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="editBookId">
                <input type="hidden" name="cover_mode" id="editCoverMode" value="upload">
                <div class="modal-body">
                    <div class="form-field">
                        <label for="editBookName">عنوان الكتاب</label>
                        <input type="text" id="editBookName" name="title" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="editBookAuthor">اسم المؤلف</label>
                        <input type="text" id="editBookAuthor" name="author" class="input-control" required>
                    </div>
                    <div class="form-field">
                        <label for="editBookCategory">التصنيف</label>
                        <select id="editBookCategory" name="category_id" class="input-control">
                            <option value="">-- بدون تصنيف --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo (int) $cat['id']; ?>"><?php echo e($cat['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="editBookDesc">نبذة عن الكتاب (اختياري)</label>
                        <textarea id="editBookDesc" name="description" class="textarea-control" rows="3"></textarea>
                    </div>

                    <div class="form-field">
                        <label>غلاف الكتاب</label>
                        <div class="cover-tabs" data-cover-switcher="edit">
                            <button type="button" class="cover-tab active" data-mode="upload">رفع صورة جديدة</button>
                            <button type="button" class="cover-tab" data-mode="url">رابط صورة (URL)</button>
                        </div>

                        <div id="editCoverUploadPanel" class="cover-panel active">
                            <input type="file" id="editBookCoverFile" name="cover_image" class="input-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                            <span class="form-hint">اتركه فارغاً للإبقاء على الغلاف الحالي</span>
                        </div>

                        <div id="editCoverUrlPanel" class="cover-panel">
                            <input type="url" id="editBookCoverUrl" name="cover_url" class="input-control ltr-input" placeholder="https://example.com/cover.jpg">
                            <span class="form-hint">أدخل رابطاً جديداً أو اتركه فارغاً للإبقاء على الغلاف الحالي</span>
                        </div>

                        <div id="editCoverPreviewBox" class="cover-preview-box">
                            <img id="editCoverPreviewImg" src="" alt="معاينة الغلاف" class="cover-preview-img">
                            <span id="editCoverPreviewLabel" class="cover-preview-label">الغلاف الحالي</span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="editBookPdf">ملف الكتاب (PDF)</label>
                        <div id="editPdfCurrentBox" class="pdf-current-box">
                            <span>الملف الحالي: <strong id="editPdfCurrentName"></strong></span>
                            <a id="editPdfCurrentLink" href="#" target="_blank" rel="noopener" class="btn btn-sm btn-secondary">عرض</a>
                        </div>
                        <input type="file" id="editBookPdf" name="pdf_file" class="input-control" accept=".pdf,application/pdf">
                        <span class="form-hint">اتركه فارغاً للإبقاء على الملف الحالي</span>
                    </div>

                    <div class="form-field">
                        <label for="editBookPrice">سعر الكتاب (اختياري)</label>
                        <input type="number" id="editBookPrice" name="price" class="input-control ltr-input" step="0.01" min="0" placeholder="25.00">
                    </div>
                    <div class="form-field">
                        <label for="editBookCurrency">العملة</label>
                        <select id="editBookCurrency" name="currency" class="input-control">
                            <option value="USD">USD</option>
                            <option value="SAR">SAR</option>
                            <option value="AED">AED</option>
                            <option value="JOD">JOD</option>
                            <option value="EGP">EGP</option>
                            <option value="EUR">EUR</option>
                            <option value="GBP">GBP</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="editBookPurchaseLocation">مكان الشراء / اسم المتجر (اختياري)</label>
                        <input type="text" id="editBookPurchaseLocation" name="purchase_location" class="input-control" maxlength="255" placeholder="مثال: مكتبة خليل">
                    </div>
                    <div class="form-field">
                        <label for="editBookPurchaseUrl">رابط الشراء (اختياري)</label>
                        <input type="url" id="editBookPurchaseUrl" name="purchase_url" class="input-control ltr-input" maxlength="500" placeholder="https://example.com/book">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-modal-close>إلغاء</button>
                    <button type="submit" class="btn btn-primary" data-loading-text="جاري التحديث...">
                        <span class="btn-spinner" aria-hidden="true"></span>
                        <span class="btn-label">تحديث الكتاب</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteBookModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="deleteBookTitle">
        <div class="modal-dialog modal-sm">
            <div class="modal-header">
                <h3 id="deleteBookTitle" class="modal-title">تأكيد الحذف</h3>
                <button type="button" class="modal-close" data-modal-close aria-label="إغلاق">&times;</button>
            </div>
            <form method="POST" action="books.php" class="js-loading-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteBookId">
                <div class="modal-body">
                    <p>هل أنت متأكد من حذف الكتاب <strong id="deleteBookName"></strong>؟ سيتم حذف ملفاته المرفوعة أيضاً.</p>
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
        function setupCoverWidget(prefix) {
            const switcher = document.querySelector(`[data-cover-switcher="${prefix}"]`);
            const modeInput = document.getElementById(`${prefix}CoverMode`);
            const uploadPanel = document.getElementById(`${prefix}CoverUploadPanel`);
            const urlPanel = document.getElementById(`${prefix}CoverUrlPanel`);
            const fileInput = document.getElementById(`${prefix}BookCoverFile`);
            const urlInput = document.getElementById(`${prefix}BookCoverUrl`);
            const previewBox = document.getElementById(`${prefix}CoverPreviewBox`);
            const previewImg = document.getElementById(`${prefix}CoverPreviewImg`);

            const setMode = (mode) => {
                modeInput.value = mode;
                switcher.querySelectorAll('.cover-tab').forEach((tab) => {
                    tab.classList.toggle('active', tab.dataset.mode === mode);
                });
                uploadPanel.classList.toggle('active', mode === 'upload');
                urlPanel.classList.toggle('active', mode === 'url');
            };

            switcher.querySelectorAll('.cover-tab').forEach((tab) => {
                tab.addEventListener('click', () => setMode(tab.dataset.mode));
            });

            const showPreview = (src) => {
                if (src) {
                    previewImg.src = src;
                    previewBox.classList.add('is-visible');
                } else {
                    previewImg.removeAttribute('src');
                    previewBox.classList.remove('is-visible');
                }
            };

            fileInput.addEventListener('change', () => {
                const file = fileInput.files && fileInput.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = (e) => showPreview(e.target.result);
                reader.readAsDataURL(file);
            });

            urlInput.addEventListener('input', () => {
                const val = urlInput.value.trim();
                if (/^https?:\/\/.+/i.test(val)) {
                    showPreview(val);
                }
            });

            previewImg.addEventListener('error', () => {
                previewBox.classList.remove('is-visible');
            });

            return { setMode, showPreview, fileInput, urlInput };
        }

        const addCover = setupCoverWidget('add');
        const editCover = setupCoverWidget('edit');

        const openAddBtn = document.getElementById('openAddBookBtn');
        if (openAddBtn) {
            openAddBtn.addEventListener('click', () => {
                addCover.setMode('upload');
                addCover.fileInput.value = '';
                addCover.urlInput.value = '';
                addCover.showPreview('');
            });
        }

        document.querySelectorAll('.js-edit-book').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('editBookId').value = btn.dataset.id;
                document.getElementById('editBookName').value = btn.dataset.title;
                document.getElementById('editBookAuthor').value = btn.dataset.author;
                document.getElementById('editBookDesc').value = btn.dataset.description;

                const catVal = btn.dataset.categoryId;
                document.getElementById('editBookCategory').value = catVal && catVal !== '0' ? catVal : '';
                document.getElementById('editBookPrice').value = btn.dataset.price || '';
                document.getElementById('editBookCurrency').value = btn.dataset.currency || 'USD';
                document.getElementById('editBookPurchaseLocation').value = btn.dataset.purchaseLocation || '';
                document.getElementById('editBookPurchaseUrl').value = btn.dataset.purchaseUrl || '';

                editCover.fileInput.value = '';
                const isUrl = btn.dataset.coverIsUrl === '1';
                if (isUrl) {
                    editCover.setMode('url');
                    editCover.urlInput.value = btn.dataset.coverRaw || '';
                } else {
                    editCover.setMode('upload');
                    editCover.urlInput.value = '';
                }
                editCover.showPreview(btn.dataset.coverSrc || '');

                const pdfBox = document.getElementById('editPdfCurrentBox');
                const pdfNameEl = document.getElementById('editPdfCurrentName');
                const pdfLinkEl = document.getElementById('editPdfCurrentLink');
                if (btn.dataset.pdfFile) {
                    pdfNameEl.textContent = btn.dataset.pdfName || 'ملف PDF';
                    pdfLinkEl.href = '../pdf.php?id=' + btn.dataset.id;
                    pdfBox.classList.add('is-visible');
                } else {
                    pdfBox.classList.remove('is-visible');
                }

                document.getElementById('editBookModal').classList.add('is-open');
            });
        });

        document.querySelectorAll('.js-delete-book').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('deleteBookId').value = btn.dataset.id;
                document.getElementById('deleteBookName').textContent = btn.dataset.title;
                document.getElementById('deleteBookModal').classList.add('is-open');
            });
        });
    </script>
</body>
</html>
