(function () {
    'use strict';

    const main = document.querySelector('.messaging-main');
    if (!main) {
        return;
    }

    const i18n = window.KHALIL_MSG_I18N || {};
    const csrfToken = main.dataset.csrfToken || '';
    const activeConvId = parseInt(main.dataset.activeConvId || '0', 10);
    let lastMessageId = parseInt(main.dataset.lastMessageId || '0', 10);

    const inboxList = document.getElementById('inboxList');
    const inboxSearchInput = document.getElementById('inboxSearchInput');
    const chatMessagesArea = document.getElementById('chatMessagesArea');
    const chatComposerForm = document.getElementById('chatComposerForm');
    const chatMessageInput = document.getElementById('chatMessageInput');
    const chatSendBtn = document.getElementById('chatSendBtn');
    const chatImageBtn = document.getElementById('chatImageBtn');
    const chatImageInput = document.getElementById('chatImageInput');
    const chatImagePreviewBar = document.getElementById('chatImagePreviewBar');
    const chatImagePreviewImg = document.getElementById('chatImagePreviewImg');
    const chatImagePreviewName = document.getElementById('chatImagePreviewName');
    const chatClearImageBtn = document.getElementById('chatClearImageBtn');
    const chatEmojiToggle = document.getElementById('chatEmojiToggle');
    const chatEmojiPicker = document.getElementById('chatEmojiPicker');
    const chatErrorBanner = document.getElementById('chatErrorBanner');
    const chatBlockedBanner = document.getElementById('chatBlockedBanner');
    const chatBlockedText = document.getElementById('chatBlockedText');
    const chatHeaderDot = document.getElementById('chatHeaderDot');
    const chatPresenceText = document.getElementById('chatPresenceText');
    const chatBlockBtn = document.getElementById('chatBlockBtn');
    const chatReportConvBtn = document.getElementById('chatReportConvBtn');
    const chatDeleteConvBtn = document.getElementById('chatDeleteConvBtn');

    const lightboxModal = document.getElementById('msgLightboxModal');
    const lightboxImg = document.getElementById('msgLightboxImg');
    const reportModal = document.getElementById('msgReportModal');
    const reportModalTitle = document.getElementById('msgReportModalTitle');
    const reportForm = document.getElementById('msgReportForm');
    const reportConvId = document.getElementById('msgReportConvId');
    const reportMsgId = document.getElementById('msgReportMessageId');
    const reportReason = document.getElementById('msgReportReason');
    const reportDetails = document.getElementById('msgReportDetails');
    const reportFeedback = document.getElementById('msgReportFeedback');

    let isSending = false;
    let isPolling = false;
    let searchTimer = null;
    let pollTimer = null;

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function nl2brEscaped(str) {
        return escapeHtml(str).replace(/\n/g, '<br>');
    }

    function isNearBottom(el) {
        if (!el) return true;
        return (el.scrollHeight - el.scrollTop - el.clientHeight) < 120;
    }

    function scrollToBottom(el) {
        if (!el) return;
        el.scrollTop = el.scrollHeight;
    }

    function showError(msg) {
        if (!chatErrorBanner) return;
        if (!msg) {
            chatErrorBanner.classList.add('hidden');
            chatErrorBanner.textContent = '';
            return;
        }
        chatErrorBanner.textContent = msg;
        chatErrorBanner.classList.remove('hidden');
    }

    function updateNavbarBadge(total) {
        const badge = document.getElementById('navMessagesBadge');
        if (!badge) return;
        const count = parseInt(total, 10) || 0;
        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.classList.remove('hidden');
        } else {
            badge.textContent = '0';
            badge.classList.add('hidden');
        }
    }

    function isEmojiOnlyText(text) {
        const trimmed = text.trim();
        if (!trimmed) return false;
        // Strip emoji/pictographs/variation selectors/ZWJ/whitespace; if nothing left, it's emoji-only
        const stripped = trimmed.replace(/[\p{Extended_Pictographic}\u200D\uFE0F\uFE0E\s]/gu, '');
        return stripped.length === 0 && trimmed.length <= 64;
    }

    function buildMessageElement(msg) {
        const row = document.createElement('div');
        row.className = 'chat-msg-row ' + (msg.is_mine ? 'is-mine' : 'is-theirs');
        row.dataset.messageId = String(msg.id);

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble' + (msg.message_type === 'emoji' ? ' is-emoji-only' : '');

        let bodyHtml = '';
        if (msg.message_type === 'image' && msg.image_url) {
            bodyHtml += '<button type="button" class="chat-image-trigger" data-image-src="' + escapeHtml(msg.image_url) + '">' +
                '<img src="' + escapeHtml(msg.image_url) + '" alt="" loading="lazy">' +
                '</button>';
            if (msg.message_content) {
                bodyHtml += '<p class="chat-bubble-text">' + nl2brEscaped(msg.message_content) + '</p>';
            }
        } else if (msg.message_type === 'emoji') {
            bodyHtml += '<div class="chat-emoji-large">' + escapeHtml(msg.message_content) + '</div>';
        } else {
            bodyHtml += '<p class="chat-bubble-text">' + nl2brEscaped(msg.message_content) + '</p>';
        }

        let metaRight = '';
        if (msg.is_mine) {
            const seenClass = msg.status === 'seen' ? 'is-seen' : '';
            const iconClass = msg.status === 'sent' ? 'fa-check' : 'fa-check-double';
            const title = msg.status === 'seen' ? (i18n.tick_seen || 'Seen') : (i18n.tick_delivered || 'Delivered');
            metaRight = '<span class="chat-read-tick ' + seenClass + '" title="' + escapeHtml(title) + '">' +
                '<i class="fa-solid ' + iconClass + '" aria-hidden="true"></i>' +
                '</span>';
        } else {
            metaRight = '<button type="button" class="chat-msg-report-btn" data-message-id="' + msg.id + '" title="' + escapeHtml(i18n.report_action || 'Report') + '">' +
                '<i class="fa-regular fa-flag" aria-hidden="true"></i>' +
                '</button>';
        }

        bubble.innerHTML = bodyHtml +
            '<div class="chat-bubble-meta">' +
                '<span class="chat-bubble-time">' + escapeHtml(msg.time_label) + '</span>' +
                metaRight +
            '</div>';

        row.appendChild(bubble);
        return row;
    }

    function appendMessages(messages) {
        if (!chatMessagesArea || !Array.isArray(messages) || messages.length === 0) {
            return;
        }
        const emptyState = document.getElementById('chatEmptyState');
        if (emptyState) {
            emptyState.remove();
        }

        const shouldScroll = isNearBottom(chatMessagesArea);
        let added = false;

        messages.forEach(function (msg) {
            const mid = parseInt(msg.id, 10);
            if (!mid) return;
            if (chatMessagesArea.querySelector('.chat-msg-row[data-message-id="' + mid + '"]')) {
                if (mid > lastMessageId) lastMessageId = mid;
                return;
            }
            chatMessagesArea.appendChild(buildMessageElement(msg));
            if (mid > lastMessageId) {
                lastMessageId = mid;
            }
            added = true;
        });

        if (added && shouldScroll) {
            scrollToBottom(chatMessagesArea);
        }
    }

    function updateReadTicks(readIds) {
        if (!chatMessagesArea || !Array.isArray(readIds) || readIds.length === 0) return;
        readIds.forEach(function (id) {
            const row = chatMessagesArea.querySelector('.chat-msg-row.is-mine[data-message-id="' + id + '"]');
            if (!row) return;
            const tick = row.querySelector('.chat-read-tick');
            if (tick && !tick.classList.contains('is-seen')) {
                tick.classList.add('is-seen');
                tick.title = i18n.tick_seen || 'Seen';
                const icon = tick.querySelector('i');
                if (icon) {
                    icon.className = 'fa-solid fa-check-double';
                }
            }
        });
    }

    function renderInbox(conversations) {
        if (!inboxList || !Array.isArray(conversations)) return;
        if (conversations.length === 0) {
            const q = inboxSearchInput ? inboxSearchInput.value.trim() : '';
            const emptyText = q ? (i18n.empty_search || 'No conversations found.') : (i18n.empty_inbox || 'No conversations yet.');
            inboxList.innerHTML = '<div class="messaging-inbox-empty" id="inboxEmptyState">' +
                '<i class="fa-regular fa-comment-dots" aria-hidden="true"></i>' +
                '<p>' + escapeHtml(emptyText) + '</p></div>';
            return;
        }

        const html = conversations.map(function (c) {
            const isActive = c.conversation_id === activeConvId ? ' active' : '';
            const hasUnread = c.unread_count > 0 ? ' has-unread' : '';
            const avatarHtml = c.other_avatar
                ? '<img src="' + escapeHtml(c.other_avatar) + '" alt="' + escapeHtml(c.other_name) + '">'
                : '<span class="inbox-avatar-initial">' + escapeHtml(c.other_initial) + '</span>';
            const dotHtml = c.is_online
                ? '<span class="presence-dot online" title="' + escapeHtml(i18n.status_online || 'Online') + '"></span>'
                : '';
            const unreadHtml = c.unread_count > 0
                ? '<span class="inbox-unread-badge">' + (c.unread_count > 99 ? '99+' : c.unread_count) + '</span>'
                : '';

            return '<a href="messages.php?c=' + c.conversation_id + '" class="inbox-item' + isActive + hasUnread + '" data-conv-id="' + c.conversation_id + '">' +
                '<span class="inbox-avatar-wrap">' + avatarHtml + dotHtml + '</span>' +
                '<span class="inbox-item-body">' +
                    '<span class="inbox-item-top">' +
                        '<strong class="inbox-item-name">' + escapeHtml(c.other_name) + '</strong>' +
                        '<time class="inbox-item-time">' + escapeHtml(c.time_label) + '</time>' +
                    '</span>' +
                    '<span class="inbox-item-bottom">' +
                        '<span class="inbox-item-preview">' + escapeHtml(c.preview) + '</span>' +
                        unreadHtml +
                    '</span>' +
                '</span>' +
            '</a>';
        }).join('');

        inboxList.innerHTML = html;
    }

    function applyBlockedUi(blockedState) {
        if (!blockedState || !chatComposerForm) return;
        const blocked = Boolean(blockedState.blocked);
        if (blocked) {
            chatComposerForm.classList.add('is-disabled');
            if (chatMessageInput) chatMessageInput.disabled = true;
            if (chatSendBtn) chatSendBtn.disabled = true;
            if (chatImageBtn) chatImageBtn.disabled = true;
            if (chatEmojiToggle) chatEmojiToggle.disabled = true;
            if (chatBlockedBanner && chatBlockedText) {
                chatBlockedText.textContent = blockedState.blocked_by_me
                    ? (i18n.blocked_by_me_notice || '')
                    : (i18n.blocked_by_other_notice || '');
                chatBlockedBanner.classList.remove('hidden');
            }
        } else {
            chatComposerForm.classList.remove('is-disabled');
            if (chatMessageInput) chatMessageInput.disabled = false;
            if (chatSendBtn) chatSendBtn.disabled = false;
            if (chatImageBtn) chatImageBtn.disabled = false;
            if (chatEmojiToggle) chatEmojiToggle.disabled = false;
            if (chatBlockedBanner) chatBlockedBanner.classList.add('hidden');
        }
    }

    async function pollUpdates() {
        if (isPolling) return;
        isPolling = true;
        try {
            const params = new URLSearchParams();
            params.set('action', 'poll');
            if (activeConvId > 0) {
                params.set('conversation_id', String(activeConvId));
                params.set('after_id', String(lastMessageId));
            }
            if (inboxSearchInput && inboxSearchInput.value.trim() !== '') {
                params.set('search', inboxSearchInput.value.trim());
            }

            const resp = await fetch('messaging-action.php?' + params.toString(), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (!data || !data.ok) return;

            if (activeConvId > 0) {
                appendMessages(data.new_messages || []);
                updateReadTicks(data.read_message_ids || []);
                if (data.presence) {
                    if (chatPresenceText) {
                        chatPresenceText.textContent = data.presence.status_text || '';
                        chatPresenceText.classList.toggle('is-online', Boolean(data.presence.is_online));
                    }
                    if (chatHeaderDot) {
                        chatHeaderDot.classList.toggle('online', Boolean(data.presence.is_online));
                        chatHeaderDot.classList.toggle('hidden', !data.presence.is_online);
                    }
                }
                if (data.blocked_state) {
                    applyBlockedUi(data.blocked_state);
                }
            }

            renderInbox(data.conversations || []);
            updateNavbarBadge(data.unread_total || 0);
        } catch (err) {
            // Silent retry on next poll
        } finally {
            isPolling = false;
        }
    }

    function schedulePoll() {
        if (pollTimer) clearTimeout(pollTimer);
        const interval = document.hidden ? 15000 : 3500;
        pollTimer = setTimeout(async function () {
            await pollUpdates();
            schedulePoll();
        }, interval);
    }

    // Initial scroll to bottom on active conversation
    if (chatMessagesArea) {
        scrollToBottom(chatMessagesArea);
    }

    // Start polling
    schedulePoll();
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            pollUpdates();
        }
    });

    // Search inbox
    if (inboxSearchInput) {
        inboxSearchInput.addEventListener('input', function () {
            if (searchTimer) clearTimeout(searchTimer);
            searchTimer = setTimeout(pollUpdates, 280);
        });
    }

    // Image preview
    function clearSelectedImage() {
        if (chatImageInput) chatImageInput.value = '';
        if (chatImagePreviewBar) chatImagePreviewBar.classList.add('hidden');
        if (chatImagePreviewImg) chatImagePreviewImg.src = '';
        if (chatImagePreviewName) chatImagePreviewName.textContent = '';
    }

    if (chatImageBtn && chatImageInput) {
        chatImageBtn.addEventListener('click', function () {
            chatImageInput.click();
        });

        chatImageInput.addEventListener('change', function () {
            showError('');
            const file = chatImageInput.files && chatImageInput.files[0];
            if (!file) {
                clearSelectedImage();
                return;
            }
            const allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (!allowed.includes(file.type)) {
                clearSelectedImage();
                showError(i18n.err_image_type || 'Unsupported image format.');
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                clearSelectedImage();
                showError(i18n.err_image_size || 'Image exceeds 5 MB limit.');
                return;
            }
            const reader = new FileReader();
            reader.onload = function (ev) {
                if (chatImagePreviewImg) chatImagePreviewImg.src = ev.target.result;
                if (chatImagePreviewName) chatImagePreviewName.textContent = file.name;
                if (chatImagePreviewBar) chatImagePreviewBar.classList.remove('hidden');
            };
            reader.readAsDataURL(file);
        });
    }

    if (chatClearImageBtn) {
        chatClearImageBtn.addEventListener('click', clearSelectedImage);
    }

    // Emoji picker
    if (chatEmojiToggle && chatEmojiPicker) {
        chatEmojiToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            chatEmojiPicker.classList.toggle('hidden');
        });

        chatEmojiPicker.addEventListener('click', function (e) {
            const btn = e.target.closest('.emoji-pick-btn');
            if (!btn || !chatMessageInput) return;
            const em = btn.dataset.emoji || '';
            const start = chatMessageInput.selectionStart || chatMessageInput.value.length;
            const end = chatMessageInput.selectionEnd || chatMessageInput.value.length;
            chatMessageInput.value = chatMessageInput.value.slice(0, start) + em + chatMessageInput.value.slice(end);
            chatMessageInput.focus();
            chatMessageInput.selectionStart = chatMessageInput.selectionEnd = start + em.length;
        });

        document.addEventListener('click', function (e) {
            if (!chatEmojiPicker.classList.contains('hidden') && !e.target.closest('.chat-emoji-wrap')) {
                chatEmojiPicker.classList.add('hidden');
            }
        });
    }

    // Auto-resize textarea & Enter to send
    if (chatMessageInput) {
        chatMessageInput.addEventListener('input', function () {
            chatMessageInput.style.height = 'auto';
            chatMessageInput.style.height = Math.min(chatMessageInput.scrollHeight, 120) + 'px';
        });

        chatMessageInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (chatComposerForm) {
                    chatComposerForm.dispatchEvent(new Event('submit', { cancelable: true }));
                }
            }
        });
    }

    // Send message via AJAX
    if (chatComposerForm) {
        chatComposerForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (isSending || activeConvId <= 0) return;

            showError('');
            const text = chatMessageInput ? chatMessageInput.value.trim() : '';
            const file = chatImageInput && chatImageInput.files ? chatImageInput.files[0] : null;

            if (!text && !file) {
                return;
            }

            let messageType = 'text';
            if (file) {
                messageType = 'image';
            } else if (isEmojiOnlyText(text)) {
                messageType = 'emoji';
            }

            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('action', 'send_message');
            fd.append('conversation_id', String(activeConvId));
            fd.append('message_type', messageType);
            fd.append('message_content', text);
            if (file) {
                fd.append('image', file);
            }

            isSending = true;
            if (chatSendBtn) chatSendBtn.disabled = true;

            try {
                const resp = await fetch('messaging-action.php', {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                const data = await resp.json();
                if (!resp.ok || !data || !data.ok) {
                    showError((data && data.error) || i18n.err_generic || 'Failed to send message.');
                    return;
                }

                if (chatMessageInput) {
                    chatMessageInput.value = '';
                    chatMessageInput.style.height = 'auto';
                }
                clearSelectedImage();
                if (chatEmojiPicker) chatEmojiPicker.classList.add('hidden');

                appendMessages([data.message]);
                scrollToBottom(chatMessagesArea);
                updateNavbarBadge(data.unread_total || 0);
                pollUpdates();
            } catch (err) {
                showError(i18n.err_generic || 'Network error.');
            } finally {
                isSending = false;
                if (chatSendBtn && !chatComposerForm.classList.contains('is-disabled')) {
                    chatSendBtn.disabled = false;
                }
            }
        });
    }

    // Lightbox & Report delegation
    function openModal(modal) {
        if (modal) modal.classList.remove('hidden');
    }
    function closeModal(modal) {
        if (modal) modal.classList.add('hidden');
    }

    document.addEventListener('click', function (e) {
        const closeTrigger = e.target.closest('[data-close-msg-modal]');
        if (closeTrigger) {
            const targetId = closeTrigger.getAttribute('data-close-msg-modal');
            closeModal(document.getElementById(targetId));
            return;
        }

        const imgTrigger = e.target.closest('.chat-image-trigger');
        if (imgTrigger && lightboxModal && lightboxImg) {
            lightboxImg.src = imgTrigger.getAttribute('data-image-src') || '';
            openModal(lightboxModal);
            return;
        }

        const msgReportBtn = e.target.closest('.chat-msg-report-btn');
        if (msgReportBtn && reportModal) {
            if (reportConvId) reportConvId.value = String(activeConvId);
            if (reportMsgId) reportMsgId.value = msgReportBtn.getAttribute('data-message-id') || '';
            if (reportModalTitle) reportModalTitle.textContent = i18n.report_title_msg || 'Report Message';
            if (reportFeedback) {
                reportFeedback.className = 'form-feedback hidden';
                reportFeedback.textContent = '';
            }
            openModal(reportModal);
        }
    });

    if (chatReportConvBtn && reportModal) {
        chatReportConvBtn.addEventListener('click', function () {
            if (reportConvId) reportConvId.value = String(activeConvId);
            if (reportMsgId) reportMsgId.value = '';
            if (reportModalTitle) reportModalTitle.textContent = i18n.report_title_conv || 'Report Conversation';
            if (reportFeedback) {
                reportFeedback.className = 'form-feedback hidden';
                reportFeedback.textContent = '';
            }
            openModal(reportModal);
        });
    }

    if (reportForm) {
        reportForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('action', 'report');
            fd.append('conversation_id', reportConvId ? reportConvId.value : String(activeConvId));
            if (reportMsgId && reportMsgId.value) {
                fd.append('message_id', reportMsgId.value);
            }
            fd.append('reason', reportReason ? reportReason.value : 'other');
            fd.append('details', reportDetails ? reportDetails.value : '');

            try {
                const resp = await fetch('messaging-action.php', {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                const data = await resp.json();
                if (!resp.ok || !data || !data.ok) {
                    if (reportFeedback) {
                        reportFeedback.className = 'form-feedback error';
                        reportFeedback.textContent = (data && data.error) || i18n.err_generic || 'Error';
                    }
                    return;
                }
                if (reportFeedback) {
                    reportFeedback.className = 'form-feedback success';
                    reportFeedback.textContent = i18n.report_submitted || 'Report submitted.';
                }
                if (reportDetails) reportDetails.value = '';
                setTimeout(function () {
                    closeModal(reportModal);
                }, 1100);
            } catch (err) {
                if (reportFeedback) {
                    reportFeedback.className = 'form-feedback error';
                    reportFeedback.textContent = i18n.err_generic || 'Error';
                }
            }
        });
    }

    // Block / Unblock user
    if (chatBlockBtn) {
        chatBlockBtn.addEventListener('click', async function () {
            const targetId = chatBlockBtn.getAttribute('data-user-id');
            const isCurrentlyBlocked = chatBlockBtn.getAttribute('data-blocked') === '1';
            const confirmMsg = isCurrentlyBlocked ? (i18n.confirm_unblock || 'Unblock this user?') : (i18n.confirm_block || 'Block this user?');
            if (!window.confirm(confirmMsg)) return;

            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('action', isCurrentlyBlocked ? 'unblock_user' : 'block_user');
            fd.append('user_id', String(targetId));

            try {
                const resp = await fetch('messaging-action.php', {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                const data = await resp.json();
                if (resp.ok && data && data.ok) {
                    const nowBlocked = !isCurrentlyBlocked;
                    chatBlockBtn.setAttribute('data-blocked', nowBlocked ? '1' : '0');
                    const icon = chatBlockBtn.querySelector('i');
                    const span = chatBlockBtn.querySelector('span');
                    if (icon) icon.className = 'fa-solid ' + (nowBlocked ? 'fa-unlock' : 'fa-ban');
                    if (span) span.textContent = nowBlocked ? (i18n.unblock_btn || 'Unblock') : (i18n.block_btn || 'Block');
                    pollUpdates();
                }
            } catch (err) {
                showError(i18n.err_generic || 'Error');
            }
        });
    }

    // Delete conversation for current user
    if (chatDeleteConvBtn) {
        chatDeleteConvBtn.addEventListener('click', async function () {
            if (!window.confirm(i18n.confirm_delete || 'Delete this conversation from your inbox?')) return;

            const fd = new FormData();
            fd.append('csrf_token', csrfToken);
            fd.append('action', 'delete_conversation');
            fd.append('conversation_id', String(activeConvId));

            try {
                const resp = await fetch('messaging-action.php', {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                const data = await resp.json();
                if (resp.ok && data && data.ok) {
                    window.location.href = 'messages.php';
                }
            } catch (err) {
                showError(i18n.err_generic || 'Error');
            }
        });
    }
})();
