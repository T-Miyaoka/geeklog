// Copy buttons of the draft-only targets (Zenn, itch.io, Reddit). Copies the field's current value.
(function () {
    'use strict';
    function copy(field, button) {
        var done = function () {
            var label = button.getAttribute('data-label') || button.textContent;
            button.setAttribute('data-label', label);
            button.textContent = 'コピーしました';
            window.setTimeout(function () { button.textContent = label; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(field.value).then(done, function () { field.select(); });
            return;
        }
        field.focus();
        field.select();
        try { if (document.execCommand('copy')) { done(); } } catch (e) { /* leave the text selected */ }
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('button.cp-copy') : null;
        if (!button) { return; }
        var field = document.getElementById(button.getAttribute('data-copy'));
        if (field) { event.preventDefault(); copy(field, button); }
    });
})();
