/**
 * Sale and purchase invoice form: product search, line items, totals and save.
 */
(function () {
    'use strict';

    var ui = window.App.ui;
    var api = window.App.api;
    var form = document.querySelector('[data-document-form]');

    if (!form) {
        return;
    }

    var docType = form.getAttribute('data-doc-type');
    var endpoint = form.getAttribute('data-endpoint');
    var priceField = form.getAttribute('data-price-field');
    var editId = Number(form.getAttribute('data-edit-id') || 0);
    var isSale = docType === 'sale';
    var itemsBody = form.querySelector('[data-items]');
    var items = [];
    var searchInput = form.querySelector('[data-product-search]');
    var suggestBox = form.querySelector('[data-product-suggest]');

    function rowTemplate(item, index) {
        return '<tr data-index="' + index + '">' +
            '<td><strong>' + ui.esc(item.name) + '</strong>' + (item.code ? '<div class="text-secondary small">' + ui.esc(item.code) + '</div>' : '') +
            '<div class="text-secondary small">موجودی: ' + ui.quantity(item.stock) + ' ' + ui.esc(item.unit || '') + '</div></td>' +
            '<td class="col-qty"><input type="text" class="form-control form-control-sm" data-field="quantity" value="' + item.quantity + '" inputmode="decimal"></td>' +
            '<td class="col-price"><input type="text" class="form-control form-control-sm" data-field="unit_price" value="' + item.unit_price + '" inputmode="numeric"></td>' +
            '<td class="col-discount"><input type="text" class="form-control form-control-sm" data-field="discount" value="' + item.discount + '" inputmode="numeric"></td>' +
            '<td class="col-total num" data-line-total>۰</td>' +
            '<td><button type="button" class="btn btn-outline-danger btn-sm" data-remove>×</button></td></tr>';
    }

    function render() {
        if (items.length === 0) {
            itemsBody.innerHTML = '<tr data-empty-row><td colspan="6"><div class="table-empty"><strong>کالایی اضافه نشده است</strong>' +
                'از کادر جستجو کالا را پیدا و اضافه کنید.</div></td></tr>';
            calculate();
            return;
        }

        itemsBody.innerHTML = items.map(rowTemplate).join('');
        calculate();
    }

    function calculate() {
        var subtotal = 0;
        var itemDiscount = 0;

        items.forEach(function (item, index) {
            var gross = ui.num(item.quantity) * ui.num(item.unit_price);
            var discount = Math.min(ui.num(item.discount), gross);
            var lineTotal = gross - discount;
            subtotal += gross;
            itemDiscount += discount;

            var cell = itemsBody.querySelector('[data-index="' + index + '"] [data-line-total]');

            if (cell) {
                cell.textContent = ui.money(lineTotal);
            }
        });

        var invoiceDiscount = Math.min(ui.num(form.querySelector('[name="invoice_discount"]').value), subtotal - itemDiscount);
        var taxRate = ui.num(form.querySelector('[name="tax_rate"]').value);
        var shipping = ui.num(form.querySelector('[name="shipping"]').value);
        var taxable = subtotal - itemDiscount - invoiceDiscount;
        var tax = Math.round(taxable * taxRate) / 100;
        var grand = taxable + tax + shipping;
        var paid = ui.num(form.querySelector('[name="paid"]').value);

        setTotal('subtotal', subtotal);
        setTotal('item_discount', itemDiscount);
        setTotal('grand', grand);
        setTotal('remaining', Math.max(0, grand - paid));
    }

    function setTotal(key, value) {
        var element = form.querySelector('[data-total="' + key + '"]');

        if (element) {
            element.textContent = ui.money(value);
        }
    }

    function addProduct(product) {
        var existing = items.findIndex(function (item) { return item.product_id === product.id; });

        if (existing >= 0) {
            items[existing].quantity = String(ui.num(items[existing].quantity) + 1);
        } else {
            items.push({
                product_id: product.id,
                name: product.name,
                code: product.code,
                unit: product.unit,
                stock: product.stock_raw,
                quantity: '1',
                unit_price: product[priceField + '_raw'] || product.sale_price_raw || '0',
                discount: '0'
            });
        }

        render();
    }

    function runSearch() {
        var query = searchInput.value.trim();

        if (query.length < 2) {
            suggestBox.classList.add('d-none');
            return;
        }

        api.get('/api/products/search?q=' + encodeURIComponent(query)).then(function (result) {
            var found = (result.data.items || []).filter(function (item) {
                return !items.some(function (line) { return line.product_id === item.id; });
            });

            if (found.length === 0) {
                suggestBox.innerHTML = '<div class="p-2 small text-secondary">کالایی یافت نشد.</div>';
            } else {
                suggestBox.innerHTML = found.map(function (item) {
                    return '<button type="button" data-add="' + item.id + '">' + ui.esc(item.name) +
                        '<span class="hint">موجودی ' + ui.quantity(item.stock) + ' · ' + ui.esc(item.unit || '') +
                        ' · ' + ui.money(item.sale_price_raw) + ' تومان</span></button>';
                }).join('');
                found.forEach(function (item) { suggestBox.dataset['p' + item.id] = JSON.stringify(item); });
            }

            suggestBox.classList.remove('d-none');
        }).catch(function (error) { ui.toast(error.message, 'error'); });
    }

    searchInput.addEventListener('input', ui.debounce(runSearch, 300));

    suggestBox.addEventListener('click', function (event) {
        var button = event.target.closest('[data-add]');

        if (!button) {
            return;
        }

        var raw = suggestBox.dataset['p' + button.getAttribute('data-add')];

        if (raw) {
            addProduct(JSON.parse(raw));
        }

        searchInput.value = '';
        suggestBox.classList.add('d-none');
        searchInput.focus();
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('[data-product-search]') && !event.target.closest('[data-product-suggest]')) {
            suggestBox.classList.add('d-none');
        }
    });

    itemsBody.addEventListener('input', function (event) {
        var input = event.target.closest('[data-field]');

        if (!input) {
            return;
        }

        var row = input.closest('[data-index]');
        var index = Number(row.getAttribute('data-index'));
        items[index][input.getAttribute('data-field')] = input.value;
        calculate();
    });

    itemsBody.addEventListener('click', function (event) {
        var remove = event.target.closest('[data-remove]');

        if (!remove) {
            return;
        }

        var row = remove.closest('[data-index]');
        items.splice(Number(row.getAttribute('data-index')), 1);
        render();
    });

    ['invoice_discount', 'tax_rate', 'shipping', 'paid'].forEach(function (name) {
        var field = form.querySelector('[name="' + name + '"]');

        if (field) {
            field.addEventListener('input', calculate);
        }
    });

    function payload(status) {
        var partyId = form.querySelector('[name="party_id"]').value;
        var body = {
            invoice_date: form.querySelector('[name="invoice_date"]').value,
            note: form.querySelector('[name="note"]').value,
            payment_method: form.querySelector('[name="payment_method"]').value,
            cash_account_id: form.querySelector('[name="cash_account_id"]').value,
            invoice_discount: form.querySelector('[name="invoice_discount"]').value,
            tax_rate: form.querySelector('[name="tax_rate"]').value,
            shipping: form.querySelector('[name="shipping"]').value,
            paid: form.querySelector('[name="paid"]').value,
            status: status,
            items: items.map(function (item) {
                return {
                    product_id: item.product_id,
                    quantity: item.quantity,
                    unit_price: item.unit_price,
                    discount: item.discount
                };
            })
        };

        body[isSale ? 'customer_id' : 'supplier_id'] = partyId;

        return body;
    }

    function submit(status, button) {
        if (items.length === 0) {
            ui.toast('حداقل یک کالا اضافه کنید.', 'error');
            return;
        }

        ui.busy(button, true);
        var request = editId ? api.put(endpoint + '/' + editId, payload(status)) : api.post(endpoint, payload(status));

        request.then(function (result) {
            ui.busy(button, false);
            ui.toast(result.message);

            if (status === 'finalized') {
                window.location.assign((isSale ? '/app/sales/' : '/app/purchases/') + result.data.id);
                return;
            }

            window.location.assign(isSale ? '/app/sales' : '/app/purchases');
        }).catch(function (error) {
            ui.busy(button, false);
            ui.setErrors(form, error.errors);
            ui.toast(error.message, 'error');
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        submit('finalized', form.querySelector('[type="submit"]'));
    });

    var draftButton = form.querySelector('[data-action="save-draft"]');

    if (draftButton) {
        draftButton.addEventListener('click', function () { submit('draft', draftButton); });
    }

    if (editId) {
        api.get(endpoint + '/' + editId).then(function (result) {
            var doc = result.data;
            var partyField = form.querySelector('[name="party_id"]');

            partyField.value = String(doc[isSale ? 'customer_id' : 'supplier_id'] || '');
            form.querySelector('[name="note"]').value = doc.note || '';
            form.querySelector('[name="invoice_discount"]').value = doc.invoice_discount || '0';
            form.querySelector('[name="tax_rate"]').value = doc.tax_rate || '0';
            form.querySelector('[name="shipping"]').value = doc.shipping || '0';
            form.querySelector('[name="paid"]').value = doc.paid || '0';
            form.querySelector('[name="number"]').value = doc.number || '';

            items = (doc.items || []).map(function (item) {
                return {
                    product_id: item.product_id,
                    name: item.name,
                    code: '',
                    unit: '',
                    stock: '0',
                    quantity: item.quantity,
                    unit_price: item.unit_price,
                    discount: item.discount || '0'
                };
            });

            render();
        }).catch(function (error) { ui.toast(error.message, 'error'); });
    }
})();
