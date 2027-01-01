<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/user_auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/messaging.php';
require_once __DIR__ . '/includes/messages_service.php';

currentLang();
requireUserAuth();

$pdo = getDBConnection();
$userId = (int) $_SESSION['user_id'];
updateUserLastSeen($pdo, $userId);

$activeNav = 'messages';
$pageMetaTitle = t('msg_page_title');

$viewData = loadMessagesPageData($pdo, $userId, $_GET);
extract($viewData, EXTR_SKIP);

$msgI18n = getMessagingJsTranslations();

require __DIR__ . '/includes/header.php';
?>
<main class="messaging-main"
      data-csrf-token="<?php echo h($csrfToken); ?>"
      data-current-user-id="<?php echo $userId; ?>"
      data-active-conv-id="<?php echo $activeConvId; ?>"
      data-last-message-id="<?php echo $lastMessageId; ?>">
    <div class="container messaging-container">
        <?php if ($flash): ?>
            <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                <i class="fa-solid <?php echo $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>" aria-hidden="true"></i>
                <span><?php echo h($flash['message']); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($startError !== ''): ?>
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span><?php echo h($startError); ?></span>
            </div>
        <?php endif; ?>

        <div class="messaging-shell <?php echo $activeConv ? 'has-active-chat' : ''; ?>" id="messagingShell">
            <?php require __DIR__ . '/views/messages/inbox_sidebar.php'; ?>
            <?php require __DIR__ . '/views/messages/chat_pane.php'; ?>
        </div>
    </div>
</main>

<?php require __DIR__ . '/views/messages/modals.php'; ?>

<script>
window.KHALIL_MSG_I18N = <?php echo json_encode($msgI18n, JSON_UNESCAPED_UNICODE); ?>;
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
<script src="assets/js/frontend.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/frontend.js'); ?>"></script>
<script src="assets/js/messaging.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/js/messaging.js'); ?>"></script>
</body>
</html>
