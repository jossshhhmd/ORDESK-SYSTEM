// V2.1092 Accounting view: confirm popup for [data-ask] forms and the cut-off date popup.
(function () {
    var ask = document.getElementById('odav-ask'), cut = document.getElementById('odav-cut'), pending = null, clicked = null;
    if (ask) {
        // capture phase: runs before the page's own submit handler, which skips prevented submits
        document.addEventListener('submit', function (e) {
            var f = e.target, s = e.submitter && e.submitter.hasAttribute('data-ask') ? e.submitter : f; // a button may bring its own wording
            if (!s.hasAttribute('data-ask') || f.dataset.ok === '1') return;
            e.preventDefault();
            pending = f; clicked = e.submitter;
            ask.querySelector('[data-t]').textContent = s.getAttribute('data-ask');
            ask.querySelector('[data-m]').innerHTML = s.getAttribute('data-msg'); // escaped on the server
            var y = ask.querySelector('[data-y]');
            y.textContent = s.getAttribute('data-yes');
            y.className = 'odav-b ' + (s.getAttribute('data-kind') === 'warn' ? 'odav-b-warn' : 'odav-b-main');
            ask.showModal();
        }, true);
        ask.querySelector('[data-y]').addEventListener('click', function () {
            var f = pending;
            ask.close();
            if (!f) return;
            f.dataset.ok = '1';
            f.requestSubmit(clicked); // keeps the button's name (note_only)
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-cut]');
        if (b && cut) {
            cut.querySelector('[data-t]').textContent = 'Move ' + b.getAttribute('data-no') + ' to the next processing day?';
            cut.querySelector('[name="approval_id"]').value = b.getAttribute('data-cut');
            cut.querySelector('[name="cutoff_date"]').value = b.getAttribute('data-date');
            cut.showModal();
        }
        var c = e.target.closest('[data-close]');
        if (c) c.closest('dialog').close();
    });
})();
