<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reading_stats.php';

currentLang();

$bookId = (int) ($_GET['id'] ?? 0);
if (!isUserLoggedIn()) {
    setFrontendFlash('error', t('err_pdf_login_required'));
    $redirect = $bookId > 0 ? ('reader.php?id=' . $bookId) : 'books.php';
    header('Location: login.php?redirect=' . urlencode($redirect));
    exit;
}

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
$book = null;

if ($bookId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT id, title, author, pdf_file FROM books WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $bookId]);
        $book = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('Reader book query error: ' . $e->getMessage());
    }
}

if (!$book || empty($book['pdf_file'])) {
    http_response_code(404);
    exit(h(t('err_pdf_unavailable')));
}

$progress = getBookReadingProgress($pdo, $userId, $bookId);
$initialPage = $progress ? max(1, (int) $progress['current_page']) : 1;
$csrfToken = getFrontendCsrfToken();
$activeNav = 'books';
$pageMetaTitle = (string) $book['title'] . ' — ' . t('reader_title_suffix');

require __DIR__ . '/includes/header.php';
?>

    <main>
        <section class="page-section pt-32">
            <div class="container">
                <div class="panel-card" style="padding: 16px 20px; margin-bottom: 16px;">
                    <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
                        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                            <a href="book-details.php?id=<?php echo $bookId; ?>" class="btn btn-outline btn-sm">
                                <i class="fa-solid fa-arrow-<?php echo isRtl() ? 'right' : 'left'; ?>" aria-hidden="true"></i>
                                <span><?php echo h(t('back_to_book_details')); ?></span>
                            </a>
                            <div>
                                <h1 style="font-size:1.1rem; margin:0;"><?php echo h($book['title']); ?></h1>
                                <small style="color:var(--text-muted, #64748b);"><?php echo h($book['author']); ?></small>
                            </div>
                        </div>

                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <button type="button" id="prevPageBtn" class="btn btn-outline btn-sm" aria-label="<?php echo h(t('reader_prev_page')); ?>">
                                <i class="fa-solid fa-chevron-<?php echo isRtl() ? 'right' : 'left'; ?>" aria-hidden="true"></i>
                            </button>

                            <span style="display:inline-flex; align-items:center; gap:6px; font-size:0.9rem;">
                                <input type="number" id="pageNumInput" min="1" value="<?php echo $initialPage; ?>" style="width:64px; text-align:center; padding:4px 6px; border:1px solid #cbd5e1; border-radius:6px;">
                                <span>/ <strong id="pageCountSpan">-</strong></span>
                            </span>

                            <button type="button" id="nextPageBtn" class="btn btn-outline btn-sm" aria-label="<?php echo h(t('reader_next_page')); ?>">
                                <i class="fa-solid fa-chevron-<?php echo isRtl() ? 'left' : 'right'; ?>" aria-hidden="true"></i>
                            </button>

                            <button type="button" id="zoomOutBtn" class="btn btn-outline btn-sm" title="Zoom Out">-</button>
                            <button type="button" id="zoomInBtn" class="btn btn-outline btn-sm" title="Zoom In">+</button>

                            <span id="saveStatusBadge" style="font-size:0.8rem; color:#6B2135; min-width:90px;"></span>

                            <a href="pdf.php?id=<?php echo $bookId; ?>&download=1" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-download" aria-hidden="true"></i>
                                <span><?php echo h(t('download_pdf')); ?></span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="panel-card" style="padding: 16px; text-align:center; overflow-x:auto; background:#f1f5f9;">
                    <div id="readerLoading" style="padding:40px 16px; color:#475569;">
                        <i class="fa-solid fa-spinner fa-spin fa-lg" aria-hidden="true"></i>
                        <p style="margin-top:8px;"><?php echo h(t('reader_loading')); ?></p>
                    </div>
                    <canvas id="pdfCanvas" style="max-width:100%; height:auto; display:none; margin:0 auto; box-shadow:0 4px 20px rgba(0,0,0,0.12); background:#fff;"></canvas>
                </div>
            </div>
        </section>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
    <script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof pdfjsLib === 'undefined') {
                document.getElementById('readerLoading').textContent = <?php echo json_encode(t('reader_load_error'), JSON_UNESCAPED_UNICODE); ?>;
                return;
            }

            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

            const pdfUrl = <?php echo json_encode('pdf.php?id=' . $bookId); ?>;
            const saveUrl = 'save-reading-progress.php';
            const csrfToken = <?php echo json_encode($csrfToken); ?>;
            const bookId = <?php echo $bookId; ?>;
            const savedText = <?php echo json_encode(t('reader_progress_saved'), JSON_UNESCAPED_UNICODE); ?>;

            let pdfDoc = null;
            let pageNum = <?php echo $initialPage; ?>;
            let pageRendering = false;
            let pageNumPending = null;
            let scale = 1.25;
            let saveTimer = null;

            const canvas = document.getElementById('pdfCanvas');
            const ctx = canvas.getContext('2d');
            const loadingEl = document.getElementById('readerLoading');
            const pageNumInput = document.getElementById('pageNumInput');
            const pageCountSpan = document.getElementById('pageCountSpan');
            const saveStatusBadge = document.getElementById('saveStatusBadge');

            function persistProgress(page, total) {
                clearTimeout(saveTimer);
                saveTimer = setTimeout(() => {
                    fetch(saveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            csrf_token: csrfToken,
                            book_id: bookId,
                            current_page: page,
                            total_pages: total
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data && data.ok) {
                            saveStatusBadge.textContent = savedText;
                        }
                    })
                    .catch(() => {});
                }, 350);
            }

            function renderPage(num) {
                pageRendering = true;
                pdfDoc.getPage(num).then(page => {
                    const viewport = page.getViewport({ scale });
                    canvas.height = viewport.height;
                    canvas.width = viewport.width;

                    const renderTask = page.render({ canvasContext: ctx, viewport });
                    return renderTask.promise;
                }).then(() => {
                    pageRendering = false;
                    loadingEl.style.display = 'none';
                    canvas.style.display = 'block';
                    pageNumInput.value = num;
                    persistProgress(num, pdfDoc.numPages);

                    if (pageNumPending !== null) {
                        const next = pageNumPending;
                        pageNumPending = null;
                        renderPage(next);
                    }
                });
            }

            function queueRenderPage(num) {
                if (pageRendering) {
                    pageNumPending = num;
                } else {
                    renderPage(num);
                }
            }

            pdfjsLib.getDocument(pdfUrl).promise.then(doc => {
                pdfDoc = doc;
                pageCountSpan.textContent = doc.numPages;
                pageNumInput.max = doc.numPages;
                if (pageNum > doc.numPages) {
                    pageNum = doc.numPages;
                }
                renderPage(pageNum);
            }).catch(() => {
                loadingEl.textContent = <?php echo json_encode(t('reader_load_error'), JSON_UNESCAPED_UNICODE); ?>;
            });

            document.getElementById('prevPageBtn').addEventListener('click', () => {
                if (!pdfDoc || pageNum <= 1) return;
                pageNum--;
                queueRenderPage(pageNum);
            });

            document.getElementById('nextPageBtn').addEventListener('click', () => {
                if (!pdfDoc || pageNum >= pdfDoc.numPages) return;
                pageNum++;
                queueRenderPage(pageNum);
            });

            pageNumInput.addEventListener('change', () => {
                if (!pdfDoc) return;
                let val = parseInt(pageNumInput.value, 10) || 1;
                val = Math.max(1, Math.min(pdfDoc.numPages, val));
                pageNum = val;
                queueRenderPage(pageNum);
            });

            document.getElementById('zoomInBtn').addEventListener('click', () => {
                if (!pdfDoc || scale >= 2.5) return;
                scale = Math.round((scale + 0.2) * 100) / 100;
                queueRenderPage(pageNum);
            });

            document.getElementById('zoomOutBtn').addEventListener('click', () => {
                if (!pdfDoc || scale <= 0.6) return;
                scale = Math.round((scale - 0.2) * 100) / 100;
                queueRenderPage(pageNum);
            });
        });
    </script>
</body>
</html>
