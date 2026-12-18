/**
 * Reusable API client.
 *
 * Every AJAX call goes through here so CSRF headers, JSON envelopes and
 * error handling stay consistent across modules.
 */
(function () {
    'use strict';

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    async function request(method, url, body) {
        var headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken()
        };
        var options = { method: method, headers: headers, credentials: 'same-origin' };

        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }

        var response = await fetch(url, options);
        var payload = null;

        try {
            payload = await response.json();
        } catch (error) {
            payload = null;
        }

        if (!payload) {
            var invalid = new Error('پاسخ سرور قابل خواندن نبود.');
            invalid.errors = {};
            invalid.status = response.status;
            throw invalid;
        }

        if (!response.ok || payload.success === false) {
            var failure = new Error(payload.message || 'درخواست انجام نشد.');
            failure.errors = payload.errors || {};
            failure.status = response.status;
            throw failure;
        }

        return payload;
    }

    window.App = window.App || {};
    window.App.api = {
        get: function (url) {
            return request('GET', url);
        },
        post: function (url, body) {
            return request('POST', url, body || {});
        },
        put: function (url, body) {
            return request('PUT', url, body || {});
        },
        del: function (url) {
            return request('DELETE', url);
        }
    };
})();
