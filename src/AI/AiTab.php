<?php
/** Render the administrator-only AI section inside the existing settings dashboard. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton};

/** The tab uses a single vertical flow and explicit actions for every permanent change. */
final class AiTab {
    /** Render a named control on its own row. */
    private static function field(string $label, string $name, string $type = 'text', string $value = '', string $extra = 'required'): string {
        return '<p><label>' . esc_html($label) . '<br><input style="width:100%;max-width:100%;box-sizing:border-box" type="' . esc_attr($type)
            . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . $extra . '></label></p>';
    }

    /** Keep every action and live status inside the relevant form. */
    private static function finish(string $operation, string $label, string $slug = '', int $revision = 0): string {
        $html = '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        if ($slug !== '') {
            $html .= '<input type="hidden" name="role" value="' . esc_attr($slug) . '"><input type="hidden" name="revision" value="' . $revision . '">';
        }
        return $html . '<p>' . DynamicButton::render(['label' => $label, 'attrs' => ['data-save-ai' => true]])
            . '</p><p role="status" tabindex="-1" style="white-space:pre-wrap;overflow-wrap:anywhere"></p></form>';
    }

    /** Render an empty editor or a role with its current base and an optional replacement file. */
    private static function editor(string $slug = '', array $role = []): string {
        $html = '<form method="post" enctype="multipart/form-data" autocomplete="off">'
            . self::field('Role name', 'name', 'text', $role['name'] ?? '', 'required maxlength="80"')
            . '<p><label>Starting role<br><select style="width:100%;max-width:100%" name="base" required>';
        foreach (Roles::bases() as $key => $label) {
            $html .= '<option value="' . esc_attr($key) . '"' . selected($role['base'] ?? 'editor', $key, false) . '>' . esc_html($label) . '</option>';
        }
        $html .= '</select></label></p>' . self::field('Restriction file (.json, optional)', 'policy', 'file', '', 'accept=".json,application/json"');
        return $html . self::finish($slug ? 'edit' : 'create', $slug ? 'Save role' : 'Create role', $slug, count($role['history'] ?? []));
    }

    /** Describe all rules and allow the exact normalized file to be inspected or reused. */
    private static function summary(array $revision): string {
        $policy = $revision['policy'];
        $html = '<p>' . esc_html($revision['file']) . ' · Format ' . (int) $policy['version'] . '</p>';
        if ($revision['uploaded']) {
            $html .= '<p>Uploaded by ' . esc_html($revision['uploader']) . ' · ' . esc_html(wp_date('Y-m-d H:i:s T', $revision['uploaded'])) . '</p>';
        }
        foreach (Policy::LABELS as $key => $label) {
            $value = $policy[$key];
            if ($value !== [] && $value !== false) {
                $html .= '<p><strong>' . esc_html($label) . '</strong><br>' . esc_html(is_array($value) ? implode(', ', $value) : 'Yes') . '</p>';
            }
        }
        if (Access::noExport($policy)) {
            $html .= '<p>Bulk exports are blocked.</p>';
        }
        $json = wp_json_encode($policy, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        return $html . '<details><summary>View validated JSON</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html($json)
            . '</pre><a download="ai-policy.json" href="data:application/json;charset=utf-8,' . esc_attr(rawurlencode($json)) . '">Download current rules</a></details>';
    }

    /** Pair role editing with a restorable history and guarded deletion. */
    private static function role(string $slug, array $role): string {
        $number = count($role['history']);
        $base = Roles::bases()[$role['base']] ?? 'Missing · access blocked';
        $html = '<p>Starting role · ' . esc_html($base) . '</p><h4>In force · Revision ' . $number . '</h4>';
        $html .= '<p>Available abilities after restrictions</p><p>' . esc_html(implode(', ', Access::effective($role)) ?: 'None') . '</p>';
        $html .= self::summary($role['history'][$number - 1]);
        $html .= '<details><summary>Edit role or replace file</summary>' . self::editor($slug, $role) . '</details>';
        $html .= '<details><summary>Version history</summary>';
        foreach (array_reverse($role['history'], true) as $index => $revision) {
            $version = $index + 1;
            $html .= '<details><summary>' . esc_html('Revision ' . $version . ' · ' . $revision['event'] . ' · ' . $revision['actor'] . ' · ' . wp_date('Y-m-d H:i:s T', $revision['time'])) . '</summary>';
            if ($revision['source']) {
                $html .= '<p>Restored from revision ' . (int) $revision['source'] . '</p>';
            }
            $html .= self::summary($revision);
            if ($version !== $number) {
                $html .= '<form method="post"><input type="hidden" name="source" value="' . $version . '">' . self::finish('restore', 'Restore revision ' . $version, $slug, $number);
            }
            $html .= '</details>';
        }
        $html .= '</details><details><summary>Delete role</summary><form method="post"><p>Move assigned accounts to another role in Users → All Users first. Deleting this role removes its history.</p>'
            . self::finish('delete', 'Delete role', $slug, $number) . '</details>';
        return CoreUi::subcard(['title' => esc_html($role['name']), 'body_html' => $html]);
    }

    /** The password stays in the browser until the single creation request. */
    private static function user(array $roles): string {
        if (!$roles) {
            return '<p>Create an AI role first.</p>';
        }
        $html = '<form method="post" autocomplete="off"><p><label>AI role<br><select style="width:100%;max-width:100%" name="role" required>';
        foreach ($roles as $slug => $role) {
            $html .= '<option value="' . esc_attr($slug) . '" data-revision="' . count($role['history']) . '">' . esc_html($role['name']) . '</option>';
        }
        $html .= '</select></label></p>' . self::field('Username', 'login') . self::field('Account email', 'email', 'email')
            . self::field('Password', 'password', 'password', '', 'required minlength="16" maxlength="256" autocomplete="new-password"')
            . '<p>' . DynamicButton::render(['label' => 'Generate password', 'attrs' => ['data-generate-ai' => true]]) . '</p>'
            . '<p>' . CoreUi::toggle('send', false, 'Email sign-in details', ['id' => 'hws-ai-send']) . '</p>'
            . '<div data-recipient hidden><p>Email includes the plain password. Use an approved delivery address and mail system.</p>'
            . self::field('Delivery address', 'recipient', 'email', (string) get_option('admin_email'), 'required disabled') . '</div>';
        return $html . self::finish('user', 'Create AI user') . '<div data-secret hidden><p>Copy this password now. It will not be shown again.</p><output></output><p><button type="button" class="hpc-button" data-dismiss>Dismiss password</button></p></div>';
    }

    /** Render only on the authorized tab, including requests through the Core tab loader. */
    public static function render(): void {
        if (!Roles::admin()) {
            Requests::refuse();
        }
        CoreUi::render_assets();
        $roles = Roles::all();
        echo '<div class="hpc-ui" id="hws-ai" style="min-width:0;overflow-wrap:anywhere" data-url="' . esc_url(add_query_arg(['page' => \HWS\BaseTools\PluginRuntime\PluginMetadata::ADMIN_PAGE_SLUG, 'tab' => 'ai'], admin_url('options-general.php'))) . '" data-nonce="' . esc_attr(wp_create_nonce('hws_base_tools_ai')) . '">';
        echo CoreUi::card(['title' => 'AI access', 'body_html' => Guide::html()]);
        echo CoreUi::card(['title' => 'Create a custom AI role', 'body_html' => self::editor()]);
        $html = '';
        foreach ($roles as $slug => $role) {
            $html .= self::role($slug, $role);
        }
        echo CoreUi::card(['title' => 'AI roles and restrictions', 'body_html' => $html ?: '<p>No AI roles. Restrictions are inactive.</p>']);
        echo CoreUi::card(['title' => 'Create an AI user', 'body_html' => self::user($roles)]);
        $history = '';
        foreach (array_reverse(Roles::logger()->all()) as $entry) {
            $history .= '<p>' . esc_html(wp_date('Y-m-d H:i:s T', strtotime($entry->timestamp)) . ' · ' . $entry->actor . ' · ' . $entry->message . ' · ' . implode(' · ', $entry->context)) . '</p>';
        }
        echo CoreUi::card(['title' => 'Activity', 'body_html' => '<details><summary>Recent activity</summary>' . ($history ?: '<p>No activity.</p>') . '</details>']);
        echo '</div>';
    }
}
