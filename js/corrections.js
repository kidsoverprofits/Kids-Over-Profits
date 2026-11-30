/* /corrections/ for admins: Hide from readers / Show to readers on each row (POST kop/v1/corrections/hide). */
(function () {
    'use strict';
    var cfg = window.KOP_CORRECTIONS || {};
    if (!cfg.hideUrl) return;
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('button.kop-cx-hide') : null;
        if (!btn) return;
        var hide = btn.getAttribute('data-hidden') !== '1';
        btn.disabled = true;
        fetch(cfg.hideUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
            body: JSON.stringify({ id: Number(btn.getAttribute('data-id')), hidden: hide })
        }).then(function (r) { return r.json(); }).then(function (res) {
            btn.disabled = false;
            if (!res || !res.ok) { btn.textContent = 'Could not change it; try again'; return; }
            btn.setAttribute('data-hidden', hide ? '1' : '0');
            btn.textContent = hide ? 'Show to readers' : 'Hide from readers';
            var item = btn.closest('.kop-cx-item');
            if (item) item.classList.toggle('is-hidden', hide);
        }).catch(function () {
            btn.disabled = false;
            btn.textContent = 'Could not change it; try again';
        });
    });
})();
