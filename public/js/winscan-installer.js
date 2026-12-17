(function () {
    'use strict';

    var form = document.getElementById('installer-form');
    if (!form) return;

    var submitButton = document.getElementById('installer-submit');
    var progressBox = document.getElementById('upload-progress');
    var progressBar = progressBox.querySelector('.progress-bar');
    var progressText = document.getElementById('upload-progress-text');
    var modalEl = document.getElementById('installer-error-modal');
    var modal = new bootstrap.Modal(modalEl);
    var maxBytes = parseInt(form.dataset.maxBytes, 10) || 0;
    var maxLabel = form.dataset.maxLabel;

    function formatBytes(bytes) {
        var units = ['B', 'KB', 'MB', 'GB'];
        var i = 0;
        while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++; }
        return (i === 0 ? bytes : bytes.toFixed(1)) + ' ' + units[i];
    }

    function showError(message, items, hint) {
        document.getElementById('installer-error-message').textContent = message;
        var list = document.getElementById('installer-error-list');
        list.innerHTML = '';
        (items || []).forEach(function (text) {
            var li = document.createElement('li');
            li.textContent = text;
            list.appendChild(li);
        });
        list.classList.toggle('d-none', !items || items.length === 0);
        document.getElementById('installer-error-hint').textContent = hint || '';
        modal.show();
    }

    function setBusy(busy) {
        submitButton.disabled = busy;
        progressBox.classList.toggle('d-none', !busy);
        if (busy) setProgress(0);
    }

    function setProgress(pct) {
        progressBar.style.width = pct + '%';
        progressBar.textContent = pct + '%';
    }

    function clearFieldErrors() {
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('.invalid-feedback[data-js]').forEach(function (el) { el.remove(); });
    }

    function markFieldErrors(errors) {
        Object.keys(errors).forEach(function (field) {
            var input = form.querySelector('[name="' + (field === 'slug' ? 'name' : field) + '"]:not([type=hidden])');
            if (!input) return;
            input.classList.add('is-invalid');
            var feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.dataset.js = '1';
            feedback.textContent = errors[field][0];
            input.insertAdjacentElement('afterend', feedback);
        });
    }

    function parseJson(xhr) {
        try { return JSON.parse(xhr.responseText); } catch (e) { return null; }
    }

    function handleResponse(xhr) {
        var data = parseJson(xhr);

        if (xhr.status >= 200 && xhr.status < 300 && data && data.redirect) {
            window.location.href = data.redirect;
            return;
        }

        setBusy(false);

        if (xhr.status === 422 && data && data.errors) {
            markFieldErrors(data.errors);
            var messages = [];
            Object.keys(data.errors).forEach(function (field) { messages = messages.concat(data.errors[field]); });
            showError('Ada isian yang belum benar:', messages);
        } else if (xhr.status === 413) {
            showError('File terlalu besar untuk server.', [],
                'Batas yang terbaca: ' + maxLabel + '. Bila masih ditolak, batas web server (nginx client_max_body_size) lebih kecil. Docker: jalankan docker compose up -d --build.');
        } else if (xhr.status === 419) {
            showError('Sesi login kedaluwarsa.', [], 'Muat ulang halaman (F5), lalu coba lagi.');
        } else if (xhr.status === 401) {
            showError('Anda sudah logout.', [], 'Login lagi di /admin, lalu coba lagi.');
        } else if (xhr.status >= 500) {
            showError('Server error (kode ' + xhr.status + ').', data && data.message ? [data.message] : [],
                'Lihat log server: docker compose logs app --tail 50');
        } else {
            showError('Server memberi jawaban tak terduga (kode ' + xhr.status + ').', data && data.message ? [data.message] : []);
        }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearFieldErrors();

        var fileInput = form.querySelector('input[type=file]');
        var file = fileInput.files[0];

        if (file && maxBytes > 0 && file.size > maxBytes) {
            showError('File terlalu besar: ' + formatBytes(file.size) + '.', [],
                'Batas upload server saat ini ' + maxLabel + '. Naikkan INSTALLER_MAX_UPLOAD_MB atau batas PHP/nginx, lalu coba lagi.');
            return;
        }

        var xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        var stalled = false;
        var stallTimer = null;
        var stallSeconds = 45;

        function resetStallTimer() {
            clearTimeout(stallTimer);
            stallTimer = setTimeout(function () {
                stalled = true;
                xhr.abort();
            }, stallSeconds * 1000);
        }

        function stopStallTimer() {
            clearTimeout(stallTimer);
        }

        xhr.upload.addEventListener('progress', function (e) {
            resetStallTimer();
            if (!e.lengthComputable) return;
            var pct = Math.floor(e.loaded / e.total * 100);
            setProgress(pct);
            progressText.textContent = 'Mengunggah ' + formatBytes(e.loaded) + ' dari ' + formatBytes(e.total) + ' ...';
        });
        xhr.upload.addEventListener('load', function () {
            stopStallTimer();
            setProgress(100);
            progressText.textContent = 'Upload selesai. Server sedang menyimpan dan menghitung SHA-256 ...';
        });

        xhr.addEventListener('load', function () { stopStallTimer(); handleResponse(xhr); });
        xhr.addEventListener('error', function () {
            stopStallTimer();
            setBusy(false);
            showError('Koneksi ke server terputus saat upload.', [],
                'Penyebab umum: firewall/antivirus jaringan memblokir upload file .exe/.msi (minta pengecualian ke admin jaringan, atau upload dari PC di jaringan yang sama dengan server), file melebihi batas web server (nginx client_max_body_size), timeout, atau jaringan putus.');
        });
        xhr.addEventListener('abort', function () {
            stopStallTimer();
            setBusy(false);
            if (stalled) {
                showError('Upload macet: server berhenti menerima data selama ' + stallSeconds + ' detik.', [],
                    'Penyebab umum: firewall jaringan memblokir upload file .exe/.msi, atau web server menolak file besar (nginx client_max_body_size). Minta pengecualian ke admin jaringan untuk alamat server ini.');
            }
        });

        setBusy(true);
        resetStallTimer();
        xhr.send(new FormData(form));
    });
})();
