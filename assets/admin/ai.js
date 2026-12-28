/** Run the AI tab: check the forms, save through the Core AJAX action and show each result beside its form. */
(() => {
    'use strict';
    const root = document.getElementById('hws-ai');
    if (!root) return;
    const secret = root.querySelector('[data-secret]');
    const notice = window.HexaWpCoreDynamicNotice;
    const working = window.HexaWpCoreDynamicButton;
    const carried = 'hws-ai-result';
    /** The success line each change leaves on the reloaded page. The site's own message is used when it says more. */
    const done = {create: 'Role created. You can now choose it for a user.', edit: 'Role saved.', restore: 'Earlier version restored.', delete: 'Role deleted.', rules: 'Block rules saved. They apply now to every AI user with this role.'};
    let busy = false;
    let opened = 'none';

    /** Write one value of the result on screen, and into the copy button that belongs to it. */
    function put(name, value) {
        secret.querySelectorAll(`[data-value="${name}"]`).forEach((place) => {
            place.value = value;
            place.closest('[data-detail]')?.querySelector('[data-hpc-copy]').setAttribute('data-hpc-copy', value);
        });
    }

    /** Clear the only visible copy of the password and the app key. */
    function forget() {
        if (!secret) return;
        ['message', 'username', 'password'].forEach((name) => put(name, ''));
        secret.hidden = true;
    }

    /** Write problems under one field, one per line, and tie them to it for screen readers. */
    function mark(form, name, lines) {
        const field = form.querySelector(`[data-field="${name}"]`);
        if (!field) return null;
        const list = field.querySelector('.hws-ai-errors');
        const control = field.querySelector('input, select, textarea');
        list.replaceChildren(...lines.map((line) => Object.assign(document.createElement('li'), {textContent: line})));
        list.hidden = !lines.length;
        if (lines.length) control.setAttribute('aria-invalid', 'true');
        else control.removeAttribute('aria-invalid');
        return control;
    }

    /** Remove earlier results before a new attempt. */
    function clean(form) {
        conceal(form);
        form.querySelectorAll('[data-field]').forEach((field) => mark(form, field.dataset.field, []));
        notice.hide(form.querySelector('[data-hpc-dynamic-notice]'));
    }

    /** Name the problem with one field, or nothing. The password follows Hexa WP Core's checklist, the rest the browser's own checks and wording. */
    function problem(control) {
        const password = window.HexaWpCoreStrongPassword.of(control);
        if (password) return password.passes() ? '' : 'This password is not strong enough yet. The list below shows what is missing.';
        return control.validity.valid ? '' : control.validationMessage;
    }

    /** Check every field and show each problem under its field. */
    function valid(form) {
        const wrong = [...form.elements].filter((control) => control.name && control.willValidate && problem(control));
        wrong.forEach((control) => mark(form, control.name, [problem(control)]));
        if (wrong.length) wrong[0].focus();
        return !wrong.length;
    }

    // Summary: Keep a shown problem in step with its field while the person types.
    // Issue: The length message was written once, on pressing the button, so it still said 15 characters after more were typed.
    // Solution: Check the field again on every change and clear the problem once it is gone. A problem the site reported is
    // cleared too, because it described the earlier value.
    // Test: signed-in browser, "Create an AI user", a short password followed by more characters.
    /** Update or remove the problem under the field that just changed. */
    function recheck(control) {
        const form = control.form;
        if (!form || !control.name || !form.querySelector(`[data-field="${control.name}"] .hws-ai-errors:not([hidden])`)) return;
        mark(form, control.name, [problem(control)].filter(Boolean));
        if (!form.querySelector('.hws-ai-errors:not([hidden])')) notice.hide(form.querySelector('[data-hpc-dynamic-notice]'));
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

    /** Let Hexa WP Core fill in a random password that passes, without putting it in an address or in storage. */
    function generate(button) {
        window.HexaWpCoreStrongPassword.of(button.form.elements.password).generate();
        mark(button.form, 'password', []);
        working.success(button, 'Password generated');
    }

    /** Name the row of an account in the page address. */
    function row(data) {
        return `ai-user-${data.user}`;
    }

    /** Put the result on screen once, in place of the form that made it. The password comes from the form, because the site does not send it back. */
    function present(form, values, data) {
        const password = values.get('password') || '';
        secret.dataset.kind = data.kind;
        // Only a new account comes with a password. A key made for an existing user has none.
        secret.querySelectorAll('[data-made]').forEach((title) => { title.hidden = title.dataset.made !== (password ? 'user' : 'key'); });
        secret.querySelectorAll('[data-mail]').forEach((line) => { line.hidden = line.dataset.mail !== data.mail; });
        // The site only adds a message when the account was made without the app key that was asked for.
        const note = secret.querySelector('[data-note]');
        note.textContent = data.message || '';
        note.hidden = !data.message;
        put('message', data.handover);
        put('username', data.login || '');
        put('password', password);
        secret.querySelector('[data-login]').hidden = !password;
        form.reset();
        if (password) {
            reveal(form, false);
            recipient();
        }
        form.hidden = true;
        form.after(secret);
        opened = row(data);
        secret.hidden = false;
        // Summary: Show the result from its first line.
        // Issue: The box is taller than the screen, so focusing it scrolled past its heading and hid that the change had worked.
        // Solution: Focus without scrolling, then scroll to the top of the box. Its scroll margin keeps it clear of the toolbar.
        // Test: signed-in browser, "Create an AI user", the heading is on screen at desktop and phone width.
        secret.focus({preventScroll: true});
        secret.scrollIntoView({block: 'start'});
    }

    /** Tell whether a text holds at least one rule. Empty lines and notes are none. */
    function ruled(text) {
        return text.split('\n').some((line) => line.trim() && !line.trim().startsWith('#'));
    }

    // Summary: Send the typed rules as a small text file.
    // Issue: Server firewalls read form fields and can refuse words that rules contain, as they refused "administrator" in a role field.
    // Solution: A file part is not a form field, and the site already takes rules as an uploaded file, so nothing needs decoding.
    // Test: signed-in browser outside the server, rules naming administrator, wp_users, export.php and /wp/v2/users.
    /** Collect a form for sending. */
    function pack(form) {
        const values = new FormData(form);
        const box = form.elements.policy;
        if (box?.tagName === 'TEXTAREA') values.set('policy', new Blob([box.value], {type: 'text/plain'}), 'rules.txt');
        return values;
    }

    /** Make the random number that lets the site say later what became of this request. */
    function ticket() {
        return [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    /** Hide the result of a check, because it described earlier text. */
    function conceal(form) {
        const place = form.querySelector('[data-check-result]');
        if (place) place.hidden = true;
    }

    /** Show what checked rules would block, then the names this site does not have. */
    function report(form, data) {
        const place = form.querySelector('[data-check-result]');
        const line = (text) => Object.assign(document.createElement('p'), {textContent: text});
        const title = (text) => {
            const place = document.createElement('p');
            place.append(Object.assign(document.createElement('strong'), {textContent: text}));
            return place;
        };
        place.replaceChildren(title('These rules can be saved. Nothing is saved yet.'));
        if (data.converted) {
            form.elements.policy.value = data.text;
            place.append(line('The JSON file was turned into lines.'));
        }
        if (data.warnings.length) {
            const list = Object.assign(document.createElement('ul'), {className: 'hws-ai-warnings'});
            list.append(...data.warnings.map((text) => Object.assign(document.createElement('li'), {textContent: text})));
            place.append(title(data.warnings.length === 1 ? 'Look at this line first' : 'Look at these lines first'), list);
        }
        // The site escapes this list. It is the same one the role shows after saving.
        if (data.html) {
            place.append(title('What the rules do'));
            place.insertAdjacentHTML('beforeend', data.html);
        } else place.append(line('There is no rule in the box. The role can do what its starting role can do, except the permanent limits.'));
        place.classList.toggle('is-warning', data.warnings.length > 0);
        place.classList.toggle('is-success', !data.warnings.length);
        place.hidden = false;
        place.focus({preventScroll: true});
        place.scrollIntoView({block: 'nearest'});
        follow(form.elements.policy);
    }

    /** Check the rules in the box without saving them. */
    async function check(button) {
        const form = button.form;
        if (busy) return;
        clean(form);
        const values = pack(form);
        const attempt = ticket();
        values.set('operation', 'check');
        values.set('attempt', attempt);
        busy = true;
        working.start(button);
        try {
            const {status, own} = await post('ai_save', values);
            if (!own) await explain(form, status, attempt);
            else if (!own.success) refuse(form, own.data, 'These rules cannot be saved yet');
            else report(form, own.data);
        } finally {
            working.reset(button);
            busy = false;
        }
    }

    /** Fill the opened list with the names on this site. They are in the page once and shared by every role. */
    function list(fold) {
        const place = fold.querySelector('[data-names]');
        if (!place || place.childElementCount) return;
        place.append(document.getElementById('hws-ai-names').content.cloneNode(true));
        follow(fold.closest('[data-rules]').querySelector('textarea'));
    }

    /** Keep the line numbers and the marks in the list of names in step with the text in the box. */
    function follow(box) {
        const lines = box.value.split('\n').map((line) => line.trim());
        box.closest('[data-rules]').querySelectorAll('[data-rule]').forEach((name) => name.setAttribute('aria-pressed', String(lines.includes(name.dataset.rule))));
        const numbers = box.parentElement.querySelector('[data-lines]');
        numbers.textContent = lines.map((line, index) => index + 1).join('\n');
        numbers.scrollTop = box.scrollTop;
    }

    /** Add the selected name to the box as a rule, or take it out again. */
    function choose(name) {
        const box = name.closest('[data-rules]').querySelector('textarea');
        const {rule} = name.dataset;
        const lines = box.value.trimEnd().split('\n').filter((line, index, all) => all.length > 1 || line);
        box.value = [...(name.getAttribute('aria-pressed') === 'true' ? lines.filter((line) => line.trim() !== rule) : [...lines, rule]), ''].join('\n');
        box.scrollTop = box.scrollHeight;
        box.dispatchEvent(new Event('input', {bubbles: true}));
    }

    /** Ask before a change that takes access away or gives more power. */
    function agreed(form, operation) {
        const users = Number(form.elements.enabled?.dataset.users || 0);
        const box = form.elements.policy;
        const question = {
            rules: operation === 'rules' && ruled(box.defaultValue) && !ruled(box.value)
                ? 'Remove every block rule from this role? Its AI users can then do what the starting role can do, except the permanent limits.' : '',
            delete: 'Delete this AI role and all its versions? This cannot be undone.',
            release: 'Remove the restriction? This user gets its full WordPress role back, and none of the AI limits apply to it any more.',
            revoke: 'Delete this app key? An assistant that uses it stops working at once.',
            switch: !form.elements.enabled?.checked && users
                ? `Switch AI access off? ${users === 1 ? '1 restricted user stops' : `${users} restricted users stop`} working until you switch it on again. Nothing is deleted.` : '',
        }[operation];
        return !question || window.confirm(question);
    }

    /** Reload with the result carried over and the saved part open. */
    function reload(title, open, detail = '') {
        try {
            sessionStorage.setItem(carried, JSON.stringify([title, detail]));
        } catch { /* The page still shows the saved state without the message. */ }
        const url = new URL(root.dataset.url);
        url.searchParams.set('hpc_open', open);
        window.location.assign(url);
    }

    /** Place a refusal under its field, or above the button when it concerns the whole form. */
    function refuse(form, data, title = 'Nothing was saved') {
        const lines = data?.errors || [];
        const control = data?.field ? mark(form, data.field, lines) : null;
        const count = lines.length === 1 ? '1 problem' : `${lines.length} problems`;
        notice.error(form.querySelector('[data-hpc-dynamic-notice]'), title,
            control ? `Fix ${count} above and try again.` : data?.message || 'The request was refused. Reload the page and try again.');
        if (control) control.focus();
    }

    /** Post to the plugin and return its own reply, or only the answer code when something else answered. Code 0 is a lost connection. */
    async function post(action, values) {
        values.set('action', `hws_base_tools_${action}`);
        values.set('nonce', root.dataset.nonce);
        let status = 0;
        try {
            const reply = await fetch(window.ajaxurl, {method: 'POST', body: values, credentials: 'same-origin', cache: 'no-store'});
            status = reply.status;
            const own = JSON.parse(await reply.text());
            if (typeof own?.success === 'boolean') return {status, own};
        } catch { /* The code alone says what happened. */ }
        return {status};
    }

    /** Ask the site whether the change with this number was saved, after giving a request that is still running a moment. */
    async function outcome(attempt) {
        await new Promise((wait) => { setTimeout(wait, 1500); });
        const values = new FormData();
        values.set('attempt', attempt);
        return (await post('ai_outcome', values)).own?.data?.state || 'unknown';
    }

    // Summary: Say what happened when the answer did not come from this plugin.
    // Issue: A firewall refusal, a server error and a lost connection all read "No clear answer from the site".
    // Solution: A code from 400 to 499 means the request was turned away before the plugin ran, so nothing was saved. After any
    // other answer the site itself is asked, because the change may have been saved before the answer was lost.
    // Test: signed-in browser, one change with each kind of answer.
    /** Put the reason and the saved state above the button. Returns whether the change is certainly not saved. */
    async function explain(form, status, attempt) {
        const place = form.querySelector('[data-hpc-dynamic-notice]');
        if (status >= 400 && status < 500) {
            const reason = {
                400: 'You are probably signed out of WordPress. Open this page again in a new tab, sign in and try again there.',
                401: 'You are signed out of WordPress. Open this page again in a new tab, sign in and try again there.',
                413: 'The file is larger than this server accepts.',
                429: 'The server is receiving too many requests. Wait a minute and try again.',
            }[status] || 'The server turned this request away before it reached WordPress. This is usually a security filter, not a mistake in the form. Send the code and the time to the person who looks after the server.';
            notice.error(place, 'Nothing was saved', `${reason} (Code ${status}, ${new Date().toLocaleTimeString()})`);
            return true;
        }
        const cause = status === 0 ? 'The connection to the site was lost before it answered.'
            : status >= 500 ? `The site stopped with a server error (code ${status}).` : `The site sent an answer this page cannot read (code ${status}).`;
        notice.info(place, 'Checking what was saved…', cause);
        const state = await outcome(attempt);
        const password = form.elements.password ? ' Press “Show password” and copy it first, because reloading clears it.' : '';
        const [tone, title, next] = {
            none: ['error', 'Nothing was saved', 'The site confirms that nothing changed. You can try again.'],
            saved: ['warning', 'The change was saved', `Only the confirmation is missing. Reload the page to see the change.${password}`],
            running: ['warning', 'The site is still working on it', `Wait a minute, then reload the page to see whether the change is there.${password}`],
            unknown: ['warning', 'It is not known whether this was saved', `The site did not answer when asked. Reload the page and look under Activity before you try again.${password}`],
        }[state];
        notice[tone](place, title, `${cause} ${next}`);
        return state === 'none';
    }

    /** Send one change at a time and keep the form filled in when it is refused. */
    async function save(event) {
        event.preventDefault();
        const form = event.target;
        if (busy) return;
        clean(form);
        if (!valid(form)) return;
        const values = pack(form);
        const operation = values.get('operation');
        if (!agreed(form, operation)) {
            if (operation === 'switch') form.reset();
            return;
        }
        if (form.elements.role?.selectedOptions) values.set('revision', form.elements.role.selectedOptions[0].dataset.revision || '');
        const attempt = ticket();
        values.set('attempt', attempt);
        const button = form.querySelector('[data-save-ai]');
        const toggle = form.elements.enabled;
        busy = true;
        if (button) working.start(button);
        if (toggle) toggle.disabled = true;
        try {
            const {status, own} = await post('ai_save', values);
            if (!own) {
                if (await explain(form, status, attempt) && toggle) form.reset();
            } else if (!own.success) {
                refuse(form, own.data);
                if (toggle) form.reset();
            } else if (own.data.handover) present(form, values, own.data);
            else reload(done[operation] || own.data.message, own.data.user ? row(own.data)
                : own.data.role && operation !== 'delete' ? `ai-role-${own.data.role.replaceAll('_', '-')}` : 'none', (own.data.warnings || []).join(' '));
        } finally {
            values.delete('password');
            if (button) working.reset(button);
            if (toggle) toggle.disabled = false;
            busy = false;
        }
    }

    /** Open the fold a link points at before the browser scrolls to it. */
    function jump(event, link) {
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
        if (link) jump(event, link);
        const button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-save-ai')) button.form.requestSubmit();
        if (button.hasAttribute('data-check-ai')) check(button);
        if (button.hasAttribute('data-rule')) choose(button);
        if (button.hasAttribute('data-generate-ai')) generate(button);
        if (button.hasAttribute('data-show-ai')) reveal(button.form, button.form.elements.password.type === 'password');
        if (button.hasAttribute('data-dismiss')) {
            forget();
            reload('Done. The details were removed from this page.', opened);
        }
    }

    /** Show the result of the change that caused this page load. */
    function arrive() {
        let title = '';
        let detail = '';
        try {
            [title, detail] = JSON.parse(sessionStorage.getItem(carried) || '["", ""]');
            sessionStorage.removeItem(carried);
        } catch { /* Storage is optional. */ }
        if (title) notice.success('#hws-ai-result', title, detail);
    }

    root.addEventListener('submit', save);
    root.addEventListener('click', click);
    root.addEventListener('change', (event) => {
        if (event.target.name === 'send') recipient();
        if (event.target.name === 'enabled') event.target.form.requestSubmit();
    });
    root.addEventListener('input', (event) => {
        recheck(event.target);
        if (event.target.name !== 'policy' || event.target.tagName !== 'TEXTAREA') return;
        conceal(event.target.form);
        follow(event.target);
    });
    // Opening a fold and scrolling a box are announced on that part alone, so they are caught on their way down.
    root.addEventListener('scroll', ({target}) => { if (target.name === 'policy') target.parentElement.querySelector('[data-lines]').scrollTop = target.scrollTop; }, true);
    root.addEventListener('toggle', (event) => { if (event.target.matches('.hws-ai-names') && event.target.open) list(event.target); }, true);
    window.addEventListener('pagehide', forget);
    root.querySelectorAll('[data-rules] textarea').forEach(follow);
    recipient();
    arrive();
})();
