/**
 * Application shell behaviour.
 */
(function () {
    'use strict';

    var logoutButton = document.querySelector('[data-action="logout"]');

    if (!logoutButton) {
        return;
    }

    var errorBox = document.querySelector('[data-logout-error]');

    logoutButton.addEventListener('click', async function () {
        logoutButton.disabled = true;

        if (errorBox) {
            errorBox.classList.add('d-none');
        }

        try {
            var result = await window.App.api.post('/api/auth/logout');
            var target = result.data && result.data.redirect ? result.data.redirect : '/login';
            window.location.assign(target);
        } catch (error) {
            logoutButton.disabled = false;

            if (errorBox) {
                errorBox.textContent = error.message;
                errorBox.classList.remove('d-none');
            }
        }
    });
})();
