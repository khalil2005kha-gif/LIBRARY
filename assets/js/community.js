(function () {
    'use strict';

    const mainEl = document.querySelector('[data-csrf-token]');
    const csrfToken = mainEl ? mainEl.getAttribute('data-csrf-token') : '';
    const isLoggedIn = mainEl ? mainEl.getAttribute('data-logged-in') === '1' : false;

    const reactionMeta = {
        like: { emoji: '👍' },
        love: { emoji: '❤️' },
        haha: { emoji: '😂' },
        wow: { emoji: '😮' },
        sad: { emoji: '😢' },
        support: { emoji: '🤝' }
    };

    function showToast(message) {
        if (!message) return;
        const existing = document.querySelector('.community-toast');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.className = 'community-toast';
        toast.textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3200);
    }

    async function postAction(data) {
        const formData = new FormData();
        formData.append('csrf_token', csrfToken);
        Object.keys(data).forEach((k) => formData.append(k, data[k]));

        const res = await fetch('community-action.php', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        });
        return res.json();
    }

    // 1. Multi-image preview & removal on create/edit post
    const imagesInput = document.getElementById('postImagesInput');
    const previewGrid = document.getElementById('imagePreviewGrid');
    if (imagesInput && previewGrid) {
        let selectedFiles = [];

        function renderPreviews() {
            previewGrid.innerHTML = '';
            selectedFiles.forEach((file, idx) => {
                const item = document.createElement('div');
                item.className = 'image-preview-item';

                const img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.onload = () => URL.revokeObjectURL(img.src);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'preview-remove-btn';
                removeBtn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
                removeBtn.addEventListener('click', () => {
                    selectedFiles.splice(idx, 1);
                    syncFileInput();
                    renderPreviews();
                });

                item.appendChild(img);
                item.appendChild(removeBtn);
                previewGrid.appendChild(item);
            });
        }

        function syncFileInput() {
            const dt = new DataTransfer();
            selectedFiles.forEach((f) => dt.items.add(f));
            imagesInput.files = dt.files;
        }

        imagesInput.addEventListener('change', () => {
            const incoming = Array.from(imagesInput.files || []);
            incoming.forEach((file) => {
                if (selectedFiles.length < 6 && file.type.startsWith('image/')) {
                    selectedFiles.push(file);
                }
            });
            syncFileInput();
            renderPreviews();
        });
    }

    // 2. Delegated click handlers for reactions, save, share, report, comments
    document.addEventListener('click', async (e) => {
        // Reaction option click
        const reactBtn = e.target.closest('.js-react-btn');
        if (reactBtn) {
            e.preventDefault();
            if (!isLoggedIn) {
                window.location.href = 'login.php';
                return;
            }
            const postId = reactBtn.getAttribute('data-post-id');
            const reaction = reactBtn.getAttribute('data-reaction');
            const wrap = reactBtn.closest('.reaction-picker-wrap');
            if (wrap) wrap.classList.remove('open');

            try {
                const json = await postAction({
                    action: 'react',
                    post_id: postId,
                    reaction_type: reaction
                });
                if (!json.ok) {
                    showToast(json.error || 'Error');
                    return;
                }
                updatePostReactionUI(postId, json, reactBtn);
            } catch (err) {
                showToast('Network error');
            }
            return;
        }

        // Reaction trigger button (toggles default 'like' or opens popover on touch)
        const triggerBtn = e.target.closest('.js-reaction-trigger');
        if (triggerBtn) {
            e.preventDefault();
            if (!isLoggedIn) {
                window.location.href = 'login.php';
                return;
            }
            const postId = triggerBtn.getAttribute('data-post-id');
            const defReaction = triggerBtn.getAttribute('data-default-reaction') || 'like';
            try {
                const json = await postAction({
                    action: 'react',
                    post_id: postId,
                    reaction_type: defReaction
                });
                if (json.ok) {
                    updatePostReactionUI(postId, json);
                }
            } catch (err) {
                showToast('Network error');
            }
            return;
        }

        // Save / Unsave post
        const saveBtn = e.target.closest('.js-save-post-btn');
        if (saveBtn) {
            e.preventDefault();
            if (!isLoggedIn) {
                window.location.href = 'login.php';
                return;
            }
            const postId = saveBtn.getAttribute('data-post-id');
            try {
                const json = await postAction({ action: 'save', post_id: postId });
                if (!json.ok) {
                    showToast(json.error || 'Error');
                    return;
                }
                const icon = saveBtn.querySelector('i');
                if (json.is_saved) {
                    saveBtn.classList.add('saved');
                    if (icon) icon.className = 'fa-solid fa-bookmark';
                } else {
                    saveBtn.classList.remove('saved');
                    if (icon) icon.className = 'fa-regular fa-bookmark';
                }
            } catch (err) {
                showToast('Network error');
            }
            return;
        }

        // Share post
        const shareBtn = e.target.closest('.js-share-post-btn');
        if (shareBtn) {
            e.preventDefault();
            const relUrl = shareBtn.getAttribute('data-post-url') || '';
            const fullUrl = new URL(relUrl, window.location.href).href;
            const title = shareBtn.getAttribute('data-post-title') || document.title;

            if (navigator.share) {
                navigator.share({ title, url: fullUrl }).catch(() => {});
            } else if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(fullUrl).then(() => {
                    showToast('✓ ' + fullUrl);
                }).catch(() => {});
            }
            return;
        }

        // Toggle reply form
        const replyToggle = e.target.closest('.js-toggle-reply');
        if (replyToggle) {
            const cId = replyToggle.getAttribute('data-comment-id');
            const form = document.querySelector(`.js-reply-form[data-parent-id="${cId}"]`);
            if (form) form.hidden = !form.hidden;
            return;
        }

        const cancelReply = e.target.closest('.js-cancel-reply');
        if (cancelReply) {
            const form = cancelReply.closest('.js-reply-form');
            if (form) form.hidden = true;
            return;
        }

        // Toggle edit comment form
        const editToggle = e.target.closest('.js-toggle-edit-comment');
        if (editToggle) {
            const cId = editToggle.getAttribute('data-comment-id');
            const form = document.querySelector(`.js-edit-comment-form[data-comment-id="${cId}"]`);
            if (form) form.hidden = !form.hidden;
            return;
        }

        const cancelEdit = e.target.closest('.js-cancel-edit-comment');
        if (cancelEdit) {
            const form = cancelEdit.closest('.js-edit-comment-form');
            if (form) form.hidden = true;
            return;
        }

        // Report modal open/close
        const openReport = e.target.closest('.js-open-report-modal');
        if (openReport) {
            const modal = document.getElementById('reportPostModal');
            const postIdInput = document.getElementById('reportPostId');
            if (modal && postIdInput) {
                postIdInput.value = openReport.getAttribute('data-post-id') || '';
                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');
            }
            return;
        }

        if (e.target.closest('.js-close-report-modal')) {
            const modal = document.getElementById('reportPostModal');
            if (modal) {
                modal.hidden = true;
                modal.setAttribute('aria-hidden', 'true');
            }
        }
    });

    function updatePostReactionUI(postId, json) {
        const card = document.querySelector(`.community-post-card[data-post-id="${postId}"]`);
        if (!card) return;

        const summary = card.querySelector('.js-reactions-summary');
        if (summary) {
            const total = json.reactions_total || 0;
            if (total > 0) {
                let emojisHtml = '<span class="reaction-emojis">';
                let shown = 0;
                Object.keys(reactionMeta).forEach((key) => {
                    if (json.reaction_counts && json.reaction_counts[key] > 0 && shown < 3) {
                        emojisHtml += `<span class="reaction-emoji-pill">${reactionMeta[key].emoji}</span>`;
                        shown++;
                    }
                });
                emojisHtml += '</span>';
                summary.innerHTML = `${emojisHtml}<span class="reaction-count-text">${total}</span>`;
            } else {
                summary.innerHTML = '';
            }
        }

        const trigger = card.querySelector('.js-reaction-trigger');
        if (trigger) {
            if (json.user_reaction && reactionMeta[json.user_reaction]) {
                trigger.classList.add('active-reaction');
                const firstChild = trigger.firstElementChild;
                if (firstChild) {
                    const span = document.createElement('span');
                    span.className = 'btn-emoji';
                    span.textContent = reactionMeta[json.user_reaction].emoji;
                    firstChild.replaceWith(span);
                }
            } else {
                trigger.classList.remove('active-reaction');
                const firstChild = trigger.firstElementChild;
                if (firstChild) {
                    const icon = document.createElement('i');
                    icon.className = 'fa-regular fa-thumbs-up';
                    firstChild.replaceWith(icon);
                }
            }
        }

        card.querySelectorAll('.js-react-btn').forEach((btn) => {
            btn.classList.toggle('selected', btn.getAttribute('data-reaction') === json.user_reaction);
        });
    }

    // 3. Delete confirmations
    document.addEventListener('submit', (e) => {
        const form = e.target.closest('.js-delete-post-form, .js-delete-comment-form');
        if (form) {
            const msg = form.getAttribute('data-confirm') || 'Confirm delete?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        }
    });

    // 4. Follow / Unfollow AJAX on public profile
    const followForm = document.querySelector('.js-follow-form');
    if (followForm) {
        followForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const targetUserId = followForm.getAttribute('data-user-id');
            try {
                const json = await postAction({ action: 'follow', user_id: targetUserId });
                if (!json.ok) {
                    showToast(json.error || 'Error');
                    return;
                }
                const btn = followForm.querySelector('.js-follow-btn');
                const followersEl = document.getElementById('publicFollowersCount');
                if (followersEl && typeof json.followers_count === 'number') {
                    followersEl.textContent = String(json.followers_count);
                }
                if (btn) {
                    btn.classList.toggle('btn-outline', json.is_following);
                    btn.classList.toggle('btn-primary', !json.is_following);
                    const icon = btn.querySelector('i');
                    if (icon) {
                        icon.className = json.is_following ? 'fa-solid fa-user-check' : 'fa-solid fa-user-plus';
                    }
                    const labelSpan = btn.querySelector('span');
                    if (labelSpan) {
                        labelSpan.textContent = json.is_following ? 'Following' : 'Follow';
                    }
                }
            } catch (err) {
                followForm.submit();
            }
        });
    }

    // 5. Load More Posts on community.php
    const loadMoreBtn = document.getElementById('loadMorePostsBtn');
    const feedList = document.getElementById('communityFeedList');
    if (loadMoreBtn && feedList) {
        loadMoreBtn.addEventListener('click', async () => {
            const sort = loadMoreBtn.getAttribute('data-sort') || 'latest';
            const nextPage = loadMoreBtn.getAttribute('data-next-page') || '2';
            loadMoreBtn.disabled = true;

            try {
                const res = await fetch(`community.php?sort=${encodeURIComponent(sort)}&page=${encodeURIComponent(nextPage)}&ajax=1`);
                const json = await res.json();
                if (json.ok && json.html) {
                    feedList.insertAdjacentHTML('beforeend', json.html);
                    if (json.has_more) {
                        loadMoreBtn.setAttribute('data-next-page', String(Number(nextPage) + 1));
                        loadMoreBtn.disabled = false;
                    } else {
                        loadMoreBtn.closest('.community-load-more-wrap').remove();
                    }
                }
            } catch (err) {
                loadMoreBtn.disabled = false;
            }
        });
    }
})();
