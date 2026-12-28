<?php
/** Show the restricted users and the forms that create, restrict, connect and release them. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton};

/** One row per account. The rules come first, then its app keys, then the rarer changes in folds. */
final class UserView {
    /** Suggest at most this many usernames while typing. Any other username or email can still be typed. */
    private const SUGGESTED = 200;

    /** List every restricted account, or say that there is none. */
    public static function rows(array $users, array $roles): string {
        if (!$users) {
            return '<p>No restricted users yet. Create an AI user or restrict an existing user below.</p>';
        }
        $html = '<p>Open a user to see its limits, connect an AI assistant, change its role or remove the restriction.</p>';
        foreach ($users as $user) {
            $html .= self::row($user, $roles);
        }
        return $html;
    }

    /** Name the row in the page address, so the screen reopens the account that was just changed. */
    public static function key(int $id): string {
        return 'ai-user-' . $id;
    }

    /** Render one account as a row that opens into its details. */
    private static function row(\WP_User $user, array $roles): string {
        $slug = Access::assigned($user)[0];
        $role = $roles[$slug] ?? null;
        $locked = !empty(Access::role($user)['locked']);
        $keys = AppKeys::all($user->ID);
        $current = $role ? end($role['history']) : null;
        $facts = [$role ? 'Role: ' . $role['name'] : 'Its AI role is missing',
            $current && $current['uploaded'] ? 'File: ' . $current['file'] : 'No restriction file',
            sprintf(_n('%d app key', '%d app keys', count($keys), 'hws-base-tools'), count($keys))];
        if ($locked) {
            array_unshift($facts, 'Locked');
        }
        $meta = '<span class="hws-ai-facts">' . implode('', array_map(static fn($fact) => '<span>' . esc_html($fact) . '</span>', $facts)) . '</span>';
        $body = $locked ? '<p class="hpc-callout">This account is locked and cannot sign in, because its AI role is missing or it holds other roles as well. Change its role below to repair it.</p>' : '';
        $body .= '<h4>What limits this user</h4>' . ($role ? '<p>It has the role <a href="#hws-ai-roles">' . esc_html($role['name']) . '</a>. Open that role to see everything it can and cannot do.</p>' . RoleView::file($current) : '');
        $body .= '<h4>App keys</h4>' . self::keys($user, $keys, $locked);
        $body .= self::fold('Change its role', self::move($user, $slug, $roles));
        $body .= self::fold('Remove the restriction', self::release($user));
        return CoreUi::collapsible(['title' => $user->user_login, 'meta_html' => $meta, 'class' => 'hws-ai-role', 'query_key' => self::key($user->ID), 'body_html' => $body]);
    }

    /** List the keys with their dates, each with its own way out, then offer a new one. */
    private static function keys(\WP_User $user, array $keys, bool $locked): string {
        $html = '<p>An app key lets an AI assistant work on this site without a web browser. It follows the same limits as this user.</p>';
        foreach ($keys as $item) {
            $html .= FormView::open('hws-ai-revoke-' . $item['uuid'], 'Delete ' . $item['name']) . FormView::account($user->ID)
                . '<input type="hidden" name="key" value="' . esc_attr($item['uuid']) . '"><p><strong>Created ' . RoleView::time((int) $item['created']) . '</strong><br>'
                . ($item['last_used'] ? 'Last used ' . RoleView::time((int) $item['last_used']) : 'Never used') . '</p>'
                . FormView::close('revoke', 'Delete this key', 'Deleting…', '', 0, 'hpc-button danger');
        }
        if ($reason = AppKeys::blocked()) {
            return $html . self::notice($reason);
        }
        return $locked ? $html : $html . FormView::open('hws-ai-key-' . $user->ID, 'Create an app key for ' . $user->user_login) . FormView::account($user->ID)
            . '<p>You get one message with the key in it, ready to paste to your AI assistant. WordPress also emails this user that a key was made, without the key.</p>'
            . FormView::close('key', 'Create app key', 'Creating…');
    }

    /** Explain in plain words why no key can be made on this site. */
    private static function notice(string $reason): string {
        return '<p class="hpc-callout">' . esc_html($reason) . '</p>';
    }

