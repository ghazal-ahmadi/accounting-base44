/**
 * Jalali calendar helpers and the Persian date picker.
 *
 * Inputs hold Jalali text (`۱۴۰۳/۰۵/۱۲`); the server converts them to the
 * Gregorian date stored in the database.
 */
(function () {
    'use strict';

    var App = (window.App = window.App || {});
    var ui = App.ui;
    var MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    var WEEKDAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];

    function div(a, b) { return Math.floor(a / b); }

    function toJalali(gy, gm, gd) {
        var gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        var gy2 = gm > 2 ? gy + 1 : gy;
        var days = 355666 + (365 * gy) + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gDaysInMonth[gm - 1];
        var jy = -1595 + (33 * div(days, 12053));
        days %= 12053;
        jy += 4 * div(days, 1461);
        days %= 1461;

        if (days > 365) {
            jy += div(days - 1, 365);
            days = (days - 1) % 365;
        }

        var jm;
        var jd;

        if (days < 186) {
            jm = 1 + div(days, 31);
            jd = 1 + (days % 31);
        } else {
            jm = 7 + div(days - 186, 30);
            jd = 1 + ((days - 186) % 30);
        }

        return [jy, jm, jd];
    }

    function toGregorian(jy, jm, jd) {
        var jy2 = jy + 1595;
        var days = -355668 + (365 * jy2) + (div(jy2, 33) * 8) + div((jy2 % 33) + 3, 4) + jd
            + (jm < 7 ? (jm - 1) * 31 : ((jm - 7) * 30) + 186);
        var gy = 400 * div(days, 146097);
        days %= 146097;

        if (days > 36524) {
            gy += 100 * div(--days, 36524);
            days %= 36524;

            if (days >= 365) {
                days++;
            }
        }

        gy += 4 * div(days, 1461);
        days %= 1461;

        if (days > 365) {
            gy += div(days - 1, 365);
            days = (days - 1) % 365;
        }

        var gd = days + 1;
        var leap = (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0;
        var monthDays = [0, 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        var gm = 1;

        while (gm < 12 && gd > monthDays[gm]) {
            gd -= monthDays[gm];
            gm++;
        }

        return [gy, gm, gd];
    }

    function pad(value) {
        return String(value).padStart(2, '0');
    }

    function isoFromJalali(jy, jm, jd) {
        var g = toGregorian(jy, jm, jd);
        return g[0] + '-' + pad(g[1]) + '-' + pad(g[2]);
    }

    function jalaliFromIso(iso) {
        var parts = String(iso || '').slice(0, 10).split('-');

        if (parts.length !== 3) {
            return null;
        }

        return toJalali(Number(parts[0]), Number(parts[1]), Number(parts[2]));
    }

    function todayIso() {
        var now = new Date();
        return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    }

    function formatIso(iso) {
        var jalali = jalaliFromIso(iso);

        if (!jalali) {
            return '—';
        }

        return ui.digits(jalali[0] + '/' + pad(jalali[1]) + '/' + pad(jalali[2]));
    }

    function parseInput(value) {
        var text = ui.digits(value).replace(/[۰-۹]/g, function (digit) {
            return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit));
        }).replace(/[٬،,\s]/g, '').replace(/-/g, '/');

        if (!text) {
            return null;
        }

        var parts = text.split('/').map(Number);

        if (parts.length !== 3 || !parts[0] || !parts[1] || !parts[2]) {
            return null;
        }

        if (parts[0] > 1900) {
            var jalali = jalaliFromIso(parts[0] + '-' + pad(parts[1]) + '-' + pad(parts[2]));
            return jalali ? { jy: jalali[0], jm: jalali[1], jd: jalali[2] } : null;
        }

        return { jy: parts[0], jm: parts[1], jd: parts[2] };
    }

    function monthLength(jy, jm) {
        var start = toGregorian(jy, jm, 1);
        var nextMonth = jm === 12 ? 1 : jm + 1;
        var nextYear = jm === 12 ? jy + 1 : jy;
        var next = toGregorian(nextYear, nextMonth, 1);
        var diff = Date.UTC(next[0], next[1] - 1, next[2]) - Date.UTC(start[0], start[1] - 1, start[2]);

        return Math.round(diff / 86400000);
    }

    function firstWeekday(jy, jm) {
        var g = toGregorian(jy, jm, 1);
        var day = new Date(Date.UTC(g[0], g[1] - 1, g[2])).getUTCDay();

        return (day + 1) % 7;
    }

    function openPicker(input) {
        if (input.dataset.pickerOpen === '1') {
            return;
        }

        var selected = parseInput(input.value);
        var todayJalali = jalaliFromIso(todayIso());
        var view = selected ? { jy: selected.jy, jm: selected.jm } : { jy: todayJalali[0], jm: todayJalali[1] };

        var popover = document.createElement('div');
        popover.className = 'dp-popover';
        document.body.appendChild(popover);
        input.dataset.pickerOpen = '1';

        var rect = input.getBoundingClientRect();
        popover.style.top = (window.scrollY + rect.bottom + 6) + 'px';
        popover.style.left = Math.max(8, Math.min(window.innerWidth - 268, rect.left)) + 'px';

        function render() {
            var length = monthLength(view.jy, view.jm);
            var offset = firstWeekday(view.jy, view.jm);
            var html = '<div class="dp-head">' +
                '<button type="button" data-nav="prev" aria-label="ماه قبل">›</button>' +
                '<strong>' + MONTHS[view.jm - 1] + ' ' + ui.digits(view.jy) + '</strong>' +
                '<button type="button" data-nav="next" aria-label="ماه بعد">‹</button></div><div class="dp-grid">';

            WEEKDAYS.forEach(function (day) { html += '<div class="dow">' + day + '</div>'; });

            for (var i = 0; i < offset; i++) {
                html += '<span></span>';
            }

            for (var day = 1; day <= length; day++) {
                var classes = [];

                if (selected && selected.jy === view.jy && selected.jm === view.jm && selected.jd === day) {
                    classes.push('is-selected');
                }

                if (todayJalali[0] === view.jy && todayJalali[1] === view.jm && todayJalali[2] === day) {
                    classes.push('is-today');
                }

                html += '<button type="button" data-day="' + day + '" class="' + classes.join(' ') + '">' + ui.digits(day) + '</button>';
            }

            html += '</div><div class="dp-foot"><button type="button" data-today>امروز</button>' +
                '<button type="button" data-clear>پاک کردن</button></div>';
            popover.innerHTML = html;

            popover.querySelectorAll('[data-nav]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var step = button.getAttribute('data-nav') === 'next' ? 1 : -1;
                    view.jm += step;

                    if (view.jm > 12) { view.jm = 1; view.jy++; }
                    if (view.jm < 1) { view.jm = 12; view.jy--; }

                    render();
                });
            });

            popover.querySelectorAll('[data-day]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var day = Number(button.getAttribute('data-day'));
                    input.value = ui.digits(view.jy + '/' + pad(view.jm) + '/' + pad(day));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                    close();
                });
            });

            popover.querySelector('[data-today]').addEventListener('click', function () {
                input.value = ui.digits(todayJalali[0] + '/' + pad(todayJalali[1]) + '/' + pad(todayJalali[2]));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                close();
            });

            popover.querySelector('[data-clear]').addEventListener('click', function () {
                input.value = '';
                input.dispatchEvent(new Event('change', { bubbles: true }));
                close();
            });
        }

        function close() {
            popover.remove();
            delete input.dataset.pickerOpen;
            document.removeEventListener('mousedown', outside);
        }

        function outside(event) {
            if (!popover.contains(event.target) && event.target !== input) {
                close();
            }
        }

        render();
        document.addEventListener('mousedown', outside);
    }

    function initPickers(root) {
        (root || document).querySelectorAll('[data-date-picker]').forEach(function (input) {
            if (input.dataset.pickerBound === '1') {
                return;
            }

            input.dataset.pickerBound = '1';
            input.setAttribute('autocomplete', 'off');
            input.setAttribute('dir', 'ltr');

            if (!input.value) {
                var todayJalali = jalaliFromIso(todayIso());
                input.placeholder = ui.digits(todayJalali[0] + '/' + pad(todayJalali[1]) + '/' + pad(todayJalali[2]));
            }

            input.addEventListener('focus', function () { openPicker(input); });
            input.addEventListener('click', function () { openPicker(input); });
        });
    }

    App.jalali = {
        toJalali: toJalali,
        toGregorian: toGregorian,
        isoFromJalali: isoFromJalali,
        jalaliFromIso: jalaliFromIso,
        todayIso: todayIso,
        formatIso: formatIso,
        parseInput: parseInput,
        init: initPickers
    };

    document.addEventListener('DOMContentLoaded', function () { initPickers(document); });
})();
