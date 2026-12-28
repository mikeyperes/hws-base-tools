<?php
/** Render the administrator-only AI section inside the existing settings dashboard. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton, DynamicNotice};
use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** One column: the on/off switch, then the users, the roles, the limits, the guides and the record. Off shows the switch alone. */
final class AiTab {
    /** Render only on the authorized tab, including requests through the Core tab loader. */
    public static function render(): void {
        if (!Roles::admin()) {
            Requests::refuse();
        }
        DynamicButton::render_assets();
        DynamicNotice::render_assets();
        $on = SiteSwitch::on();
        $url = add_query_arg(['page' => PluginMetadata::ADMIN_PAGE_SLUG, 'tab' => 'ai'], admin_url('options-general.php'));
        echo '<div class="hpc-ui hpc-stack" id="hws-ai" data-url="' . esc_url($url) . '" data-nonce="' . esc_attr(wp_create_nonce('hws_base_tools_ai')) . '">';
        echo DynamicNotice::render(['id' => 'hws-ai-result']);
        if ($on) {
            self::sections(Roles::all(), RestrictedUsers::all());
        } else {
            echo CoreUi::card(['title' => 'AI access', 'body_html' => self::toggle(false, 0)]);
        }
        echo '</div>';
    }

    /** Print everything that exists only while AI access is on. */
    private static function sections(array $roles, array $users): void {
        $held = array_merge(...array_map([Access::class, 'assigned'], $users));
        $keys = array_sum(array_map(static fn(\WP_User $user) => count(AppKeys::all($user->ID)), $users));
        echo CoreUi::card(['title' => 'AI access', 'body_html' => self::toggle(true, count($users)) . self::steps(count($roles), count($users), $keys)]);
        echo '<section id="hws-ai-users">' . CoreUi::card(['title' => 'Restricted users', 'body_html' => UserView::rows($users, $roles)]) . '</section>';
        self::section('hws-ai-user', 'Create an AI user', UserView::create($roles));
        self::section('hws-ai-restrict', 'Restrict an existing user', UserView::restrict($roles));
        echo '<section id="hws-ai-roles">' . CoreUi::card(['title' => 'AI roles', 'body_html' => self::roles($roles, array_count_values($held))]) . '</section>';
        self::section('hws-ai-create', 'Create an AI role', RoleView::editor());
        self::section('hws-ai-limits', 'What no AI role can ever do', Guide::limits());
        self::section('hws-ai-guides', 'Instructions', Guide::instructions());
        self::section('hws-ai-activity', 'Activity', ActivityView::html());
        echo UserView::handover() . RuleBox::names();
    }

    /** Show Core's toggle with one line of help. The script saves it at once and first asks when users would lose access. */
    private static function toggle(bool $on, int $users): string {
        return FormView::open('hws-ai-switch', 'AI access') . '<div class="hws-ai-switch">'
            . CoreUi::toggle('enabled', $on, 'AI access on this site', ['id' => 'hws-ai-enabled', 'data' => ['users' => $users]]) . '</div>'
            . '<input type="hidden" name="operation" value="switch">' . DynamicNotice::render(['dismissible' => false])
            . '<p>AI access lets an AI assistant use this site with limits you choose.</p></form>';
    }

    /** Print one main part as a Core fold, with an address other parts of the page can link to. */
    private static function section(string $id, string $title, string $body): void {
        echo '<section id="' . esc_attr($id) . '">' . CoreUi::collapsible(['title' => $title, 'body_html' => $body, 'query_key' => $id]) . '</section>';
    }

    /** Say what to do next, with finished steps marked. */
    private static function steps(int $roles, int $users, int $keys): string {
        $steps = [
            ['hws-ai-user', 'Create an AI user', 'Give the AI its own account. Choose a typical role such as Editor, or an AI role with your own limits.', $users ? sprintf(_n('%d user', '%d users', $users, 'hws-base-tools'), $users) : ''],
            ['hws-ai-restrict', 'Or restrict an existing user', 'Put the limits on an account that is already on this site.', ''],
            ['hws-ai-users', 'Connect your AI assistant', AppKeys::blocked() === '' ? 'Open the user, create an app key and paste the ready message to your assistant.' : 'App keys are blocked on this site. Open a user to read why. An assistant that works in your web browser can still use the site after you sign in for it.', $keys ? sprintf(_n('%d key', '%d keys', $keys, 'hws-base-tools'), $keys) : ''],
            ['hws-ai-create', 'Add your own limits (optional)', 'Type block rules in an AI role when a typical role allows too much. Open the role under “AI roles”, or create a new one.', $roles ? sprintf(_n('%d role', '%d roles', $roles, 'hws-base-tools'), $roles) : ''],
        ];
        $html = '<p>Switching it off stops every restricted user at once and deletes nothing. Your other users are not affected.</p><ol class="hws-ai-steps">';
        foreach ($steps as [$target, $title, $text, $done]) {
            $html .= '<li><a href="#' . esc_attr($target) . '">' . esc_html($title) . '</a>' . ($done ? ' ' . CoreUi::pill('Now: ' . $done, 'success') : '') . '<br>' . esc_html($text) . '</li>';
        }
        return $html . '</ol>';
    }

    /** List the roles, or explain why the list is empty. */
    private static function roles(array $roles, array $counts): string {
        if (!$roles) {
            return '<p>No AI roles at the moment. Choosing a typical role for a user makes the matching AI role for you.</p>';
        }
        $html = '<p>Open a role to see what it can and cannot do.</p>';
        foreach ($roles as $slug => $role) {
            $html .= RoleView::row($slug, $role, (int) ($counts[$slug] ?? 0));
        }
        return $html;
    }
}