    /** Offer every other role. The earlier WordPress role stays on record. */
    private static function move(\WP_User $user, string $slug, array $roles): string {
        $prefix = 'hws-ai-move-' . $user->ID;
        return FormView::open($prefix, 'Change the role of ' . $user->user_login) . FormView::account($user->ID)
            . FormView::field($prefix, 'role', 'New role', FormView::roles($roles, isset($roles[$slug]) ? $slug : ''), 'The new limits apply at once, also to its app keys.')
            . FormView::close('move', 'Change role', 'Changing…');
    }

    /** Say exactly what the account gets back, or ask when nothing is on record. */
    private static function release(\WP_User $user): string {
        $prefix = 'hws-ai-release-' . $user->ID;
        $earlier = RestrictedUsers::labels(RestrictedUsers::earlier($user->ID));
        $html = FormView::open($prefix, 'Remove the restriction from ' . $user->user_login) . FormView::account($user->ID);
        if ($earlier) {
            $html .= '<p>This user goes back to its earlier role: <strong>' . esc_html(implode(', ', $earlier)) . '</strong>.</p>';
        } else {
            $bases = array_map(static fn($label) => [$label, 0], Roles::bases());
            $html .= FormView::field($prefix, 'base', 'WordPress role to give it', FormView::select($bases, 'subscriber'), 'No earlier role is on record for this user, so choose one.');
        }
        return $html . '<p>Its app keys are deleted and it is signed out everywhere. After that, none of the AI limits apply to it.</p>'
            . FormView::close('release', 'Remove the restriction', 'Removing…', '', 0, 'hpc-button danger');
    }

    /** Restrict an account that already exists, found by its username or email address. */
    public static function restrict(array $roles): string {
        $id = 'hws-ai-restrict-user';
        $names = get_users(['number' => self::SUGGESTED, 'orderby' => 'login', 'exclude' => [get_current_user_id()], 'fields' => ['user_login', 'display_name']]);
        $list = '<datalist id="' . $id . '-names">';
        foreach ($names as $name) {
            $list .= '<option value="' . esc_attr($name->user_login) . '">' . esc_html($name->display_name) . '</option>';
        }
        return '<p>Use this for an account that is already on this site. Its present role is kept on record, and you can give it back at any time.</p>'
            . FormView::open($id, 'Restrict an existing user')
            . FormView::field($id, 'account', 'User', FormView::input('text', '', 'required maxlength="100" autocapitalize="none" spellcheck="false" list="' . $id . '-names"') . $list . '</datalist>',
                'Type a username or email address. You cannot restrict yourself or the last administrator.')
            . self::choice($id, $roles)
            . FormView::close('restrict', 'Restrict this user', 'Restricting…');
    }

    /** Create an account for an AI. The password stays in the browser until the single creation request. */
    public static function create(array $roles): string {
        $id = 'hws-ai-account';
        $blocked = AppKeys::blocked();
        $tools = '<div class="hws-ai-tools">' . DynamicButton::render(['label' => 'Generate password', 'class' => 'hpc-button secondary', 'attrs' => ['data-generate-ai' => true]])
            . '<button type="button" class="hpc-button secondary" data-show-ai aria-pressed="false" aria-controls="' . $id . '-password">Show password</button></div>';
        return FormView::open($id, 'Create an AI user')
            . self::choice($id, $roles)
            . FormView::field($id, 'login', 'Username', FormView::input('text', '', 'required maxlength="60" autocapitalize="none" spellcheck="false"'), 'For example: content-assistant.')
            . FormView::field($id, 'email', 'Account email', FormView::input('email'), 'No other account on this site may use it.')
            . FormView::field($id, 'password', 'Password', FormView::input('password', '', 'required autocomplete="new-password" spellcheck="false"'), '', AccountPassword::checklist($id . '-password') . $tools)
            . ($blocked ? self::notice($blocked . ' The user can still sign in with its password.')
                : '<div class="hws-ai-send">' . CoreUi::toggle('key', true, 'Also make an app key, so an AI assistant can connect without a web browser', ['id' => 'hws-ai-key']) . '</div>')
            . '<div class="hws-ai-send">' . CoreUi::toggle('send', false, 'Email the sign-in details', ['id' => 'hws-ai-send']) . '</div>'
            . '<div data-recipient hidden>' . FormView::field($id, 'recipient', 'Send them to', FormView::input('email', (string) get_option('admin_email'), 'required disabled'),
                'The email holds the password in plain text. Use an address and a mail system you trust with it.') . '</div>'
            . FormView::close('user', 'Create AI user', 'Creating…');
    }

