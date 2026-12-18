(function () {
    'use strict';

    function cssColor(name, fallback) {
        var value = getComputedStyle(document.documentElement).getPropertyValue('--bs-' + name).trim();
        return value || fallback;
    }

    var COLORS = {
        danger: cssColor('danger', '#f06548'),
        warning: cssColor('warning', '#f7b84b'),
        success: cssColor('success', '#0ab39c'),
        info: cssColor('info', '#299cdb'),
        primary: cssColor('primary', '#405189')
    };

    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (el) {
        el.addEventListener('click', function () {
            document.body.classList.toggle('ws-sidebar-open');
        });
    });

    // Scroll box exactly N rows tall: header + first N body rows, measured (row heights vary).
    function fitVisibleRows() {
        document.querySelectorAll('[data-visible-rows]').forEach(function (box) {
            var rows = box.querySelectorAll('tbody > tr:not(.d-none)');
            var limit = parseInt(box.dataset.visibleRows, 10);
            if (rows.length <= limit) {
                box.style.maxHeight = '';
                return;
            }
            var head = box.querySelector('thead');
            var height = head ? head.offsetHeight : 0;
            for (var i = 0; i < limit; i++) height += rows[i].offsetHeight;
            box.style.maxHeight = height + 'px';
        });
    }
    fitVisibleRows();
    window.addEventListener('load', fitVisibleRows);
    window.addEventListener('resize', fitVisibleRows);

    function readJson(id) {
        var el = document.getElementById(id);
        return el ? JSON.parse(el.textContent) : null;
    }

    function renderChart(id, options) {
        var el = document.getElementById(id);
        if (el && window.ApexCharts) {
            new ApexCharts(el, options).render();
        }
    }

    var trend = readJson('scan-trend-data');
    if (trend) {
        // Whole-number ticks only: scan counts are integers.
        var dayTotals = trend.categories.map(function (_, i) {
            return trend.series.reduce(function (sum, s) { return sum + s.data[i]; }, 0);
        });
        var maxTotal = Math.max(1, Math.max.apply(null, dayTotals));
        var ticks = Math.min(maxTotal, 5);
        var yMax = Math.ceil(maxTotal / ticks) * ticks;

        renderChart('scan-trend-chart', {
            chart: { type: 'bar', height: 320, stacked: true, toolbar: { show: false }, animations: { enabled: false } },
            series: trend.series,
            xaxis: { categories: trend.categories },
            yaxis: { min: 0, max: yMax, tickAmount: ticks, labels: { formatter: function (v) { return Math.round(v); } } },
            colors: [COLORS.danger, COLORS.warning, COLORS.success],
            plotOptions: { bar: { columnWidth: '45%', borderRadius: 3 } },
            dataLabels: { enabled: false },
            legend: { position: 'top', horizontalAlign: 'right' }
        });
    }

    var donut = readJson('status-donut-data');
    if (donut) {
        renderChart('status-donut-chart', {
            chart: { type: 'donut', height: 300 },
            series: donut.series,
            labels: donut.labels,
            colors: [COLORS.danger, COLORS.warning, COLORS.success],
            legend: { position: 'bottom' },
            dataLabels: { dropShadow: { enabled: false } },
            plotOptions: { pie: { donut: { size: '72%', labels: { show: true, total: { show: true, label: 'Total PC' } } } } }
        });
    }

    var computerTrend = readJson('computer-trend-data');
    if (computerTrend) {
        renderChart('computer-trend-chart', {
            chart: { type: 'line', height: 320, toolbar: { show: false }, animations: { enabled: false } },
            series: computerTrend.series,
            xaxis: { categories: computerTrend.categories },
            yaxis: { min: 0, max: 100, labels: { formatter: function (v) { return Math.round(v) + '%'; } } },
            colors: [COLORS.info, COLORS.primary, COLORS.warning],
            stroke: { width: 2, curve: 'smooth' },
            markers: { size: 3 },
            legend: { position: 'top' }
        });
    }

    document.querySelectorAll('.table-clickable tbody tr[data-href]').forEach(function (row) {
        row.addEventListener('click', function (event) {
            if (event.target.closest('a, button')) return;
            window.location.href = row.dataset.href;
        });
    });

    var table = document.getElementById('computer-table');
    if (!table) return;

    var search = document.getElementById('computer-search');
    var filterButtons = document.querySelectorAll('[data-filter-status]');
    var activeStatus = '';

    function applyFilter() {
        var term = search.value.trim().toLowerCase();
        table.querySelectorAll('tbody tr[data-status]').forEach(function (row) {
            var matchesStatus = !activeStatus || row.dataset.status === activeStatus;
            var matchesTerm = !term || row.dataset.search.indexOf(term) !== -1;
            row.classList.toggle('d-none', !(matchesStatus && matchesTerm));
        });
        fitVisibleRows();
    }

    search.addEventListener('input', applyFilter);
    filterButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            filterButtons.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            activeStatus = btn.dataset.filterStatus;
            applyFilter();
        });
    });
})();
