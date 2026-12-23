/** Submit the AI tab's explicit changes through the Core AJAX action. */
(() => {
    'use strict';
    const root = document.getElementById('hws-ai');
    if (!root) return;
    const secret = root.querySelector('[data-secret]');
    let busy = false;

    /** Remove the only visible copy before navigation or another request. */
    function dismiss() {
        if (!secret) return;
        secret.querySelector('output').textContent = '';
        secret.hidden = true;
    }

    /** Reveal and validate the destination only on explicit opt-in. */
    function recipient() {
        const send = root.querySelector('[name="send"]');
        if (!send) return;
        root.querySelector('[data-recipient]').hidden = !send.checked;
        root.querySelector('[name="recipient"]').disabled = !send.checked;
    }

    /** Use 144 bits of browser entropy without putting the password in a URL or storage. */
    function generate(form) {
        const bytes = crypto.getRandomValues(new Uint8Array(18));
        form.elements.password.value = btoa(String.fromCharCode(...bytes));
        form.querySelector('[role="status"]').textContent = 'Password generated. It will appear once after creation.';
    }

    /** Serialize requests and preserve validation errors for correction without a refresh. */
    async function save(event) {
        event.preventDefault();
        const form = event.target;
        if (busy || !form.reportValidity()) return;
        const values = new FormData(form);
        const operation = values.get('operation');
        if (operation === 'delete' && !window.confirm('Delete this AI role and its entire history?')) return;
        if (operation === 'restore' && !window.confirm('Apply this earlier file as a new revision?')) return;
        if (operation === 'user') values.set('revision', form.elements.role.selectedOptions[0].dataset.revision);
        values.set('action', 'hws_base_tools_ai_save');
        values.set('nonce', root.dataset.nonce);
        const status = form.querySelector('[role="status"]');
        const button = form.querySelector('[data-save-ai]');
        dismiss();
        busy = true;
        button.disabled = true;
        status.textContent = 'Saving…';
        try {
            const reply = await fetch(window.ajaxurl, {method: 'POST', body: values, credentials: 'same-origin', cache: 'no-store'});
            const payload = await reply.json();
            status.textContent = payload.data?.message || 'Request refused. Refresh and review the current role.';
            if (!payload.success) {
                status.focus();
                return;
            }
            if (operation === 'user') {
                secret.querySelector('output').textContent = values.get('password');
                secret.hidden = false;
                form.reset();
                recipient();
                status.focus();
            } else {
                window.location.assign(root.dataset.url);
            }
        } catch {
            status.textContent = 'Could not confirm the result. Check activity before trying again.';
            status.focus();
        } finally {
            values.delete('password');
            button.disabled = false;
            busy = false;
        }
    }

    /** Delegate clicks to the active form so history entries need no separate scripts. */
    function click(event) {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-save-ai')) button.form.requestSubmit();
        if (button.hasAttribute('data-generate-ai')) generate(button.form);
        if (button.hasAttribute('data-dismiss')) dismiss();
    }

    root.addEventListener('submit', save);
    root.addEventListener('click', click);
    root.addEventListener('change', recipient);
    window.addEventListener('pagehide', dismiss);
    recipient();
})();
