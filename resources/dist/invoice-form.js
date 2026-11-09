/*
 * HashtagCMS Invoice: "New Invoice" form behaviour (item rows + live totals).
 * Loaded with <script src> because the admin's Vue app strips inline scripts. The admin may
 * render the form after this file runs, so it waits for the form to appear.
 */
(function () {
    function init(form) {
        var body = form.querySelector('#items tbody');
        var timer = null;

        function reindex() {
            Array.prototype.forEach.call(body.querySelectorAll('.item-row'), function (row, i) {
                Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (el) {
                    el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']');
                });
            });
        }

        function schedule() { clearTimeout(timer); timer = setTimeout(recalc, 350); }

        function recalc() {
            fetch(form.dataset.previewUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: new FormData(form)
            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); })
              .then(function (res) {
                var err = form.querySelector('#previewError');
                if (!res.ok) { err.textContent = res.json.message || ''; return; }
                err.textContent = '';
                var t = res.json;
                ['gross', 'discount', 'shipping', 'total'].forEach(function (k) {
                    form.querySelector('[data-t="' + k + '"]').textContent = t[k];
                });
                var rows = form.querySelector('#taxRows');
                rows.innerHTML = '';
                t.taxes.forEach(function (x) {
                    var d = document.createElement('div');
                    d.className = 'line';
                    var a = document.createElement('span'); a.textContent = x.label;
                    var b = document.createElement('b'); b.textContent = x.amount;
                    d.appendChild(a); d.appendChild(b); rows.appendChild(d);
                });
                Array.prototype.forEach.call(body.querySelectorAll('.item-row'), function (row, i) {
                    row.querySelector('.line-total').textContent = t.lines[i] || '-';
                });
              }).catch(function () {});
        }

        document.getElementById('addItem').addEventListener('click', function () {
            var rows = body.querySelectorAll('.item-row');
            var copy = rows[rows.length - 1].cloneNode(true);
            Array.prototype.forEach.call(copy.querySelectorAll('input'), function (el) { el.value = el.name.indexOf('[quantity]') > -1 ? '1' : ''; });
            copy.querySelector('.line-total').textContent = '-';
            body.appendChild(copy);
            reindex();
        });

        body.addEventListener('click', function (e) {
            if (e.target.classList.contains('remove-item') && body.querySelectorAll('.item-row').length > 1) {
                e.target.closest('.item-row').remove();
                reindex();
                schedule();
            }
        });

        form.addEventListener('input', function (e) { if (e.target.hasAttribute('data-recalc')) { schedule(); } });
        form.addEventListener('change', function (e) { if (e.target.hasAttribute('data-recalc')) { schedule(); } });
    }

    var tries = 0;
    var wait = setInterval(function () {
        var form = document.getElementById('invoiceForm');
        if (form && !form.dataset.ready) {
            form.dataset.ready = '1';
            clearInterval(wait);
            init(form);
        } else if (++tries > 200) {
            clearInterval(wait);
        }
    }, 50);
})();
