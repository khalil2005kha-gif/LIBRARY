/**
 * KHALIL LIBRARY - Public Frontend JavaScript
 */

document.addEventListener('DOMContentLoaded', () => {
    const menuBtn = document.getElementById('mobileMenuBtn');
    const navMenu = document.getElementById('navbarMenu');

    if (menuBtn && navMenu) {
        menuBtn.addEventListener('click', () => {
            const isOpen = navMenu.classList.toggle('is-open');
            menuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    // Books Categories Dropdown (desktop & mobile)
    const booksDropdown = document.getElementById('booksDropdown');
    if (booksDropdown) {
        const toggle = booksDropdown.querySelector('.nav-dropdown-toggle');
        if (toggle) {
            toggle.addEventListener('click', (event) => {
                event.stopPropagation();
                const isOpen = booksDropdown.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        }

        document.addEventListener('click', (event) => {
            if (!booksDropdown.contains(event.target)) {
                booksDropdown.classList.remove('is-open');
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // Password visibility toggles
    document.querySelectorAll('.js-toggle-password').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-target');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-eye', !isPassword);
                icon.classList.toggle('fa-eye-slash', isPassword);
            }
        });
    });

    // Apply dynamic widths for category progress bars without inline CSS
    document.querySelectorAll('.cat-dist-fill[data-width]').forEach((bar) => {
        const pct = parseFloat(bar.getAttribute('data-width') || '0');
        bar.style.width = `${Math.max(0, Math.min(100, pct))}%`;
    });

    // Inline comment edit toggles
    document.querySelectorAll('.js-edit-comment-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-comment-id');
            const body = id ? document.getElementById(`commentBody-${id}`) : null;
            const form = id ? document.getElementById(`commentEditForm-${id}`) : null;
            if (!body || !form) return;
            body.hidden = true;
            form.hidden = false;
        });
    });

    document.querySelectorAll('.js-cancel-comment-edit').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-comment-id');
            const body = id ? document.getElementById(`commentBody-${id}`) : null;
            const form = id ? document.getElementById(`commentEditForm-${id}`) : null;
            if (!body || !form) return;
            form.hidden = true;
            body.hidden = false;
        });
    });

    document.querySelectorAll('.js-delete-comment-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const msg = form.getAttribute('data-confirm') || 'Are you sure?';
            if (!window.confirm(msg)) {
                event.preventDefault();
            }
        });
    });

    // Toast notification helper for dynamic book list actions
    let toastTimer = null;
    function showLibraryToast(message, type = 'success') {
        if (!message) return;
        let toast = document.getElementById('libraryToast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'libraryToast';
            toast.className = 'library-toast';
            toast.setAttribute('role', 'status');
            toast.setAttribute('aria-live', 'polite');
            document.body.appendChild(toast);
        }

        const iconClass = type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check';
        toast.className = `library-toast is-${type}`;
        toast.innerHTML = `<i class="fa-solid ${iconClass}" aria-hidden="true"></i><span></span>`;
        toast.querySelector('span').textContent = message;

        requestAnimationFrame(() => {
            toast.classList.add('is-visible');
        });

        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toast.classList.remove('is-visible');
        }, 3200);
    }

    // Dynamic Favorites & Reading List toggles (delegated so AJAX-loaded cards also work)
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('.js-book-list-form');
        if (!form) return;

        event.preventDefault();

        const btn = form.querySelector('button[type="submit"]');
        if (!btn || btn.disabled) return;
        btn.disabled = true;

        try {
            const response = await fetch(form.getAttribute('action') || 'book-list-action.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: new FormData(form),
            });

            const data = await response.json();

            if (response.status === 401 && data.auth_required && data.login_url) {
                window.location.href = data.login_url;
                return;
            }

            if (!data.ok) {
                showLibraryToast(data.message || 'Error', 'error');
                return;
            }

            const selector = `button[data-book-id="${data.book_id}"][data-list-type="${data.list_type}"]`;
            document.querySelectorAll(selector).forEach((targetBtn) => {
                const isSaved = Boolean(data.saved);
                targetBtn.classList.toggle('is-active', isSaved);
                targetBtn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');

                const nextLabel = isSaved
                    ? (targetBtn.getAttribute('data-label-remove') || '')
                    : (targetBtn.getAttribute('data-label-add') || '');
                if (nextLabel) {
                    if (targetBtn.hasAttribute('title')) {
                        targetBtn.setAttribute('title', nextLabel);
                    }
                    if (targetBtn.hasAttribute('aria-label')) {
                        targetBtn.setAttribute('aria-label', nextLabel);
                    }
                    const labelSpan = targetBtn.querySelector('span');
                    if (labelSpan) {
                        labelSpan.textContent = nextLabel;
                    }
                }

                const icon = targetBtn.querySelector('i');
                if (icon) {
                    icon.classList.toggle('fa-solid', isSaved);
                    icon.classList.toggle('fa-regular', !isSaved);
                }

                targetBtn.classList.remove('is-pop');
                void targetBtn.offsetWidth;
                targetBtn.classList.add('is-pop');
            });

            showLibraryToast(data.message, 'success');
        } catch (err) {
            form.submit();
        } finally {
            btn.disabled = false;
        }
    });

    // Advanced Books Catalog: AJAX filtering, sorting, search & pagination
    const booksFilterForm = document.getElementById('booksFilterForm');
    const booksResultsContent = document.getElementById('booksResultsContent');
    const booksLoadingOverlay = document.getElementById('booksLoadingOverlay');
    const booksSearchInput = document.getElementById('booksSearchInput');
    const clearBooksFiltersBtn = document.getElementById('clearBooksFiltersBtn');

    if (booksFilterForm && booksResultsContent) {
        let booksAbortController = null;
        let searchDebounceTimer = null;

        function buildBooksParams(page = 1) {
            const params = new URLSearchParams();
            const q = (booksSearchInput ? booksSearchInput.value : '').trim();
            const cat = booksFilterForm.querySelector('[name="category_id"]')?.value || '';
            const author = booksFilterForm.querySelector('[name="author"]')?.value || '';
            const rating = booksFilterForm.querySelector('[name="min_rating"]')?.value || '0';
            const avail = booksFilterForm.querySelector('[name="availability"]')?.value || 'all';
            const sort = booksFilterForm.querySelector('[name="sort"]')?.value || 'default';

            if (q !== '') params.set('q', q);
            if (cat !== '') params.set('category_id', cat);
            if (author !== '') params.set('author', author);
            if (rating !== '' && rating !== '0') params.set('min_rating', rating);
            if (avail !== '' && avail !== 'all') params.set('availability', avail);
            if (sort !== '' && sort !== 'default') params.set('sort', sort);
            if (page > 1) params.set('page', String(page));

            return params;
        }

        function syncClearButtonVisibility() {
            if (!clearBooksFiltersBtn) return;
            const params = buildBooksParams(1);
            const hasActive = Array.from(params.keys()).length > 0;
            clearBooksFiltersBtn.classList.toggle('is-hidden', !hasActive);
        }

        async function fetchBooksResults(targetUrl, pushHistory = true) {
            if (booksAbortController) {
                booksAbortController.abort();
            }
            booksAbortController = new AbortController();

            if (booksLoadingOverlay) {
                booksLoadingOverlay.hidden = false;
            }
            booksResultsContent.classList.add('is-loading');

            const fetchUrl = new URL(targetUrl, window.location.href);
            fetchUrl.searchParams.set('ajax', '1');

            try {
                const response = await fetch(fetchUrl.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    signal: booksAbortController.signal,
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const data = await response.json();
                if (!data.ok || typeof data.html !== 'string') {
                    throw new Error('Invalid response');
                }

                booksResultsContent.innerHTML = data.html;
                syncClearButtonVisibility();

                if (pushHistory) {
                    const cleanUrl = data.url || 'books.php';
                    window.history.pushState({ booksUrl: cleanUrl }, '', cleanUrl);
                }
            } catch (err) {
                if (err.name === 'AbortError') return;
                window.location.href = targetUrl;
            } finally {
                if (booksLoadingOverlay) {
                    booksLoadingOverlay.hidden = true;
                }
                booksResultsContent.classList.remove('is-loading');
            }
        }

        function applyFiltersFromForm(page = 1) {
            const params = buildBooksParams(page);
            const qs = params.toString();
            const targetUrl = qs ? `books.php?${qs}` : 'books.php';
            fetchBooksResults(targetUrl, true);
        }

        booksFilterForm.addEventListener('submit', (event) => {
            event.preventDefault();
            if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
            applyFiltersFromForm(1);
        });

        booksFilterForm.querySelectorAll('.js-books-auto-filter').forEach((selectEl) => {
            selectEl.addEventListener('change', () => {
                applyFiltersFromForm(1);
            });
        });

        if (booksSearchInput) {
            booksSearchInput.addEventListener('input', () => {
                syncClearButtonVisibility();
                if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
                searchDebounceTimer = setTimeout(() => {
                    applyFiltersFromForm(1);
                }, 350);
            });
        }

        document.addEventListener('click', (event) => {
            const pageLink = event.target.closest('.js-books-page-link');
            if (pageLink && booksResultsContent.contains(pageLink)) {
                event.preventDefault();
                if (pageLink.classList.contains('disabled') || pageLink.classList.contains('active')) {
                    return;
                }
                const page = parseInt(pageLink.getAttribute('data-page') || '1', 10);
                applyFiltersFromForm(Number.isNaN(page) ? 1 : page);
                booksFilterForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                return;
            }

            const clearBtn = event.target.closest('.js-clear-books-filters');
            if (clearBtn) {
                event.preventDefault();
                if (booksSearchInput) booksSearchInput.value = '';
                const catEl = booksFilterForm.querySelector('[name="category_id"]');
                const authEl = booksFilterForm.querySelector('[name="author"]');
                const rateEl = booksFilterForm.querySelector('[name="min_rating"]');
                const availEl = booksFilterForm.querySelector('[name="availability"]');
                const sortEl = booksFilterForm.querySelector('[name="sort"]');
                if (catEl) catEl.value = '';
                if (authEl) authEl.value = '';
                if (rateEl) rateEl.value = '0';
                if (availEl) availEl.value = 'all';
                if (sortEl) sortEl.value = 'default';
                fetchBooksResults('books.php', true);
            }
        });

        window.addEventListener('popstate', () => {
            const params = new URLSearchParams(window.location.search);
            if (booksSearchInput) booksSearchInput.value = params.get('q') || '';
            const catEl = booksFilterForm.querySelector('[name="category_id"]');
            const authEl = booksFilterForm.querySelector('[name="author"]');
            const rateEl = booksFilterForm.querySelector('[name="min_rating"]');
            const availEl = booksFilterForm.querySelector('[name="availability"]');
            const sortEl = booksFilterForm.querySelector('[name="sort"]');
            if (catEl) catEl.value = params.get('category_id') || '';
            if (authEl) authEl.value = params.get('author') || '';
            if (rateEl) rateEl.value = params.get('min_rating') || '0';
            if (availEl) availEl.value = params.get('availability') || 'all';
            if (sortEl) sortEl.value = params.get('sort') || 'default';

            const qs = params.toString();
            fetchBooksResults(qs ? `books.php?${qs}` : 'books.php', false);
        });
    }

    // Profile Favorites & Reading List tabs
    const profileListTabs = document.querySelectorAll('.js-profile-list-tab');
    const profileListPanels = document.querySelectorAll('.js-profile-list-panel');
    if (profileListTabs.length > 0 && profileListPanels.length > 0) {
        profileListTabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                const targetKey = tab.getAttribute('data-tab-target');
                if (!targetKey) return;

                profileListTabs.forEach((t) => {
                    const active = t.getAttribute('data-tab-target') === targetKey;
                    t.classList.toggle('is-active', active);
                    t.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                profileListPanels.forEach((panel) => {
                    const active = panel.id === `panel-${targetKey}`;
                    panel.classList.toggle('is-active', active);
                    panel.hidden = !active;
                });
            });
        });
    }

    // Liquid Navigation Pill in Header
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const navLinksContainer = document.querySelector('#navbarMenu .nav-links');
    if (navLinksContainer && !prefersReducedMotion) {
        const navItems = Array.from(navLinksContainer.querySelectorAll(':scope > li > .nav-item'));
        if (navItems.length > 0) {
            const pill = document.createElement('span');
            pill.className = 'liquid-nav-pill';
            pill.setAttribute('aria-hidden', 'true');
            navLinksContainer.prepend(pill);
            navLinksContainer.classList.add('is-liquid-ready');

            const getActiveItem = () => navItems.find((el) => el.classList.contains('active')) || null;

            function movePillTo(targetEl) {
                if (!targetEl || window.innerWidth <= 960) {
                    pill.classList.remove('is-visible');
                    return;
                }
                const parentRect = navLinksContainer.getBoundingClientRect();
                const rect = targetEl.getBoundingClientRect();
                const offsetX = rect.left - parentRect.left;

                pill.classList.add('is-stretching');
                pill.style.width = `${rect.width}px`;
                pill.style.height = `${rect.height}px`;
                pill.style.transform = `translate3d(${offsetX}px, -50%, 0)`;
                pill.classList.add('is-visible');

                clearTimeout(pill._stretchTimer);
                pill._stretchTimer = setTimeout(() => {
                    pill.classList.remove('is-stretching');
                }, 260);
            }

            const initialActive = getActiveItem();
            if (initialActive) {
                requestAnimationFrame(() => movePillTo(initialActive));
            }

            navItems.forEach((item) => {
                item.addEventListener('mouseenter', () => movePillTo(item));
                item.addEventListener('focus', () => movePillTo(item));
            });

            navLinksContainer.addEventListener('mouseleave', () => {
                const active = getActiveItem();
                if (active) {
                    movePillTo(active);
                } else {
                    pill.classList.remove('is-visible');
                }
            });

            window.addEventListener('resize', () => {
                const active = getActiveItem();
                movePillTo(active);
            });

            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(() => movePillTo(getActiveItem()));
            }
        }
    }

    // Liquid SVG Wave Page Transitions
    const liquidOverlay = document.getElementById('liquidPageTransition');
    if (liquidOverlay && !prefersReducedMotion) {
        const revealPage = () => {
            try {
                sessionStorage.removeItem('khalil_liquid_nav');
            } catch (e) {}

            if (liquidOverlay.classList.contains('is-entering')) {
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        liquidOverlay.classList.add('is-revealed');
                        setTimeout(() => {
                            liquidOverlay.classList.remove('is-entering', 'is-revealed', 'is-leaving');
                        }, 440);
                    });
                });
            } else {
                liquidOverlay.classList.remove('is-leaving');
            }
        };

        revealPage();

        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                liquidOverlay.classList.remove('is-entering', 'is-revealed', 'is-leaving');
            }
        });

        let isNavigating = false;
        document.addEventListener('click', (event) => {
            if (isNavigating || event.defaultPrevented) return;
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

            const link = event.target.closest('a[href]');
            if (!link) return;
            if (link.classList.contains('no-liquid') || link.hasAttribute('download')) return;

            const targetAttr = (link.getAttribute('target') || '').trim().toLowerCase();
            if (targetAttr && targetAttr !== '_self') return;

            const rawHref = (link.getAttribute('href') || '').trim();
            if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) {
                return;
            }

            let destUrl;
            try {
                destUrl = new URL(link.href, window.location.href);
            } catch (e) {
                return;
            }

            if (destUrl.origin !== window.location.origin) return;
            if (destUrl.pathname === window.location.pathname && destUrl.search === window.location.search && destUrl.hash) {
                return;
            }

            event.preventDefault();
            isNavigating = true;

            try {
                sessionStorage.setItem('khalil_liquid_nav', '1');
            } catch (e) {}

            liquidOverlay.classList.remove('is-entering', 'is-revealed');
            liquidOverlay.classList.add('is-leaving');

            setTimeout(() => {
                window.location.href = destUrl.href;
            }, 310);
        });
    }
});
