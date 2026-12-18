/**
 * Shared UI helpers: numbers, toasts, confirmations, modals, tables and
 * pagination. Every page module builds on this file.
 */
(function () {
    'use strict';

    var App = (window.App = window.App || {});
    var PERSIAN = '۰۱۲۳۴۵۶۷۸۹';
    var ARABIC = '٠١٢٣٤٥٦٧٨٩';

    function latin(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/[۰-۹]/g, function (digit) { return String(PERSIAN.indexOf(digit)); })
            .replace(/[٠-٩]/g, function (digit) { return String(ARABIC.indexOf(digit)); })
            .replace(/[٬،,\s]/g, '');
    }

    function digits(value) {
        return String(value === null || value === undefined ? '' : value).replace(/\d/g, function (digit) {
            return PERSIAN[Number(digit)];
        });
    }

    function num(value) {
        var parsed = parseFloat(latin(value));
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function money(value) {
        var amount = num(value);
        var negative = amount < 0;
        var whole = Math.round(Math.abs(amount) * 100) / 100;
        var parts = whole.toFixed(2).split('.');
        var grouped = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
        var text = parts[1] === '00' ? grouped : grouped + '.' + parts[1];
        return digits((negative ? '−' : '') + text);
    }

    function quantity(value) {
        var amount = num(value);
        var text = Number.isInteger(amount) ? String(amount) : amount.toFixed(2);
        return digits(text.replace(/\B(?=(\d{3})+(?!\d))/g, '٬'));
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toastStack() {
        var stack = document.querySelector('.toast-stack');

        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'toast-stack';
            stack.setAttribute('role', 'status');
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }

        return stack;
    }

    function toast(message, type) {
        if (!message) {
            return;
        }

        var element = document.createElement('div');
        element.className = 'app-toast is-' + (type || 'success');
        element.textContent = message;
        toastStack().appendChild(element);

        setTimeout(function () {
            element.style.opacity = '0';
            element.style.transition = 'opacity .2s ease';
            setTimeout(function () { element.remove(); }, 220);
        }, 4200);
    }

    function modalElement(id) {
        return document.getElementById(id);
    }

    function openModal(id) {
        var element = modalElement(id);

        if (!element || !window.bootstrap) {
            return null;
        }

        var instance = window.bootstrap.Modal.getOrCreateInstance(element);
        instance.show();

        return instance;
    }

    function closeModal(id) {
        var element = modalElement(id);

        if (element && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(element).hide();
        }
    }

    var confirmModal = null;

    function confirmDialog(options) {
        var settings = Object.assign({
            title: 'تأیید عملیات',
            text: 'آیا از انجام این عملیات مطمئن هستید؟',
            confirmText: 'تأیید',
            cancelText: 'انصراف',
            variant: 'primary'
        }, options || {});

        return new Promise(function (resolve) {
            if (!confirmModal) {
                confirmModal = document.createElement('div');
                confirmModal.className = 'modal fade';
                confirmModal.id = 'app-confirm';
                confirmModal.innerHTML =
                    '<div class="modal-dialog modal-dialog-centered modal-sm">' +
                    '<div class="modal-content">' +
                    '<div class="modal-header"><h5 class="modal-title" data-confirm-title></h5>' +
                    '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button></div>' +
                    '<div class="modal-body"><p class="mb-0" data-confirm-text></p></div>' +
                    '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal" data-confirm-cancel></button>' +
                    '<button type="button" class="btn btn-sm" data-confirm-ok></button>' +
                    '</div></div></div>';
                document.body.appendChild(confirmModal);
            }

            confirmModal.querySelector('[data-confirm-title]').textContent = settings.title;
            confirmModal.querySelector('[data-confirm-text]').textContent = settings.text;
            confirmModal.querySelector('[data-confirm-cancel]').textContent = settings.cancelText;

            var ok = confirmModal.querySelector('[data-confirm-ok]');
            ok.textContent = settings.confirmText;
            ok.className = 'btn btn-sm btn-' + settings.variant;

            var instance = window.bootstrap.Modal.getOrCreateInstance(confirmModal);
            var settled = false;

            function finish(value) {
                if (settled) {
                    return;
                }

                settled = true;
                ok.removeEventListener('click', onOk);
                confirmModal.removeEventListener('hidden.bs.modal', onHidden);
                instance.hide();
                resolve(value);
            }

            function onOk() { finish(true); }
            function onHidden() { finish(false); }

            ok.addEventListener('click', onOk);
            confirmModal.addEventListener('hidden.bs.modal', onHidden);
            instance.show();
        });
    }

    function formData(form) {
        var data = {};
        var elements = form.querySelectorAll('[name]');

        elements.forEach(function (field) {
            if (field.type === 'checkbox') {
                data[field.name] = field.checked ? 1 : 0;
                return;
            }

            if (field.type === 'radio') {
                if (field.checked) {
                    data[field.name] = field.value;
                }
                return;
            }

            data[field.name] = field.value;
        });

        return data;
    }

    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (field) { field.classList.remove('is-invalid'); });
        form.querySelectorAll('[data-error-for]').forEach(function (element) { element.textContent = ''; });
    }

    function setErrors(form, errors) {
        clearErrors(form);

        Object.keys(errors || {}).forEach(function (field) {
            var input = form.querySelector('[name="' + field + '"]');
            var hint = form.querySelector('[data-error-for="' + field + '"]');

            if (input) {
                input.classList.add('is-invalid');
            }

            if (hint) {
                hint.textContent = errors[field];
            }
        });
    }

    function busy(button, isBusy) {
        if (!button) {
            return;
        }

        if (isBusy) {
            button.dataset.originalText = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
        } else {
            button.disabled = false;
            button.innerHTML = button.dataset.originalText || button.innerHTML;
        }
    }

    function debounce(fn, wait) {
        var timer = null;

        return function () {
            var args = arguments;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(null, args); }, wait || 280);
        };
    }

    function emptyRow(colspan, title, text) {
        return '<tr><td colspan="' + colspan + '"><div class="table-empty"><strong>' +
            esc(title || 'موردی یافت نشد') + '</strong>' + esc(text || 'با تغییر فیلترها دوباره تلاش کنید.') +
            '</div></td></tr>';
    }

    function badge(label, tone) {
        return '<span class="badge-soft is-' + esc(tone || 'info') + '">' + esc(label) + '</span>';
    }

    function pagination(container, meta, onPage) {
        if (!container) {
            return;
        }

        if (!meta || meta.pages <= 1) {
            container.innerHTML = meta && meta.total
                ? '<span class="text-secondary small">' + digits(meta.total) + ' مورد</span>'
                : '';
            return;
        }

        var html = '<nav aria-label="صفحه‌بندی"><ul class="pagination pagination-sm mb-0">';
        html += '<li class="page-item' + (meta.page <= 1 ? ' disabled' : '') +
            '"><button class="page-link" data-page="' + (meta.page - 1) + '">قبلی</button></li>';

        for (var page = 1; page <= meta.pages; page++) {
            if (meta.pages > 7 && Math.abs(page - meta.page) > 2 && page !== 1 && page !== meta.pages) {
                if (Math.abs(page - meta.page) === 3) {
                    html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
                continue;
            }

            html += '<li class="page-item' + (page === meta.page ? ' active' : '') +
                '"><button class="page-link" data-page="' + page + '">' + digits(page) + '</button></li>';
        }

        html += '<li class="page-item' + (meta.page >= meta.pages ? ' disabled' : '') +
            '"><button class="page-link" data-page="' + (meta.page + 1) + '">بعدی</button></li>';
        html += '</ul></nav><span class="text-secondary small">' + digits(meta.from) + '–' + digits(meta.to) +
            ' از ' + digits(meta.total) + '</span>';
        container.innerHTML = html;

        container.querySelectorAll('[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                var page = Number(button.getAttribute('data-page'));

                if (page >= 1 && page <= meta.pages && page !== meta.page) {
                    onPage(page);
                }
            });
        });
    }

    function query(params) {
        var search = new URLSearchParams();

        Object.keys(params).forEach(function (key) {
            var value = params[key];

            if (value !== null && value !== undefined && value !== '') {
                search.set(key, value);
            }
        });

        var text = search.toString();
        return text ? '?' + text : '';
    }

    App.ui = {
        digits: digits,
        num: num,
        money: money,
        quantity: quantity,
        esc: esc,
        toast: toast,
        confirm: confirmDialog,
        openModal: openModal,
        closeModal: closeModal,
        formData: formData,
        setErrors: setErrors,
        clearErrors: clearErrors,
        busy: busy,
        debounce: debounce,
        emptyRow: emptyRow,
        badge: badge,
        pagination: pagination,
        query: query
    };
})();
