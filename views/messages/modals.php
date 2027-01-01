<!-- Image Lightbox Modal -->
<div id="msgLightboxModal" class="community-modal hidden" role="dialog" aria-modal="true">
    <div class="community-modal-backdrop" data-close-msg-modal="msgLightboxModal"></div>
    <div class="msg-lightbox-content">
        <button type="button" class="community-modal-close msg-lightbox-close" data-close-msg-modal="msgLightboxModal" aria-label="<?php echo h(t('community_close')); ?>">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
        <img id="msgLightboxImg" src="" alt="<?php echo h(t('msg_image_alt')); ?>">
    </div>
</div>

<!-- Report Message / Conversation Modal -->
<div id="msgReportModal" class="community-modal hidden" role="dialog" aria-modal="true" aria-labelledby="msgReportModalTitle">
    <div class="community-modal-backdrop" data-close-msg-modal="msgReportModal"></div>
    <div class="community-modal-dialog">
        <div class="community-modal-header">
            <h3 id="msgReportModalTitle"><?php echo h(t('msg_report_modal_title_conv')); ?></h3>
            <button type="button" class="community-modal-close" data-close-msg-modal="msgReportModal" aria-label="<?php echo h(t('community_close')); ?>">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <form id="msgReportForm" class="community-modal-body">
            <input type="hidden" id="msgReportConvId" value="<?php echo $activeConvId; ?>">
            <input type="hidden" id="msgReportMessageId" value="">
            <div class="form-group">
                <label for="msgReportReason" class="form-label"><?php echo h(t('community_report_reason_label')); ?></label>
                <select id="msgReportReason" class="form-control" required>
                    <option value="spam"><?php echo h(t('community_report_reason_spam')); ?></option>
                    <option value="harassment"><?php echo h(t('community_report_reason_harassment')); ?></option>
                    <option value="inappropriate"><?php echo h(t('community_report_reason_inappropriate')); ?></option>
                    <option value="misinformation"><?php echo h(t('community_report_reason_misinformation')); ?></option>
                    <option value="other"><?php echo h(t('community_report_reason_other')); ?></option>
                </select>
            </div>
            <div class="form-group">
                <label for="msgReportDetails" class="form-label"><?php echo h(t('community_report_details_label')); ?></label>
                <textarea id="msgReportDetails" class="form-control" rows="3" maxlength="1000" placeholder="<?php echo h(t('msg_report_details_placeholder')); ?>"></textarea>
            </div>
            <div id="msgReportFeedback" class="form-feedback hidden"></div>
            <div class="community-modal-actions">
                <button type="button" class="btn btn-outline btn-sm" data-close-msg-modal="msgReportModal"><?php echo h(t('community_cancel')); ?></button>
                <button type="submit" class="btn btn-primary btn-sm"><?php echo h(t('community_report_submit')); ?></button>
            </div>
        </form>
    </div>
</div>
