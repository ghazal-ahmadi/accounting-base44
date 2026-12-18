/**
 * Sales list: filters, finalization, cancellation and receipts.
 */
(function () {
    'use strict';

    var ui = window.App.ui;
    var api = window.App.api;
    var state = { page: 1, search: '', from: '', to: '', status: '', payment_status: '', sort: 'newest' };
    var cache = {};
    var rows = document.querySelector('[data-rows]');
    var paginationBox = document.querySelector('[data-pagination]');
    var paymentForm = document.querySelector('[data-payment-form]');

    if (!rows) {
        return;
    }

    function load() {
        rows.innerHTML = '<tr><td colspan="11"><div class="table-empty">در حال بارگذاری…</div></td></tr>';

        api.get('/api/sales' + ui.query(state)).then(function (result) {
            render(result.data.items);
            ui.pagination(paginationBox, result.data.pagination, function (page) {
                state.page = page;
                load();
            });

            setStat('count', ui.digits(result.data.summary.count));
            setStat('total', result.data.summary.total);
            setStat('profit', result.data.summary.profit);
        }).catch(function (error) {
            rows.innerHTML = ui.emptyRow(11, 'خطا در دریافت فاکتورها', error.message);
        });
    }

    function setStat(key, value) {
        var element = document.querySelector('[data-stat="' + key + '"]');

        if (element) {
            element.textContent = value;
        }
    }

    function paymentTone(status) {
        return status === 'paid' ? 'is-success' : (status === 'partial' ? 'is-warning' : 'is-danger');
    }

    function render(items) {
        cache = {};
        items.forEach(function (item) { cache[item.id] = item; });

        if (!items || items.length === 0) {
            rows.innerHTML = ui.emptyRow(11, 'فاکتوری یافت نشد', 'با ثبت فاکتور فروش جدید شروع کنید.');
            return;
        }

        rows.innerHTML = items.map(function (item) {
            var actions = '<a class="btn btn-outline-secondary btn-sm" href="/app/sales/' + item.id + '">مشاهده</a>';

            if (item.status === 'draft') {
                actions += '<a class="btn btn-outline-secondary btn-sm" href="/app/sales/new?edit=' + item.id + '">ویرایش</a>';
                actions += '<button class="btn btn-primary btn-sm" data-finalize="' + item.id + '">نهایی‌سازی</button>';
            }

            if (item.status === 'finalized') {
                if (Number(item.remaining) > 0) {
                    actions += '<button class="btn btn-outline-primary btn-sm" data-pay="' + item.id + '">دریافت وجه</button>';
                }
                actions += '<button class="btn btn-outline-danger btn-sm" data-cancel="' + item.id + '">لغو</button>';
            }

            return '<tr>' +
                '<td><a href="/app/sales/' + item.id + '">' + ui.esc(item.number) + '</a></td>' +
                '<td class="num">' + ui.esc(item.date_label) + '</td>' +
                '<td>' + ui.esc(item.customer_name) + '</td>' +
                '<td class="num">' + ui.digits(item.items_count) + '</td>' +
                '<td class="num">' + ui.esc(item.total_label) + '</td>' +
                '<td class="num">' + ui.esc(item.paid_label) + '</td>' +
                '<td class="num">' + ui.esc(item.remaining_label) + '</td>' +
                '<td class="num tone-positive">' + ui.esc(item.profit_label) + '</td>' +
                '<td><span class="badge-soft ' + paymentTone(item.payment_status) + '">' + ui.esc(item.payment_status_label) + '</span></td>' +
                '<td><span class="badge-soft ' + (item.status === 'finalized' ? 'is-success' : (item.status === 'cancelled' ? 'is-danger' : '')) + '">' +
                ui.esc(item.status_label) + '</span></td>' +
                '<td><div class="row-actions">' + actions + '</div></td></tr>';
        }).join('');
    }

    document.addEventListener('click', function (event) {
        var finalize = event.target.closest('[data-finalize]');

        if (finalize) {
            var id = finalize.getAttribute('data-finalize');
            ui.confirm({
                title: 'نهایی‌سازی فاکتور',
                text: 'با نهایی‌سازی، موجودی کالاها کسر و بهای تمام‌شده ثبت می‌شود. ادامه می‌دهید؟',
                confirmText: 'نهایی‌سازی'
            }).then(function (confirmed) {
                if (!confirmed) {
                    return;
                }

                api.post('/api/sales/' + id + '/finalize', {}).then(function (result) {
                    ui.toast(result.message);
                    load();
                }).catch(function (error) { ui.toast(error.message, 'error'); });
            });
        }

        var cancel = event.target.closest('[data-cancel]');

        if (cancel) {
            var cancelId = cancel.getAttribute('data-cancel');
            ui.confirm({
                title: 'لغو فاکتور',
                text: 'فاکتور لغو و موجودی کالاها به انبار برگردانده می‌شود. سابقه فاکتور حفظ خواهد شد.',
                confirmText: 'لغو فاکتور',
                variant: 'danger'
            }).then(function (confirmed) {
                if (!confirmed) {
                    return;
                }

                api.post('/api/sales/' + cancelId + '/cancel', {}).then(function (result) {
                    ui.toast(result.message);
                    load();
                }).catch(function (error) { ui.toast(error.message, 'error'); });
            });
        }

        var pay = event.target.closest('[data-pay]');

        if (pay) {
            openPayment(pay.getAttribute('data-pay'));
        }
    });

    function openPayment(id) {
        var item = cache[id];
        paymentForm.reset();
        ui.clearErrors(paymentForm);
        paymentForm.querySelector('[name="id"]').value = id;
        paymentForm.querySelector('[name="amount"]').value = item ? item.remaining : '';

        var caption = paymentForm.querySelector('[data-payment-caption]');

        if (caption && item) {
            caption.textContent = 'فاکتور ' + item.number + ' — مانده ' + item.remaining_label + ' تومان';
        }

        api.get('/api/cash/accounts').then(function (result) {
            var select = paymentForm.querySelector('[data-accounts]');
            select.innerHTML = (result.data.items || []).map(function (account) {
                return '<option value="' + account.id + '">' + ui.esc(account.name) + ' — ' + account.balance_label + '</option>';
            }).join('');
        }).catch(function () { /* the server falls back to the default account */ });

        ui.openModal('payment-modal');
    }

    if (paymentForm) {
        paymentForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var button = paymentForm.querySelector('[type="submit"]');
            var payload = ui.formData(paymentForm);
            var id = payload.id;
            delete payload.id;

            ui.busy(button, true);
            api.post('/api/sales/' + id + '/payments', payload).then(function (result) {
                ui.busy(button, false);
                ui.closeModal('payment-modal');
                ui.toast(result.message);
                load();
            }).catch(function (error) {
                ui.busy(button, false);
                ui.setErrors(paymentForm, error.errors);
                ui.toast(error.message, 'error');
            });
        });
    }

    document.querySelectorAll('[data-filter]').forEach(function (field) {
        var isText = field.tagName === 'INPUT';
        var handler = function () {
            state[field.getAttribute('data-filter')] = field.value;
            state.page = 1;
            load();
        };

        field.addEventListener(isText ? 'input' : 'change', isText ? ui.debounce(handler, 350) : handler);
    });

    var params = new URLSearchParams(window.location.search);

    ['search', 'from', 'to', 'status', 'payment_status', 'sort'].forEach(function (key) {
        if (params.get(key)) {
            state[key] = params.get(key);
            var field = document.querySelector('[data-filter="' + key + '"]');

            if (field) {
                field.value = params.get(key);
            }
        }
    });

    load();
})();
