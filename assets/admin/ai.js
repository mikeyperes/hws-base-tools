/** Run the AI tab: check the forms, save through the Core AJAX action and show each result beside its form. */
(() => {
    'use strict';
    const root = document.getElementById('hws-ai');
    if (!root) return;
    const secret = root.querySelector('[data-secret]');
    const notice = window.HexaWpCoreDynamicNotice;
    const working = window.HexaWpCoreDynamicButton;
    const carried = 'hws-ai-result';
    let busy = false;

    /** Clear the only visible copy of the password. */
    function forget() {
        if (!secret) return;
        secret.querySelector('[data-password]').textContent = '';
        secret.querySelector('[data-hpc-copy]').setAttribute('data-hpc-copy', '');
        secret.hidden = true;
    }

    /** Write problems under one field, one per line, and tie them to it for screen readers. */
    function mark(form, name, lines) {
        const field = form.querySelector(`[data-field="${name}"]`);
        if (!field) return null;
        const list = field.querySelector('.hws-ai-errors');
        const control = field.querySelector('input, select');
        list.replaceChildren(...lines.map((line) => Object.assign(document.createElement('li'), {textContent: line})));
        list.hidden = !lines.length;
        if (lines.length) control.setAttribute('aria-invalid', 'true');
        else control.removeAttribute('aria-invalid');
        return control;
    }

    /** Remove earlier results before a new attempt. */
    function clean(form) {
        form.querySelectorAll('[data-field]').forEach((field) => mark(form, field.dataset.field, []));
        notice.hide(form.querySelector('[data-hpc-dynamic-notice]'));
    }

    /** Use the browser's own checks and wording, shown under the fields. */
    function valid(form) {
        const wrong = [...form.elements].filter((control) => control.name && control.willValidate && !control.checkValidity());
        wrong.forEach((control) => mark(form, control.name, [control.validationMessage]));
        if (wrong.length) wrong[0].focus();
        return !wrong.length;
    }

    /** Reveal the delivery address only after an explicit choice. */
    function recipient() {
        const send = root.querySelector('[name="send"]');
        if (!send) return;
        root.querySelector('[data-recipient]').hidden = !send.checked;
        root.querySelector('[name="recipient"]').disabled = !send.checked;
    }

    /** Show or hide the typed password, and say which on the button. */
    function reveal(form, show) {
        const button = form.querySelector('[data-show-ai]');
        form.elements.password.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.textContent = show ? 'Hide password' : 'Show password';
    }

    /** Use 144 bits of browser randomness without putting the password in an address or in storage. */
    function generate(button) {
        const bytes = crypto.getRandomValues(new Uint8Array(18));
        button.form.elements.password.value = btoa(String.fromCharCode(...bytes));
        mark(button.form, 'password', []);
        working.success(button, 'Password generated');
    }

    /** Put the new account's details on screen once, in place of the form. */
    function present(form, values, data) {
        const mail = {sent: `The sign-in details were handed to the mail system for ${values.get('recipient')}.`,
            failed: 'The account exists, but the email was not sent. Copy the password from here.'}[data.mail] || '';
        secret.querySelector('[data-mail]').textContent = mail;
        secret.querySelector('[data-mail]').hidden = !mail;
        secret.querySelector('[data-login]').textContent = data.login;
        secret.querySelector('[data-password]').textContent = values.get('password');
        secret.querySelector('[data-hpc-copy]').setAttribute('data-hpc-copy', values.get('password'));
        form.reset();
        reveal(form, false);
        recipient();
        form.hidden = true;
        secret.hidden = false;
        secret.focus();
    }

    /** Reload with the result carried over and the saved part open. */
    function reload(title, open) {
        try {
            sessionStorage.setItem(carried, title);
        } catch { /* The page still shows the saved state without the message. */ }
        const url = new URL(root.dataset.url);
        url.searchParams.set('hpc_open', open);
        window.location.assign(url);
    }

    /** Place a refusal under its field, or above the button when it concerns the whole form. */
    function refuse(form, data) {
        const lines = data?.errors || [];
        const control = data?.field ? mark(form, data.field, lines) : null;
        const count = lines.length === 1 ? '1 problem' : `${lines.length} problems`;
        notice.error(form.querySelector('[data-hpc-dynamic-notice]'), 'Nothing was saved',
            control ? `Fix ${count} above and try again.` : data?.message || 'The request was refused. Reload the page and try again.');
        if (control) control.focus();
    }

    /** Send one change at a time and keep the form filled in when it is refused. */
    async function save(event) {
        event.preventDefault();
        const form = event.target;
        if (busy) return;
        clean(form);
        if (!valid(form)) return;
        const values = new FormData(form);
        const operation = values.get('operation');
        if (operation === 'delete' && !window.confirm('Delete this AI role and all its versions? This cannot be undone.')) return;
        if (operation === 'user') values.set('revision', form.elements.role.selectedOptions[0].dataset.revision);
        values.set('action', 'hws_base_tools_ai_save');
        values.set('nonce', root.dataset.nonce);
        const button = form.querySelector('[data-save-ai]');
        busy = true;
        working.start(button);
        try {
            const reply = await fetch(window.ajaxurl, {method: 'POST', body: values, credentials: 'same-origin', cache: 'no-store'});
            const payload = await reply.json();
            if (!payload.success) refuse(form, payload.data);
            else if (operation === 'user') present(form, values, payload.data);
            else reload({enable: 'AI Administrator is ready. Review its rules before creating a user.', create: 'Role created. Open it to check what it can do, then create its user.', edit: 'Role saved.',
                restore: 'Earlier version restored.', delete: 'Role deleted.'}[operation],
            operation === 'delete' ? 'none' : `ai-role-${payload.data.role.replaceAll('_', '-')}`);
        } catch {
            notice.warning(form.querySelector('[data-hpc-dynamic-notice]'), 'No clear answer from the site', 'Reload the page and check Activity before you try again.');
        } finally {
            values.delete('password');
            working.reset(button);
            busy = false;
        }
    }

    /** Open the fold a link points at before the browser scrolls to it. */
    function follow(event, link) {
        const target = document.getElementById(link.hash.slice(1));
        if (!target || !root.contains(target)) return;
        event.preventDefault();
        const fold = target.querySelector('details');
        if (fold && !target.querySelector('.hpc-card')) fold.open = true;
        target.scrollIntoView({block: 'start'});
        (fold ? fold.querySelector('summary') : target).focus({preventScroll: true});
    }

    /** Delegate clicks, so every role's forms work without their own scripts. */
    function click(event) {
        const link = event.target.closest('a[href^="#"]');
        if (link) follow(event, link);
        const button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-save-ai')) button.form.requestSubmit();
        if (button.hasAttribute('data-generate-ai')) generate(button);
        if (button.hasAttribute('data-show-ai')) reveal(button.form, button.form.elements.password.type === 'password');
        if (button.hasAttribute('data-dismiss')) {
            forget();
            reload('User created.', 'none');
        }
    }

    /** Show the result of the change that caused this page load. */
    function arrive() {
        let title = '';
        try {
            title = sessionStorage.getItem(carried) || '';
            sessionStorage.removeItem(carried);
        } catch { /* Storage is optional. */ }
        if (title) notice.success('#hws-ai-result', title, '');
    }

    root.addEventListener('submit', save);
    root.addEventListener('click', click);
    root.addEventListener('change', (event) => {
        if (event.target.name === 'send') recipient();
    });
    window.addEventListener('pagehide', forget);
    recipient();
    arrive();
})();
