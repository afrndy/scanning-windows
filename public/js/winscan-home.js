(function () {
    'use strict';

    var POLL_MS = 3000;
    var STORAGE_KEY = 'winscan.session';
    var STATUS_COLORS = { problem: 'danger', warning: 'warning', ok: 'success' };

    var button = document.getElementById('scan-now');
    var progressCard = document.getElementById('scan-progress');
    var progressBar = document.getElementById('progress-bar');
    var statusBadge = document.getElementById('session-status');
    var errorBox = document.getElementById('scan-error');
    var redownload = document.getElementById('redownload');
    var resultBox = document.getElementById('scan-result');
    var cancelButton = document.getElementById('scan-cancel');

    var pollTimer = null;
    var tickTimer = null;
    var startedAt = null;
    var current = null;
    // Bumped on cancel so a session request still in flight is ignored when it returns.
    var runId = 0;

    function setScanning(scanning) {
        button.disabled = scanning;
        cancelButton.classList.toggle('d-none', !scanning);
    }

    function storage(action, value) {
        try {
            if (action === 'get') return JSON.parse(window.localStorage.getItem(STORAGE_KEY));
            if (action === 'set') window.localStorage.setItem(STORAGE_KEY, JSON.stringify(value));
            if (action === 'clear') window.localStorage.removeItem(STORAGE_KEY);
        } catch (e) {
            return null;
        }
        return null;
    }

    function setProgress(pct, animated) {
        progressBar.style.width = pct + '%';
        progressBar.setAttribute('aria-valuenow', pct);
        progressBar.textContent = pct + '%';
        progressBar.classList.toggle('progress-bar-animated', animated);
    }

    function markStep(step, state) {
        var item = document.querySelector('#progress-steps [data-step="' + step + '"]');
        var icon = item.querySelector('i');
        var icons = {
            done: 'ri-checkbox-circle-fill text-success',
            active: 'ri-loader-4-line text-primary spin',
            failed: 'ri-close-circle-fill text-danger',
            idle: 'ri-checkbox-blank-circle-line'
        };
        icon.className = icons[state] + ' align-middle me-2';
    }

    function setBadge(el, text, color) {
        el.textContent = text;
        el.className = 'badge bg-' + color + '-subtle text-' + color + ' ' + (el.id === 'result-status' ? 'fs-14' : 'fs-12');
    }

    function showError(message) {
        errorBox.textContent = message;
        errorBox.classList.remove('d-none');
    }

    function stopTimers() {
        clearInterval(pollTimer);
        clearInterval(tickTimer);
        pollTimer = tickTimer = null;
    }

    function downloadLauncher(url) {
        var link = document.createElement('a');
        link.href = url;
        link.rel = 'noopener';
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    function startPolling(session) {
        current = session;
        startedAt = startedAt || Date.now();
        progressCard.classList.remove('d-none');
        resultBox.classList.add('d-none');
        errorBox.classList.add('d-none');
        redownload.classList.remove('d-none');

        document.getElementById('session-id').textContent = session.session_id;
        document.getElementById('launcher-name').textContent = 'WinScan-' + session.session_id.substring(0, 8) + '.cmd';
        document.getElementById('expires-at').textContent = new Date(session.expires_at).toLocaleTimeString('id-ID');

        markStep('session', 'done');
        markStep('download', 'done');
        markStep('run', 'active');
        markStep('done', 'idle');
        setProgress(50, true);
        setBadge(statusBadge, 'PENDING', 'info');

        stopTimers();
        tickTimer = setInterval(function () {
            document.getElementById('elapsed').textContent = Math.round((Date.now() - startedAt) / 1000);
        }, 1000);
        pollTimer = setInterval(poll, POLL_MS);
        poll();
    }

    function poll() {
        var session = current;
        fetch(session.status_url, { headers: { Accept: 'application/json' } })
            .then(function (response) {
                if (!response.ok) throw new Error('Server membalas HTTP ' + response.status);
                return response.json();
            })
            .then(function (data) {
                if (session !== current) return;
                if (data.status === 'completed') {
                    finish(data.result);
                } else if (data.status === 'expired') {
                    stopTimers();
                    storage('clear');
                    markStep('run', 'failed');
                    setProgress(100, false);
                    setBadge(statusBadge, 'EXPIRED', 'danger');
                    showError('Sesi kedaluwarsa sebelum hasil diterima. Klik Scan Now untuk mencoba lagi.');
                    setScanning(false);
                }
            })
            .catch(function (error) {
                if (session !== current) return;
                showError('Gagal mengecek status: ' + error.message + '. Mencoba lagi...');
            });
    }

    function finish(result) {
        stopTimers();
        storage('clear');
        errorBox.classList.add('d-none');
        markStep('run', 'done');
        markStep('done', 'done');
        setProgress(100, false);
        setBadge(statusBadge, 'COMPLETED', 'success');
        setScanning(false);
        renderResult(result);
    }

    function renderList(id, items, emptyText) {
        var list = document.getElementById(id);
        list.replaceChildren();
        (items.length ? items : [emptyText]).forEach(function (text) {
            var li = document.createElement('li');
            li.className = 'list-group-item' + (items.length ? '' : ' text-muted');
            li.textContent = text;
            list.appendChild(li);
        });
    }

    function metricCard(label, value, icon, color) {
        var col = document.createElement('div');
        col.className = 'col-6 col-lg-3';
        var card = document.createElement('div');
        card.className = 'card card-animate';
        var body = document.createElement('div');
        body.className = 'card-body d-flex justify-content-between align-items-center';
        var text = document.createElement('div');
        var p = document.createElement('p');
        p.className = 'fw-medium text-muted mb-0';
        p.textContent = label;
        var h = document.createElement('h4');
        h.className = 'mt-2 mb-0 fw-semibold';
        h.textContent = value;
        text.append(p, h);
        var avatar = document.createElement('div');
        avatar.className = 'avatar-sm flex-shrink-0';
        var span = document.createElement('span');
        span.className = 'avatar-title bg-' + color + '-subtle text-' + color + ' rounded-circle fs-3';
        var i = document.createElement('i');
        i.className = icon;
        span.appendChild(i);
        avatar.appendChild(span);
        body.append(text, avatar);
        card.appendChild(body);
        col.appendChild(card);
        return col;
    }

    function fmt(value, suffix) {
        return value === null || value === undefined ? '-' : Number(value).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + suffix;
    }

    function renderResult(result) {
        var m = result.metrics;
        document.getElementById('result-hostname').textContent = result.hostname;
        document.getElementById('result-ip').textContent = result.ip_address || 'IP tidak terdeteksi';
        document.getElementById('result-os').textContent = result.os_caption || '-';
        document.getElementById('result-time').textContent = new Date(result.scanned_at).toLocaleString('id-ID');
        setBadge(document.getElementById('result-status'), result.status_label, STATUS_COLORS[result.status]);

        var metrics = document.getElementById('result-metrics');
        metrics.replaceChildren(
            metricCard('CPU', fmt(m.cpu_load_pct, '%'), 'ri-cpu-line', 'info'),
            metricCard('RAM terpakai', fmt(m.used_ram_pct, '%'), 'ri-database-2-line', 'primary'),
            metricCard('Sisa drive C:', fmt(m.c_drive_free_gb, ' GB'), 'ri-hard-drive-2-line', 'warning'),
            metricCard('Uptime', fmt(m.uptime_hours === null ? null : m.uptime_hours / 24, ' hari'), 'ri-time-line', 'success')
        );

        renderList('result-problems', result.problems, 'Tidak ada problem.');
        renderList('result-warnings', result.warnings, 'Tidak ada warning.');
        renderList('result-recommendations', result.recommendations, 'PC dalam kondisi baik.');
        resultBox.classList.remove('d-none');
    }

    button.addEventListener('click', function () {
        var thisRun = ++runId;
        setScanning(true);
        startedAt = Date.now();
        progressCard.classList.remove('d-none');
        errorBox.classList.add('d-none');
        markStep('session', 'active');
        setProgress(10, true);

        fetch(button.dataset.sessionUrl, {
            method: 'POST',
            headers: { Accept: 'application/json' }
        })
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            })
            .then(function (session) {
                if (thisRun !== runId) return;
                storage('set', session);
                setProgress(25, true);
                downloadLauncher(session.script_url);
                startPolling(session);
            })
            .catch(function (error) {
                if (thisRun !== runId) return;
                markStep('session', 'failed');
                setProgress(0, false);
                showError('Gagal membuat sesi scan: ' + error.message);
                setScanning(false);
            });
    });

    cancelButton.addEventListener('click', function () {
        if (!window.confirm('Batalkan scan ini? Hasil scan yang sedang berjalan tidak akan ditampilkan.')) return;
        runId++;
        stopTimers();
        storage('clear');
        current = null;
        startedAt = null;
        progressCard.classList.add('d-none');
        errorBox.classList.add('d-none');
        redownload.classList.add('d-none');
        setProgress(0, false);
        setScanning(false);
    });

    redownload.addEventListener('click', function (event) {
        event.preventDefault();
        if (current) downloadLauncher(current.script_url);
    });

    var saved = storage('get');
    if (saved && saved.session_id && new Date(saved.expires_at) > new Date()) {
        setScanning(true);
        startPolling(saved);
    }
})();

