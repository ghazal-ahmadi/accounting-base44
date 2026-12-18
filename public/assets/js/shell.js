/**
 * Application shell behaviour: logout, mobile navigation and global search.
 */
(function () {
    'use strict';

    var ui = window.App && window.App.ui;

    document.addEventListener('click', async function (event) {
        var logoutButton = event.target.closest('[data-action="logout"]');

        if (!logoutButton) {
            return;
        }

        event.preventDefault();
        logoutButton.disabled = true;

        try {
            var result = await window.App.api.post('/api/auth/logout');
            window.location.assign(result.data && result.data.redirect ? result.data.redirect : '/login');
        } catch (error) {
            logoutButton.disabled = false;
            ui.toast(error.message, 'error');
        }
    });

    document.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-action="toggle-nav"]');

        if (!toggle) {
            return;
        }

        var sidebar = document.getElementById('app-sidebar');
        var open = sidebar.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    function initSearch() {
        var root = document.querySelector('[data-global-search]');
        var input = root && root.querySelector('[data-search-input]');
        var panel = root && root.querySelector('[data-search-panel]');

        if (!input || !panel) {
            return;
        }

        var run = ui.debounce(async function () {
            var query = input.value.trim();

            if (query.length < 2) {
                panel.classList.add('d-none');
                return;
            }

            try {
                var result = await window.App.api.get('/api/search?q=' + encodeURIComponent(query));
                var groups = (result.data && result.data.groups) || [];
                var html = '';

                groups.forEach(function (group) {
                    if (!group.items || group.items.length === 0) {
                        return;
                    }

                    html += '<h4>' + ui.esc(group.title) + '</h4>';

                    group.items.forEach(function (item) {
                        html += '<a href="' + ui.esc(item.url) + '">' + ui.esc(item.label) +
                            (item.hint ? '<span class="hint">' + ui.esc(item.hint) + '</span>' : '') + '</a>';
                    });
                });

                panel.innerHTML = html || '<div class="table-empty py-3">نتیجه‌ای یافت نشد.</div>';
                panel.classList.remove('d-none');
            } catch (error) {
                panel.innerHTML = '<div class="table-empty py-3">' + ui.esc(error.message) + '</div>';
                panel.classList.remove('d-none');
            }
        }, 320);

        input.addEventListener('input', run);

        document.addEventListener('click', function (event) {
            if (!root.contains(event.target)) {
                panel.classList.add('d-none');
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                panel.classList.add('d-none');
            }
        });
    }

    document.addEventListener('DOMContentLoaded', initSearch);
})();
