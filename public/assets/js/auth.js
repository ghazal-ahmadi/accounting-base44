/**
 * Login and registration form handling (AJAX, no page refresh on error).
 */
(function () {
    'use strict';

    function setBusy(form, busy) {
        var button = form.querySelector('[data-submit]');

        if (!button) {
            return;
        }

        button.disabled = busy;

        if (busy) {
            button.dataset.label = button.textContent;
            button.textContent = 'در حال ارسال…';
        } else if (button.dataset.label) {
            button.textContent = button.dataset.label;
        }
    }

    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (field) {
            field.classList.remove('is-invalid');
        });

        form.querySelectorAll('[data-error-for]').forEach(function (feedback) {
            feedback.textContent = '';
        });

        var alert = form.querySelector('.alert');

        if (alert) {
            alert.textContent = '';
            alert.classList.add('d-none');
        }
    }

    function showErrors(form, error) {
        var alert = form.querySelector('.alert');

        if (alert) {
            alert.textContent = error.message;
            alert.classList.remove('d-none');
        }

        Object.keys(error.errors || {}).forEach(function (field) {
            var input = form.querySelector('[name="' + field + '"]');
            var feedback = form.querySelector('[data-error-for="' + field + '"]');

            if (input) {
                input.classList.add('is-invalid');
            }

            if (feedback) {
                feedback.textContent = error.errors[field];
            }
        });
    }

    function bind(formId, endpoint) {
        var form = document.getElementById(formId);

        if (!form) {
            return;
        }

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            clearErrors(form);

            var payload = {};
            new FormData(form).forEach(function (value, key) {
                payload[key] = value;
            });

            setBusy(form, true);

            try {
                var result = await window.App.api.post(endpoint, payload);
                var target = result.data && result.data.redirect ? result.data.redirect : '/app';
                window.location.assign(target);
            } catch (error) {
                showErrors(form, error);
                setBusy(form, false);
            }
        });
    }

    bind('login-form', '/api/auth/login');
    bind('register-form', '/api/auth/register');
})();
