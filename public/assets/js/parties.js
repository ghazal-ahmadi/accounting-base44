/**
 * Customers and suppliers: list, modal CRUD and account statement.
 */
(function () {
    'use strict';

    var ui = window.App.ui;
    var api = window.App.api;
    var isCustomer = window.location.pathname.indexOf('/app/customers') === 0;
    var base = isCustomer ? '/api/customers' : '/api/suppliers';
    var label = isCustomer ? 'مشتری' : 'تأمین‌کننده';
    var state = { page: 1, search: '' };
    var cache = {};

    var rows = document.querySelector('[data-rows]');
    var paginationBox = document.querySelector('[data-pagination]');
    var form = document.querySelector('[data-party-form]');

    if (!rows || !form) {
        return;
    }

    function load() {
        rows.innerHTML = '<tr><td colspan="6"><div class="table-empty">در حال بارگذاری…</div></td></tr>';

        api.get(base + ui.query({ page: state.page, search: state.search })).then(function (result) {
            render(result.data.items);
            ui.pagination(paginationBox, result.data.pagination, function (page) {
                state.page = page;
                load();
            });

            var count = document.querySelector('[data-stat="count"]');
            var outstanding = document.querySelector('[data-stat="outstanding"]');

            if (count) {
                count.textContent = ui.digits(result.data.pagination.total);
            }

            if (outstanding) {
                outstanding.textContent = ui.money(result.data.outstanding.total);
            }
        }).catch(function (error) {
            rows.innerHTML = ui.emptyRow(6, 'خطا در دریافت اطلاعات', error.message);
        });
    }

    function render(items) {
        cache = {};
        items.forEach(function (item) { cache[item.id] = item; });

        if (!items || items.length === 0) {
            rows.innerHTML = ui.emptyRow(6, label + 'ی یافت نشد', 'با دکمه «' + label + ' جدید» اولین مورد را ثبت کنید.');
            return;
        }

        rows.innerHTML = items.map(function (item) {
            var balance = Number(item.balance) || 0;

            return '<tr>' +
                '<td><strong>' + ui.esc(item.display_name) + '</strong>' +
                (item.address ? '<div class="text-secondary small">' + ui.esc(item.address) + '</div>' : '') + '</td>' +
                '<td dir="ltr" class="num">' + ui.esc(item.mobile || '—') + '</td>' +
                '<td dir="ltr" class="num">' + ui.esc(item.phone || '—') + '</td>' +
                '<td class="num ' + (balance > 0 ? 'tone-warning' : '') + '">' + ui.money(balance) + '</td>' +
                '<td><span class="badge-soft ' + (item.status === 'active' ? 'is-success' : '') + '">' +
                (item.status === 'active' ? 'فعال' : 'غیرفعال') + '</span></td>' +
                '<td><div class="row-actions">' +
                '<button class="btn btn-outline-secondary btn-sm" data-statement="' + item.id + '">صورت‌حساب</button>' +
                '<button class="btn btn-outline-secondary btn-sm" data-edit="' + item.id + '">ویرایش</button>' +
                '<button class="btn btn-outline-danger btn-sm" data-delete="' + item.id + '">حذف</button>' +
                '</div></td></tr>';
        }).join('');
    }

    function openForm(item) {
        form.reset();
        ui.clearErrors(form);
        form.querySelector('[name="id"]').value = item ? item.id : '';
        form.querySelector('[data-modal-title]').textContent = (item ? 'ویرایش ' : label + ' جدید');

        if (item) {
            ['first_name', 'last_name', 'name', 'contact_name', 'mobile', 'phone', 'email', 'national_id',
                'postal_code', 'address', 'note', 'opening_balance', 'status'].forEach(function (field) {
                var input = form.querySelector('[name="' + field + '"]');

                if (input) {
                    input.value = item[field] === null || item[field] === undefined ? '' : item[field];
                }
            });
        }

        ui.openModal('party-modal');
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-action="new-party"]')) {
            openForm(null);
        }

        var edit = event.target.closest('[data-edit]');

        if (edit) {
            openForm(cache[edit.getAttribute('data-edit')] || null);
        }

        var remove = event.target.closest('[data-delete]');

        if (remove) {
            var id = remove.getAttribute('data-delete');
            ui.confirm({
                title: 'حذف ' + label,
                text: 'این مورد حذف خواهد شد. اگر فاکتور داشته باشد، حذف انجام نمی‌شود.',
                confirmText: 'حذف',
                variant: 'danger'
            }).then(function (confirmed) {
                if (!confirmed) {
                    return;
                }

                api.del(base + '/' + id).then(function (result) {
                    ui.toast(result.message);
                    load();
                }).catch(function (error) { ui.toast(error.message, 'error'); });
            });
        }

        var statement = event.target.closest('[data-statement]');

        if (statement) {
            loadStatement(statement.getAttribute('data-statement'));
        }
    });

    function loadStatement(id) {
        var body = document.querySelector('[data-statement-rows]');
        var title = document.querySelector('[data-statement-title]');
        var balance = document.querySelector('[data-statement-balance]');

        body.innerHTML = '<tr><td colspan="5"><div class="table-empty">در حال بارگذاری…</div></td></tr>';

        api.get(base + '/' + id + '/statement').then(function (result) {
            title.textContent = '— ' + result.data.party.display_name;
            balance.textContent = result.data.balance + ' تومان';

            var entries = result.data.entries || [];

            body.innerHTML = entries.length === 0
                ? ui.emptyRow(5, 'سندی ثبت نشده است')
                : entries.map(function (entry) {
                    return '<tr><td class="num">' + ui.esc(entry.date) + '</td>' +
                        '<td>' + (entry.type === 'payment' ? 'دریافت/پرداخت' : entry.number) + '</td>' +
                        '<td class="num">' + ui.esc(entry.debit) + '</td>' +
                        '<td class="num">' + ui.esc(entry.credit) + '</td>' +
                        '<td class="num">' + ui.esc(entry.running) + '</td></tr>';
                }).join('');

            ui.openModal('statement-modal');
        }).catch(function (error) { ui.toast(error.message, 'error'); });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var button = form.querySelector('[type="submit"]');
        var payload = ui.formData(form);
        var id = payload.id;
        delete payload.id;

        ui.busy(button, true);
        var request = id ? api.put(base + '/' + id, payload) : api.post(base, payload);

        request.then(function (result) {
            ui.busy(button, false);
            ui.closeModal('party-modal');
            ui.toast(result.message);
            load();
        }).catch(function (error) {
            ui.busy(button, false);
            ui.setErrors(form, error.errors);
            ui.toast(error.message, 'error');
        });
    });

    var searchField = document.querySelector('[data-filter="search"]');

    if (searchField) {
        searchField.addEventListener('input', ui.debounce(function () {
            state.search = searchField.value;
            state.page = 1;
            load();
        }, 320));
    }

    var params = new URLSearchParams(window.location.search);

    if (params.get('search')) {
        state.search = params.get('search');

        if (searchField) {
            searchField.value = state.search;
        }
    }

    load();

    if (params.get('new') === '1') {
        openForm(null);
    }
})();
