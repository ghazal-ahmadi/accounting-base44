/**
 * Product list, modal CRUD, stock operations and categories.
 */
(function () {
    'use strict';

    var ui = window.App.ui;
    var api = window.App.api;
    var state = { page: 1, search: '', category_id: '', status: '', sort: 'newest', low: false };
    var cache = {};

    var rows = document.querySelector('[data-rows]');
    var paginationBox = document.querySelector('[data-pagination]');
    var form = document.querySelector('[data-product-form]');
    var stockForm = document.querySelector('[data-stock-form]');

    if (!rows || !form) {
        return;
    }

    function readFilters() {
        var params = new URLSearchParams(window.location.search);

        if (params.get('search')) {
            state.search = params.get('search');
        }

        if (params.get('low') === '1') {
            state.low = true;
        }
    }

    function load() {
        rows.innerHTML = '<tr><td colspan="8"><div class="table-empty">در حال بارگذاری…</div></td></tr>';

        api.get('/api/products' + ui.query({
            page: state.page,
            search: state.search,
            category_id: state.category_id,
            status: state.status,
            sort: state.sort,
            low: state.low ? 1 : ''
        })).then(function (result) {
            render(result.data.items);
            ui.pagination(paginationBox, result.data.pagination, function (page) {
                state.page = page;
                load();
            });
            renderStats(result.data.stats);
        }).catch(function (error) {
            rows.innerHTML = ui.emptyRow(8, 'خطا در دریافت کالاها', error.message);
        });
    }

    function renderStats(stats) {
        if (!stats) {
            return;
        }

        var map = { count: ui.digits(stats.count), valuation: ui.money(stats.valuation), low: ui.digits(stats.low_count) };

        Object.keys(map).forEach(function (key) {
            var element = document.querySelector('[data-stat="' + key + '"]');

            if (element) {
                element.textContent = map[key];
            }
        });
    }

    function render(items) {
        if (!items || items.length === 0) {
            rows.innerHTML = ui.emptyRow(8, 'کالایی یافت نشد', 'با تغییر فیلترها یا ثبت کالای جدید شروع کنید.');
            return;
        }

        cache = {};
        items.forEach(function (item) { cache[item.id] = item; });

        rows.innerHTML = items.map(function (item) {
            var stockTone = item.is_low ? 'is-warning' : '';
            var statusTone = item.status === 'active' ? 'is-success' : '';

            return '<tr>' +
                '<td><strong>' + ui.esc(item.name) + '</strong>' +
                (item.code ? '<div class="text-secondary small">' + ui.esc(item.code) + '</div>' : '') + '</td>' +
                '<td>' + ui.esc(item.category_name || '—') + '</td>' +
                '<td class="num">' + ui.money(item.purchase_price) + '</td>' +
                '<td class="num">' + ui.money(item.sale_price) + '</td>' +
                '<td class="num"><span class="badge-soft ' + stockTone + '">' + ui.quantity(item.stock) + ' ' + ui.esc(item.unit) + '</span></td>' +
                '<td class="num">' + ui.money(item.cost_price) + '</td>' +
                '<td><span class="badge-soft ' + statusTone + '">' + (item.status === 'active' ? 'فعال' : 'غیرفعال') + '</span></td>' +
                '<td><div class="row-actions">' +
                '<button class="btn btn-outline-secondary btn-sm" data-stock="' + item.id + '" title="اصلاح موجودی">' + ui.digits('↕') + '</button>' +
                '<button class="btn btn-outline-secondary btn-sm" data-movements="' + item.id + '" title="گردش انبار">گردش</button>' +
                '<button class="btn btn-outline-secondary btn-sm" data-edit="' + item.id + '">ویرایش</button>' +
                '<button class="btn btn-outline-danger btn-sm" data-delete="' + item.id + '">حذف</button>' +
                '</div></td></tr>';
        }).join('');
    }

    function openForm(item) {
        form.reset();
        ui.clearErrors(form);
        form.querySelector('[name="id"]').value = item ? item.id : '';
        form.querySelector('[data-modal-title]').textContent = item ? 'ویرایش کالا' : 'کالای جدید';

        if (item) {
            ['name', 'code', 'sku', 'barcode', 'unit', 'purchase_price', 'sale_price', 'min_stock', 'max_stock', 'description', 'status']
                .forEach(function (field) {
                    var input = form.querySelector('[name="' + field + '"]');

                    if (input) {
                        input.value = item[field] === null || item[field] === undefined ? '' : item[field];
                    }
                });

            form.querySelector('[name="category_id"]').value = item.category_id || '';
            form.querySelector('[name="stock"]').value = 0;
            form.querySelector('[name="stock"]').disabled = true;
        } else {
            form.querySelector('[name="stock"]').disabled = false;
            form.querySelector('[name="stock"]').value = 0;
        }

        ui.openModal('product-modal');
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-action="new-product"]');

        if (button) {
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
                title: 'حذف کالا',
                text: 'این کالا حذف خواهد شد. اگر در فاکتورها استفاده شده باشد، حذف انجام نمی‌شود.',
                confirmText: 'حذف کالا',
                variant: 'danger'
            }).then(function (confirmed) {
                if (!confirmed) {
                    return;
                }

                api.del('/api/products/' + id).then(function (result) {
                    ui.toast(result.message);
                    load();
                }).catch(function (error) { ui.toast(error.message, 'error'); });
            });
        }

        var stockButton = event.target.closest('[data-stock]');

        if (stockButton) {
            stockForm.reset();
            ui.clearErrors(stockForm);
            stockForm.querySelector('[name="id"]').value = stockButton.getAttribute('data-stock');
            var row = stockButton.closest('tr');
            var caption = stockForm.querySelector('[data-stock-caption]');

            if (caption && row) {
                caption.textContent = row.querySelector('strong').textContent;
            }

            ui.openModal('stock-modal');
        }

        var movementsButton = event.target.closest('[data-movements]');

        if (movementsButton) {
            loadMovements(movementsButton.getAttribute('data-movements'));
        }

        var categoriesButton = event.target.closest('[data-action="open-categories"]');

        if (categoriesButton) {
            loadCategories();
            ui.openModal('categories-modal');
        }
    });

    function loadMovements(productId) {
        var body = document.querySelector('[data-movements-rows]');
        var title = document.querySelector('[data-movements-title]');
        body.innerHTML = '<tr><td colspan="6"><div class="table-empty">در حال بارگذاری…</div></td></tr>';

        api.get('/api/products/' + productId + '/movements').then(function (result) {
            if (title) {
                title.textContent = '— ' + result.data.product.name;
            }

            var items = result.data.items || [];

            if (items.length === 0) {
                body.innerHTML = ui.emptyRow(6, 'گردشی ثبت نشده است', 'با ثبت خرید یا اصلاح موجودی، گردش انبار ایجاد می‌شود.');
            } else {
                body.innerHTML = items.map(function (item) {
                    return '<tr><td class="num">' + ui.esc(item.date) + '</td><td>' + ui.esc(item.type) + '</td>' +
                        '<td class="num">' + ui.esc(item.quantity) + '</td><td class="num">' + ui.esc(item.balance_after) + '</td>' +
                        '<td class="num">' + ui.esc(item.unit_cost) + '</td><td>' + ui.esc(item.user || '—') + '</td></tr>';
                }).join('');
            }

            ui.openModal('movements-modal');
        }).catch(function (error) { ui.toast(error.message, 'error'); });
    }

    function loadCategories() {
        var body = document.querySelector('[data-categories-rows]');

        api.get('/api/categories').then(function (result) {
            var items = result.data.items || [];

            body.innerHTML = items.length === 0
                ? ui.emptyRow(2, 'دسته‌ای ثبت نشده است')
                : items.map(function (item) {
                    return '<tr><td>' + ui.esc(item.name) + '</td><td class="num">' + ui.digits(item.products_count) + '</td></tr>';
                }).join('');
        }).catch(function (error) { ui.toast(error.message, 'error'); });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var button = form.querySelector('[type="submit"]');
        var payload = ui.formData(form);
        var id = payload.id;
        delete payload.id;

        ui.busy(button, true);
        var request = id ? api.put('/api/products/' + id, payload) : api.post('/api/products', payload);

        request.then(function (result) {
            ui.busy(button, false);
            ui.closeModal('product-modal');
            ui.toast(result.message);
            load();
        }).catch(function (error) {
            ui.busy(button, false);
            ui.setErrors(form, error.errors);
            ui.toast(error.message, 'error');
        });
    });

    stockForm.addEventListener('submit', function (event) {
        event.preventDefault();
        var button = stockForm.querySelector('[type="submit"]');
        var payload = ui.formData(stockForm);
        var id = payload.id;
        delete payload.id;

        ui.busy(button, true);
        api.post('/api/products/' + id + '/stock', payload).then(function (result) {
            ui.busy(button, false);
            ui.closeModal('stock-modal');
            ui.toast(result.message);
            load();
        }).catch(function (error) {
            ui.busy(button, false);
            ui.setErrors(stockForm, error.errors);
            ui.toast(error.message, 'error');
        });
    });

    var categoryForm = document.querySelector('[data-category-form]');

    if (categoryForm) {
        categoryForm.addEventListener('submit', function (event) {
            event.preventDefault();
            api.post('/api/categories', ui.formData(categoryForm)).then(function (result) {
                ui.toast(result.message);
                categoryForm.reset();
                loadCategories();
                window.setTimeout(function () { window.location.reload(); }, 600);
            }).catch(function (error) { ui.toast(error.message, 'error'); });
        });
    }

    document.querySelectorAll('[data-filter]').forEach(function (field) {
        var isText = field.tagName === 'INPUT' && field.type !== 'checkbox';
        var handler = function () {
            var key = field.getAttribute('data-filter');

            if (field.type === 'checkbox') {
                state[key] = field.checked;
            } else {
                state[key] = field.value;
            }

            state.page = 1;
            load();
        };

        field.addEventListener(isText ? 'input' : 'change', isText ? ui.debounce(handler, 350) : handler);
    });

    readFilters();
    load();

    if (new URLSearchParams(window.location.search).get('new') === '1') {
        openForm(null);
    }
})();
