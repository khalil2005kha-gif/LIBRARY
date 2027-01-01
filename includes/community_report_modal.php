<?php

declare(strict_types=1);

if (!isset($csrfToken)) {
    $csrfToken = getFrontendCsrfToken();
}
$reportReasons = [
    'spam'           => t('community_report_reason_spam'),
    'harassment'     => t('community_report_reason_harassment'),
    'inappropriate'  => t('community_report_reason_inappropriate'),
    'misinformation' => t('community_report_reason_misinformation'),
    'other'          => t('community_report_reason_other'),
];
?>
<div id="reportPostModal" class="community-modal" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="reportModalTitle">
    <div class="community-modal-backdrop js-close-report-modal"></div>
    <div class="community-modal-dialog">
        <div class="community-modal-header">
            <h3 id="reportModalTitle"><?php echo h(t('community_report_modal_title')); ?></h3>
            <button type="button" class="post-icon-btn js-close-report-modal" aria-label="<?php echo h(t('community_close')); ?>">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <form id="reportPostForm" method="POST" action="community-action.php">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>">
            <input type="hidden" name="action" value="report_post">
            <input type="hidden" name="post_id" id="reportPostId" value="">
            <input type="hidden" name="return_url" value="<?php echo h($_SERVER['REQUEST_URI'] ?? 'community.php'); ?>">

            <div class="form-group">
                <label for="reportReasonSelect" class="form-label"><?php echo h(t('community_report_reason_label')); ?></label>
                <select id="reportReasonSelect" name="reason" class="form-control" required>
                    <?php foreach ($reportReasons as $rKey => $rLabel): ?>
                        <option value="<?php echo h($rKey); ?>"><?php echo h($rLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="reportDetails" class="form-label"><?php echo h(t('community_report_details_label')); ?></label>
                <textarea id="reportDetails" name="details" rows="3" maxlength="1000" class="form-control" placeholder="<?php echo h(t('community_report_details_placeholder')); ?>"></textarea>
            </div>

            <div class="community-form-actions">
                <button type="button" class="btn btn-outline js-close-report-modal"><?php echo h(t('community_cancel')); ?></button>
                <button type="submit" class="btn btn-primary"><?php echo h(t('community_report_submit')); ?></button>
            </div>
        </form>
    </div>
</div>
