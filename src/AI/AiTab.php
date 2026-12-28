<?php
/** Render the administrator-only AI section inside the existing settings dashboard. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton, DynamicNotice};
use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** One column: what this is, the roles, the two forms, the limits, the guides and the record. */
final class AiTab {
    /** Render only on the authorized tab, including requests through the Core tab loader. */
    public static function render(): void {
        if (!Roles::admin()) {
            Requests::refuse();
        }
        DynamicButton::render_assets();
        DynamicNotice::render_assets();
        $roles = Roles::all();
        $counts = $roles ? count_users()['avail_roles'] : [];
        $users = array_sum(array_intersect_key($counts, $roles));
        $url = add_query_arg(['page' => PluginMetadata::ADMIN_PAGE_SLUG, 'tab' => 'ai'], admin_url('options-general.php'));
        echo '<div class="hpc-ui hpc-stack" id="hws-ai" data-url="' . esc_url($url) . '" data-nonce="' . esc_attr(wp_create_nonce('hws_base_tools_ai')) . '">';
        echo DynamicNotice::render(['id' => 'hws-ai-result']);
        echo CoreUi::card(['title' => 'AI access', 'body_html' => self::start(count($roles), $users)]);
        if (!isset($roles[Roles::ADMIN])) {
            echo FormView::open('hws-ai-enable', 'Enable AI access')
                . FormView::close('enable', 'Enable AI access', 'Enabling…');
        }
        echo '<section id="hws-ai-roles">' . CoreUi::card(['title' => 'AI roles', 'body_html' => self::roles($roles, $counts)]) . '</section>';
        self::section('hws-ai-create', 'Create an AI role', RoleView::editor(), !$roles);
        self::section('hws-ai-user', 'Create an AI user', self::user($roles), $roles && !$users);
        self::section('hws-ai-limits', 'What no AI role can ever do', Guide::limits());
        self::section('hws-ai-guides', 'Instructions', Guide::instructions());
        self::section('hws-ai-activity', 'Activity', ActivityView::html());
        echo '</div>';
    }

    /** Print one main part as a Core fold, with an address other parts of the page can link to. */
    private static function section(string $id, string $title, string $body, bool $open = false): void {
        echo '<section id="' . esc_attr($id) . '">' . CoreUi::collapsible(['title' => $title, 'body_html' => $body, 'open' => $open, 'query_key' => $id]) . '</section>';
    }

    /** Say what an AI role is and what to do next, with finished steps marked. */
    private static function start(int $roles, int $users): string {
        $steps = [
            ['hws-ai-create', 'Create an AI role', 'Choose what it starts from and what it must not touch.', $roles ? sprintf(_n('%d role', '%d roles', $roles, 'hws-base-tools'), $roles) : ''],
            ['hws-ai-user', 'Create an AI user', 'Give the AI its own username and password on that role.', $users ? sprintf(_n('%d user', '%d users', $users, 'hws-base-tools'), $users) : ''],
            ['hws-ai-activity', 'Check the activity', 'See who changed a role or created a user, and when.', ''],
        ];
        $html = '<p>An AI role is a WordPress role for an AI assistant. It begins with what a normal role can do, then takes away what the assistant must not see or change. Your other users are not affected.</p><ol class="hws-ai-steps">';
        foreach ($steps as [$target, $title, $text, $done]) {
            $html .= '<li><a href="#' . esc_attr($target) . '">' . esc_html($title) . '</a>' . ($done ? ' ' . CoreUi::pill('Done: ' . $done, 'success') : '') . '<br>' . esc_html($text) . '</li>';
        }
        return $html . '</ol>';
    }

    /** List the roles, or explain the empty state and point at the first step. */
    private static function roles(array $roles, array $counts): string {
        if (!$roles) {
            return '<p>No AI roles yet, so no account is restricted.</p><p><a class="hpc-button" href="#hws-ai-create">Create your first AI role</a></p>';
        }
        $html = '<p>Open a role to see what it can and cannot do.</p>';
        foreach ($roles as $slug => $role) {
            $html .= RoleView::row($slug, $role, (int) ($counts[$slug] ?? 0));
        }
        return $html;
    }

    /** The password stays in the browser until the single creation request. */
    private static function user(array $roles): string {
        if (!$roles) {
            return '<p>An AI user needs an AI role. Create the role first.</p><p><a class="hpc-button secondary" href="#hws-ai-create">Create an AI role</a></p>';
        }
        $id = 'hws-ai-account';
        $tools = '<div class="hws-ai-tools">' . DynamicButton::render(['label' => 'Generate password', 'class' => 'hpc-button secondary', 'attrs' => ['data-generate-ai' => true]])
            . '<button type="button" class="hpc-button secondary" data-show-ai aria-pressed="false" aria-controls="' . $id . '-password">Show password</button></div>';
        $html = FormView::open($id, 'Create an AI user')
            . FormView::field($id, 'role', 'AI role', FormView::select(array_map(static fn($role) => [$role['name'], count($role['history'])], $roles)))
            . FormView::field($id, 'login', 'Username', FormView::input('text', '', 'required maxlength="60" autocapitalize="none" spellcheck="false"'), 'For example: content-assistant.')
            . FormView::field($id, 'email', 'Account email', FormView::input('email'), 'No other account on this site may use it.')
            . FormView::field($id, 'password', 'Password', FormView::input('password', '', 'required minlength="16" maxlength="256" autocomplete="new-password" spellcheck="false"'), '16 to 256 characters.', $tools)
            . '<div class="hws-ai-send">' . CoreUi::toggle('send', false, 'Email the sign-in details', ['id' => 'hws-ai-send']) . '</div>'
            . '<div data-recipient hidden>' . FormView::field($id, 'recipient', 'Send them to', FormView::input('email', (string) get_option('admin_email'), 'required disabled'),
                'The email holds the password in plain text. Use an address and a mail system you trust with it.') . '</div>'
            . FormView::close('user', 'Create AI user', 'Creating…');
        return $html . '<div class="hws-ai-secret" data-secret tabindex="-1" role="group" aria-labelledby="hws-ai-secret-title" hidden><h4 id="hws-ai-secret-title">Copy the password now</h4><p>It is shown once and cannot be opened again.</p>'
            . '<p data-mail></p><p><strong>Username</strong><br><output data-login></output></p><p><strong>Password</strong><br><output data-password></output></p>'
            . '<div class="hws-ai-tools">' . CoreUi::copy_button('', 'Copy password') . '<button type="button" class="hpc-button secondary" data-dismiss>I have saved it</button></div></div>';
    }
}
