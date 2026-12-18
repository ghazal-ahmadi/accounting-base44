/**
 * Dependency free SVG charts (line, bar, donut) used by the dashboard and
 * reports. Persian labels and digits, RTL friendly.
 */
(function () {
    'use strict';

    var App = (window.App = window.App || {});
    var ui = App.ui;
    var PALETTE = ['#1d4ed8', '#0f766e', '#b45309', '#b91c1c', '#7c3aed', '#0891b2'];
    var WIDTH = 640;

    function compact(value) {
        var amount = Math.abs(Number(value) || 0);
        var sign = Number(value) < 0 ? '−' : '';

        if (amount >= 1e9) {
            return sign + ui.digits((amount / 1e9).toFixed(1)) + ' میلیارد';
        }

        if (amount >= 1e6) {
            return sign + ui.digits((amount / 1e6).toFixed(1)) + ' م';
        }

        if (amount >= 1000) {
            return sign + ui.digits(Math.round(amount / 1000)) + ' ه';
        }

        return sign + ui.digits(Math.round(amount));
    }

    function emptyState(element, message) {
        element.innerHTML = '<div class="table-empty"><strong>' + ui.esc(message) + '</strong>' +
            'داده‌ای برای نمایش در این بازه وجود ندارد.</div>';
    }

    function scale(values) {
        var max = Math.max.apply(null, values.concat([0]));

        if (max <= 0) {
            return 1;
        }

        var magnitude = Math.pow(10, Math.floor(Math.log10(max)));
        return Math.ceil(max / magnitude) * magnitude;
    }

    function line(element, config) {
        var labels = config.labels || [];
        var series = config.series || [];

        if (labels.length === 0 || series.length === 0) {
            emptyState(element, 'داده‌ای موجود نیست');
            return;
        }

        var height = config.height || 240;
        var padLeft = 62;
        var padRight = 10;
        var padTop = 12;
        var padBottom = 28;
        var plotWidth = WIDTH - padLeft - padRight;
        var plotHeight = height - padTop - padBottom;
        var all = series.reduce(function (acc, item) { return acc.concat(item.data || []); }, []);
        var max = scale(all);
        var step = labels.length > 1 ? plotWidth / (labels.length - 1) : 0;
        var svg = '<svg viewBox="0 0 ' + WIDTH + ' ' + height + '" role="img" dir="ltr">';

        for (var i = 0; i <= 4; i++) {
            var y = padTop + (plotHeight / 4) * i;
            var value = max - (max / 4) * i;
            svg += '<line x1="' + padLeft + '" y1="' + y + '" x2="' + (WIDTH - padRight) + '" y2="' + y +
                '" stroke="currentColor" stroke-opacity="0.12" stroke-dasharray="4 4"></line>';
            svg += '<text x="' + (padLeft - 8) + '" y="' + (y + 4) + '" text-anchor="end" font-size="10" fill="currentColor" fill-opacity="0.6">' +
                compact(value) + '</text>';
        }

        var labelStep = Math.max(1, Math.ceil(labels.length / 7));

        labels.forEach(function (label, index) {
            if (index % labelStep !== 0 && index !== labels.length - 1) {
                return;
            }

            var x = padLeft + step * index;
            svg += '<text x="' + x + '" y="' + (height - 8) + '" text-anchor="middle" font-size="9.5" fill="currentColor" fill-opacity="0.65">' +
                ui.esc(label) + '</text>';
        });

        series.forEach(function (item, seriesIndex) {
            var color = item.color || PALETTE[seriesIndex % PALETTE.length];
            var points = (item.data || []).map(function (value, index) {
                var x = padLeft + step * index;
                var y = padTop + plotHeight - (Math.max(0, value) / max) * plotHeight;
                return x.toFixed(1) + ',' + y.toFixed(1);
            });

            if (points.length === 0) {
                return;
            }

            svg += '<polyline fill="none" stroke="' + color + '" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" points="' +
                points.join(' ') + '"></polyline>';

            (item.data || []).forEach(function (value, index) {
                var x = padLeft + step * index;
                var y = padTop + plotHeight - (Math.max(0, value) / max) * plotHeight;
                svg += '<circle cx="' + x + '" cy="' + y + '" r="2.6" fill="' + color + '"></circle>';
            });
        });

        svg += '</svg>';
        element.innerHTML = svg;
    }

    function bar(element, config) {
        var labels = config.labels || [];
        var series = config.series || [];

        if (labels.length === 0 || series.length === 0) {
            emptyState(element, 'داده‌ای موجود نیست');
            return;
        }

        var height = config.height || 240;
        var padLeft = 62;
        var padRight = 10;
        var padTop = 12;
        var padBottom = 28;
        var plotWidth = WIDTH - padLeft - padRight;
        var plotHeight = height - padTop - padBottom;
        var all = series.reduce(function (acc, item) { return acc.concat(item.data || []); }, []);
        var max = scale(all);
        var slot = plotWidth / labels.length;
        var barWidth = Math.max(3, Math.min(18, (slot - 6) / series.length));
        var svg = '<svg viewBox="0 0 ' + WIDTH + ' ' + height + '" role="img" dir="ltr">';

        for (var i = 0; i <= 4; i++) {
            var y = padTop + (plotHeight / 4) * i;
            svg += '<line x1="' + padLeft + '" y1="' + y + '" x2="' + (WIDTH - padRight) + '" y2="' + y +
                '" stroke="currentColor" stroke-opacity="0.12" stroke-dasharray="4 4"></line>';
            svg += '<text x="' + (padLeft - 8) + '" y="' + (y + 4) + '" text-anchor="end" font-size="10" fill="currentColor" fill-opacity="0.6">' +
                compact(max - (max / 4) * i) + '</text>';
        }

        var labelStep = Math.max(1, Math.ceil(labels.length / 7));

        labels.forEach(function (label, index) {
            if (index % labelStep !== 0 && index !== labels.length - 1) {
                return;
            }

            var x = padLeft + slot * index + slot / 2;
            svg += '<text x="' + x + '" y="' + (height - 8) + '" text-anchor="middle" font-size="9.5" fill="currentColor" fill-opacity="0.65">' +
                ui.esc(label) + '</text>';
        });

        series.forEach(function (item, seriesIndex) {
            var color = item.color || PALETTE[seriesIndex % PALETTE.length];

            (item.data || []).forEach(function (value, index) {
                var barHeight = (Math.max(0, value) / max) * plotHeight;
                var x = padLeft + slot * index + 3 + seriesIndex * barWidth;
                var y = padTop + plotHeight - barHeight;
                svg += '<rect x="' + x.toFixed(1) + '" y="' + y.toFixed(1) + '" width="' + (barWidth - 1.5).toFixed(1) +
                    '" height="' + Math.max(0, barHeight).toFixed(1) + '" rx="3" fill="' + color + '" fill-opacity="0.9"></rect>';
            });
        });

        svg += '</svg>';
        element.innerHTML = svg;
    }

    function donut(element, config) {
        var items = (config.items || []).filter(function (item) { return Number(item.value) > 0; });

        if (items.length === 0) {
            emptyState(element, 'داده‌ای موجود نیست');
            return;
        }

        var total = items.reduce(function (sum, item) { return sum + Number(item.value); }, 0);
        var radius = 54;
        var circumference = 2 * Math.PI * radius;
        var offset = 0;
        var svg = '<svg viewBox="0 0 320 160" role="img">';
        svg += '<circle cx="80" cy="80" r="' + radius + '" fill="none" stroke="currentColor" stroke-opacity="0.1" stroke-width="22"></circle>';

        items.forEach(function (item, index) {
            var share = Number(item.value) / total;
            var length = share * circumference;
            var color = PALETTE[index % PALETTE.length];
            svg += '<circle cx="80" cy="80" r="' + radius + '" fill="none" stroke="' + color + '" stroke-width="22" ' +
                'stroke-dasharray="' + length.toFixed(2) + ' ' + (circumference - length).toFixed(2) + '" ' +
                'stroke-dashoffset="' + (-offset).toFixed(2) + '" transform="rotate(-90 80 80)"></circle>';
            offset += length;
        });

        items.slice(0, 5).forEach(function (item, index) {
            var y = 34 + index * 24;
            var share = Math.round((Number(item.value) / total) * 100);
            svg += '<rect x="176" y="' + (y - 9) + '" width="10" height="10" rx="3" fill="' + PALETTE[index % PALETTE.length] + '"></rect>';
            svg += '<text x="192" y="' + y + '" font-size="10.5" fill="currentColor">' + ui.esc(item.label) + '</text>';
            svg += '<text x="312" y="' + y + '" font-size="10.5" text-anchor="end" fill="currentColor" fill-opacity="0.7">' +
                ui.digits(share) + '٪</text>';
        });

        svg += '</svg>';
        element.innerHTML = svg;
    }

    App.charts = { line: line, bar: bar, donut: donut };
})();
