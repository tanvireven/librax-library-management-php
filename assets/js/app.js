// ============================================================================
// LibraX — Core UI Interactions, Dark Mode, Confirm Modals & Live AJAX Search
// ============================================================================

document.addEventListener('DOMContentLoaded', function () {
    // 1. Sidebar Collapse (Desktop) & Drawer Toggle (Mobile)
    const sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');

    if (window.innerWidth >= 992 && localStorage.getItem('librax_sidebar_collapsed') === '1') {
        document.body.classList.add('sidebar-collapsed');
    }

    if (sidebarToggleBtn) {
        sidebarToggleBtn.addEventListener('click', function () {
            if (window.innerWidth < 992) {
                document.body.classList.toggle('sidebar-mobile-open');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
                const collapsed = document.body.classList.contains('sidebar-collapsed');
                localStorage.setItem('librax_sidebar_collapsed', collapsed ? '1' : '0');
            }
        });
    }

    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener('click', function () {
            document.body.classList.remove('sidebar-mobile-open');
        });
    }

    // 2. Dark Mode Toggle with Persistence
    const themeToggleBtn = document.getElementById('themeToggleBtn');
    const themeIcon = document.getElementById('themeToggleIcon');

    function syncThemeIcon() {
        if (!themeIcon) return;
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        themeIcon.className = isDark ? 'bi bi-sun-fill' : 'bi bi-moon-stars';
    }
    syncThemeIcon();

    if (themeToggleBtn) {
        themeToggleBtn.addEventListener('click', function () {
            const current = document.documentElement.getAttribute('data-theme');
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('librax_theme', next);
            syncThemeIcon();
            window.dispatchEvent(new CustomEvent('librax:themechange', { detail: { theme: next } }));
        });
    }

    // 3. Initialize Bootstrap Toasts (Flash Notifications)
    document.querySelectorAll('.toast.lx-auto-toast').forEach(function (toastEl) {
        const toast = new bootstrap.Toast(toastEl, { delay: 4500 });
        toast.show();
    });

    // 4. Modern Confirmation Dialog for Destructive Actions (replaces window.confirm)
    const confirmModalEl = document.getElementById('lxConfirmModal');
    const confirmMessageEl = document.getElementById('lxConfirmMessage');
    const confirmProceedBtn = document.getElementById('lxConfirmProceedBtn');
    let pendingForm = null;

    if (confirmModalEl && confirmMessageEl && confirmProceedBtn) {
        const confirmModal = new bootstrap.Modal(confirmModalEl);

        document.addEventListener('submit', function (event) {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) return;

            const message = form.getAttribute('data-confirm');
            if (!message || form.dataset.confirmed === '1') {
                return;
            }

            event.preventDefault();
            pendingForm = form;
            confirmMessageEl.textContent = message;
            confirmModal.show();
        });

        confirmProceedBtn.addEventListener('click', function () {
            if (!pendingForm) return;
            pendingForm.dataset.confirmed = '1';
            confirmModal.hide();
            pendingForm.submit();
            pendingForm = null;
        });
    }

    // 5. Loading Spinner on Forms with [data-loading]
    document.querySelectorAll('form[data-loading]').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (!form.checkValidity()) return;
            if (form.getAttribute('data-confirm') && form.dataset.confirmed !== '1') return;

            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.disabled) {
                const loadingText = submitBtn.getAttribute('data-loading-text') || 'Processing...';
                submitBtn.disabled = true;
                submitBtn.innerHTML =
                    '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>' +
                    loadingText;
            }
        });
    });

    // 6. Live Global AJAX Search Suggestions in Top Navbar
    const searchInput = document.getElementById('globalSearchInput');
    const searchDropdown = document.getElementById('globalSearchDropdown');

    if (searchInput && searchDropdown) {
        const endpoint = searchInput.getAttribute('data-endpoint');
        let debounceTimer = null;
        let abortController = null;
        let activeIndex = -1;

        function hideDropdown() {
            searchDropdown.classList.add('d-none');
            searchDropdown.innerHTML = '';
            activeIndex = -1;
        }

        function highlightActive(items) {
            items.forEach(function (el, idx) {
                el.classList.toggle('active', idx === activeIndex);
            });
        }

        function renderResults(query, items) {
            searchDropdown.innerHTML = '';
            activeIndex = -1;

            if (!items || items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'p-3 text-center small text-muted';
                empty.textContent = 'No records matched "' + query + '"';
                searchDropdown.appendChild(empty);
                searchDropdown.classList.remove('d-none');
                return;
            }

            items.forEach(function (item) {
                const link = document.createElement('a');
                link.href = item.url;
                link.className = 'lx-search-item';

                const left = document.createElement('div');
                left.className = 'min-w-0';

                const title = document.createElement('div');
                title.className = 'fw-semibold small text-truncate';
                title.textContent = item.title;

                const subtitle = document.createElement('div');
                subtitle.className = 'text-muted text-truncate';
                subtitle.style.fontSize = '0.75rem';
                subtitle.textContent = item.subtitle;

                left.appendChild(title);
                left.appendChild(subtitle);

                const badge = document.createElement('span');
                badge.className = 'badge rounded-pill ' + (item.badge_class || 'badge-soft-indigo');
                badge.textContent = item.type_label;

                link.appendChild(left);
                link.appendChild(badge);
                searchDropdown.appendChild(link);
            });

            searchDropdown.classList.remove('d-none');
        }

        async function runSearch(query) {
            if (abortController) {
                abortController.abort();
            }
            abortController = new AbortController();

            try {
                const res = await fetch(endpoint + '?q=' + encodeURIComponent(query), {
                    signal: abortController.signal,
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) {
                    hideDropdown();
                    return;
                }
                const data = await res.json();
                renderResults(data.query || query, data.results || []);
            } catch (err) {
                if (err.name !== 'AbortError') {
                    hideDropdown();
                }
            }
        }

        searchInput.addEventListener('input', function () {
            const q = searchInput.value.trim();
            clearTimeout(debounceTimer);
            if (q.length < 2) {
                hideDropdown();
                return;
            }
            debounceTimer = setTimeout(function () {
                runSearch(q);
            }, 240);
        });

        searchInput.addEventListener('keydown', function (event) {
            if (searchDropdown.classList.contains('d-none')) return;
            const items = searchDropdown.querySelectorAll('.lx-search-item');
            if (!items.length) return;

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                activeIndex = (activeIndex + 1) % items.length;
                highlightActive(items);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                activeIndex = (activeIndex - 1 + items.length) % items.length;
                highlightActive(items);
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                window.location.href = items[activeIndex].href;
            } else if (event.key === 'Escape') {
                hideDropdown();
            }
        });

        document.addEventListener('click', function (event) {
            if (!searchInput.closest('.lx-search-wrap').contains(event.target)) {
                hideDropdown();
            }
        });
    }
});