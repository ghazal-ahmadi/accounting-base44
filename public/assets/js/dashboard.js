/**
 * Dashboard charts.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var source = document.getElementById('dashboard-charts');

        if (!source || !window.App || !window.App.charts) {
            return;
        }

        var data;

        try {
            data = JSON.parse(source.textContent);
        } catch (error) {
            return;
        }

        var daily = document.getElementById('chart-daily');

        if (daily && data.daily) {
            window.App.charts.line(daily, {
                labels: data.daily.labels,
                series: [
                    { name: 'فروش', data: data.daily.sales, color: '#1d4ed8' },
                    { name: 'سود', data: data.daily.profit, color: '#0f766e' }
                ]
            });
        }

        var monthly = document.getElementById('chart-monthly');

        if (monthly && data.monthly) {
            window.App.charts.bar(monthly, {
                labels: data.monthly.labels,
                series: [
                    { name: 'فروش', data: data.monthly.sales, color: '#1d4ed8' },
                    { name: 'هزینه', data: data.monthly.expenses, color: '#b91c1c' }
                ]
            });
        }
    });
})();
