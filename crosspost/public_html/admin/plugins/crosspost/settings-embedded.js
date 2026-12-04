/* Cross-Post connection settings inside Geeklog's configuration screen (one panel per service tab).
   Each panel lives in a Shadow DOM, so its forms and secrets never join Geeklog's surrounding settings form. */
(() => {
    const hosts = Array.from(document.querySelectorAll('.cp-settings-panel'));
    if (!hosts.length && location.hash === '#crosspost') {
        const group = document.forms.namedItem('group');
        if (group && group.elements.namedItem('conf_group')) {
            history.replaceState(null, '', location.pathname + location.search);
            group.elements.namedItem('conf_group').value = 'crosspost'; group.submit();
        }
        return;
    }
    const nativeSave = document.getElementById('save_changes');
    const font = nativeSave ? getComputedStyle(nativeSave).font : '';
    hosts.forEach(host => {
        if (host.shadowRoot) return;
        const root = host.attachShadow({mode: 'open'});
        if (font) host.style.setProperty('--cp-native-button-font', font);
        host.textContent = '';
        const url = new URL(host.dataset.settingsUrl, location.href);
        if (url.origin !== location.origin) return;
        async function load(options) {
            try {
                // Geeklog binds each one-time token to the settings document URL.
                const response = await fetch(url.href, {...options, credentials: 'same-origin', cache: 'no-store', referrer: url.href});
                if (!response.ok) throw new Error('request');
                const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
                const shell = doc.querySelector('main.cp-settings-shell');
                if (!shell) throw new Error('login');
                // Reuse the active Geeklog theme for the rows and buttons.
                const styles = Array.from(document.querySelectorAll('link[rel="stylesheet"]'), link => link.cloneNode());
                const own = doc.querySelector('link[rel="stylesheet"]');
                const native = document.createElement('link');
                native.rel = 'stylesheet'; native.href = own ? new URL(own.getAttribute('href'), url).href : '';
                shell.querySelectorAll('label[for]').forEach(label => {
                    const input = shell.querySelector('#' + label.htmlFor);
                    if (!input) return;
                    const row = document.createElement('div'); row.className = 'config_name';
                    label.before(row); label.classList.add('config_label');
                    input.classList.add('uk-input', 'opt');
                    if (!input.hasAttribute('type')) input.type = 'text';
                    row.append(label, input);
                });
                const bar = document.createElement('div'); bar.className = 'cp-config-buttons';
                shell.querySelectorAll('button').forEach((button, index) => {
                    const form = button.closest('form'); form.id = 'cp-config-form-' + index;
                    button.className = 'uk-button ' + (button.dataset.primary ? 'uk-button-primary' : 'uk-button-default');
                    button.setAttribute('form', form.id);
                    bar.append(button);
                });
                shell.querySelector('#settings').append(bar);
                root.replaceChildren(...styles, native, shell);
                root.querySelectorAll('form').forEach(form => form.addEventListener('submit', async event => {
                    event.preventDefault(); event.stopPropagation();
                    if (form.dataset.sending) return;
                    form.dataset.sending = '1';
                    const data = new FormData(form);
                    root.querySelectorAll('button').forEach(button => { button.disabled = true; });
                    await load({method: 'POST', body: data});
                }));
            } catch (_) {
                root.replaceChildren();
                const error = document.createElement('p');
                error.setAttribute('role', 'alert');
                error.textContent = '接続設定を取得できません。ログイン状態を確認してページを再読み込みしてください。';
                root.append(error);
            }
        }
        load();
    });
})();
