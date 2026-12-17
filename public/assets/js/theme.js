/**
 * Theme manager: light, dark and system modes persisted in localStorage.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'theme';
    var media = window.matchMedia('(prefers-color-scheme: dark)');

    function current() {
        try {
            return localStorage.getItem(STORAGE_KEY) || 'system';
        } catch (error) {
            return 'system';
        }
    }

    function apply(preference) {
        var dark = preference === 'dark' || (preference === 'system' && media.matches);
        document.documentElement.setAttribute('data-bs-theme', dark ? 'dark' : 'light');

        document.querySelectorAll('[data-theme-choice]').forEach(function (button) {
            var active = button.getAttribute('data-theme-choice') === preference;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    function select(preference) {
        try {
            localStorage.setItem(STORAGE_KEY, preference);
        } catch (error) {
            /* storage unavailable: the choice still applies for this page */
        }

        apply(preference);
    }

    apply(current());

    document.querySelectorAll('[data-theme-choice]').forEach(function (button) {
        button.addEventListener('click', function () {
            select(button.getAttribute('data-theme-choice'));
        });
    });

    media.addEventListener('change', function () {
        if (current() === 'system') {
            apply('system');
        }
    });

    window.App = window.App || {};
    window.App.theme = { apply: apply, select: select, current: current };
})();