    /** Ask for the role in the same words everywhere. */
    private static function choice(string $prefix, array $roles): string {
        return FormView::field($prefix, 'role', 'What this user may do', FormView::roles($roles),
            'A typical role such as Editor needs no restriction file. Every choice also follows the permanent limits.');
    }

    /**
     * Keep one place for what is shown once. The script moves it beside the form that produced it and sets data-kind:
     * "browser" shows the sign-in details for the person and a message without them, "key" shows the message with an app key.
     * The box is Core's success notice, because the account or key exists. Only a failed email shows as a warning in it.
     */
    public static function handover(): string {
        return '<div class="hws-ai-secret hpc-dynamic-notice is-success" data-secret data-kind="key" tabindex="-1" role="group" aria-labelledby="hws-ai-secret-title" hidden>'
            . '<h4 id="hws-ai-secret-title"><span aria-hidden="true">✓</span> <span data-made="user">AI user created</span><span data-made="key">App key created</span></h4>'
            . '<p data-mail="sent">Email accepted for delivery.</p><p class="hpc-dynamic-notice is-warning" data-mail="failed">Email failed. Copy the password now.</p><p data-note></p>'
            . '<p class="hws-ai-next"><span data-for="browser">Sign in for your AI assistant, then give it the message</span><span data-for="key">Copy this message and paste it to your AI assistant</span></p>'
            . '<p data-for="browser">The sign-in details are shown once. Closing them or leaving this page removes them for good.</p>'
            . '<p data-for="key">It holds the sign-in details and is shown once. Closing it or leaving this page removes it for good.</p>'
            . '<section class="hws-ai-part" data-for="browser" aria-labelledby="hws-ai-self-title"><h5 id="hws-ai-self-title">For you</h5><ol class="hpc-steps">'
            . '<li>Open a separate Chrome profile that you keep for the AI. To make one, select your profile picture at the top right of Chrome. In your usual profile, the assistant may be using your own administrator sign-in.</li>'
            . '<li>In that profile, open the sign-in page and sign in yourself with the details below. Never paste the password into a chat.</li>'
            . '<li>Copy the message under “For the AI” and paste it to the assistant that works in that browser.</li></ol>'
            . self::detail('address', 'Sign-in page', 'Copy sign-in page', wp_login_url())
            . self::detail('username', 'Username', 'Copy username')
            . self::detail('password', 'Password', 'Copy password') . '</section>'
            . '<div class="hws-ai-part" data-detail><h5 data-for="browser">For the AI</h5><p data-for="browser">This message holds no password.</p>'
            . '<label for="hws-ai-message"><span class="screen-reader-text">Message for your AI assistant</span></label><textarea id="hws-ai-message" rows="16" readonly data-value="message"></textarea>'
            . '<div class="hws-ai-tools">' . CoreUi::copy_button('', 'Copy message') . '</div></div>'
            . '<div data-for="key"><p data-login hidden>Password for signing in yourself: <output data-value="password"></output></p></div>'
            . '<div class="hws-ai-tools"><button type="button" class="hpc-button secondary" data-dismiss>I have saved it</button></div></div>';
    }

    /** Show one sign-in detail with its own copy button. The script fills in what only this result knows. */
    private static function detail(string $name, string $label, string $copy, string $value = ''): string {
        $id = 'hws-ai-secret-' . $name;
        return '<div class="hws-ai-detail" data-detail><span id="' . esc_attr($id) . '">' . esc_html($label) . '</span><output aria-labelledby="' . esc_attr($id) . '" data-value="' . esc_attr($name) . '">'
            . esc_html($value) . '</output>' . CoreUi::copy_button($value, $copy) . '</div>';
    }

    /** Reuse Core's fold for the rarer changes. */
    private static function fold(string $title, string $body): string {
        return CoreUi::collapsible(['title' => $title, 'body_html' => $body, 'query_state' => false, 'class' => 'hws-ai-fold']);
    }
}