(function () {
    'use strict';

    // "Install Semua": keep the count in the button in step with the ticked apps.
    var form = document.getElementById('install-all-form');
    if (!form) return;

    var button = document.getElementById('install-all-button');
    var count = document.getElementById('install-all-count');
    var boxes = form.querySelectorAll('input[name="apps[]"]');

    var selectAll = document.getElementById('install-select-all');

    function update() {
        var ticked = Array.prototype.filter.call(boxes, function (box) { return box.checked; }).length;
        count.textContent = ticked;
        button.disabled = ticked === 0;
        selectAll.checked = ticked === boxes.length;
        selectAll.indeterminate = ticked > 0 && ticked < boxes.length;
    }

    boxes.forEach(function (box) { box.addEventListener('change', update); });
    selectAll.addEventListener('change', function () {
        boxes.forEach(function (box) { box.checked = selectAll.checked; });
        update();
    });
    update();
    // Back/forward or reload can restore old tick states after this script ran: re-sync then.
    window.addEventListener('pageshow', update);

    // Card grid: show the first N rows of cards, scroll the rest. Rows depend on screen width, so measure.
    var grid = document.getElementById('installer-grid');

    function fitGridRows() {
        var limit = parseInt(grid.dataset.visibleGridRows, 10);
        var rowTops = [];
        var height = 0;

        // offsetTop is relative to the grid (position-relative), so scrolling does not change it.
        Array.prototype.forEach.call(grid.querySelectorAll('.row > *'), function (col) {
            if (rowTops.indexOf(col.offsetTop) === -1) rowTops.push(col.offsetTop);
            if (rowTops.indexOf(col.offsetTop) < limit) height = Math.max(height, col.offsetTop + col.offsetHeight);
        });

        grid.style.maxHeight = rowTops.length > limit ? Math.ceil(height) + 'px' : '';
    }

    fitGridRows();
    window.addEventListener('load', fitGridRows);
    window.addEventListener('resize', fitGridRows);
})();