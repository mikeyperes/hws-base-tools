<?php
/** Run AI policy regression cases in the plugin's existing offline test harness. */
declare(strict_types=1);

namespace HWS\BaseTools\Tests;

use HWS\BaseTools\AI\{Access, Content, Forms, Policy, Requests, RestrictedPlugins};

/** Exercise production parsing, resource selectors and mandatory limits without touching live records. */
final class AiPolicyTest {
    /** Verify the exact shipped example, strict failures and immutable capability ceilings. */
    public static function run(string $root): void {
        foreach (['Access', 'Content', 'Forms', 'Policy', 'Requests', 'RestrictedPlugins', 'Roles'] as $name) {
            require_once $root . '/src/AI/' . $name . '.php';
        }
        $sample = Policy::parse(file_get_contents($root . '/docs/ai-hipaa.json'));
        $defaults = Policy::parse('{"version":1}');
        expect_true($defaults['file_editing'] && !$defaults['exports'] && !$defaults['grant'], 'AI empty document stays restricted');
        expect_true(Policy::parse(json_encode($sample, JSON_UNESCAPED_SLASHES)) === $sample, 'AI history round trip preserves REST paths');
        expect_true(Access::noExport($sample), 'AI protected data blocks export');
        expect_true(Access::noExport(Policy::parse('{"version":1,"post_ids":[7]}')), 'AI hidden item closes bulk export without a flag');
        expect_true(!Access::noExport($defaults), 'AI unrestricted export remains possible with the capability');
        foreach (['gravity', 'cf7', 'elementor', 'wpforms', 'core'] as $provider) {
            expect_true(Forms::protected($sample, $provider, '7'), 'AI example protects ' . $provider);
            $policy = Policy::parse(json_encode(['version' => 1, 'forms' => [$provider . ':7']]));
            expect_true(Forms::protected($policy, $provider, '7') && !Forms::protected($policy, $provider, '17'), 'AI exact form ' . $provider);
        }
        foreach (['users.php', 'export.php', 'profile.php', 'plugin-editor.php', 'theme-editor.php', 'plugin-install.php', 'user-new.php'] as $screen) {
            expect_true(!Requests::screen($screen, '', '', $sample), 'AI screen blocked ' . $screen);
        }
        expect_true(!Requests::screen('edit.php', '', 'patient', $sample), 'AI hidden post type');
        expect_true(Requests::screen('edit.php', '', 'post', $sample), 'AI normal posts remain available');
        expect_true(!Requests::ajax('hws_base_tools_ai_save', $defaults), 'AI cannot alter rules');
        expect_true(Requests::ajax('rest-nonce', $sample), 'AI editor can request a REST nonce');
        // Summary: Test real role inheritance and both directions of the permission boundary.
        // Issue: The former suite treated all settings and plugin permissions as inherently unsafe.
        // Solution: Exercise the same capability resolver with site-specific, denied and permanent rules.
        $ordinary = ['manage_options', 'activate_plugins', 'edit_theme_options', 'switch_themes', 'update_core',
            'unfiltered_html', 'manage_woocommerce', 'custom_plugin_options', 'upload_files', 'customize'];
        $floor = ['create_users','edit_users','delete_users','promote_users','install_plugins','edit_plugins',
            'edit_themes','update_plugins','delete_plugins','install_themes','update_themes','delete_themes',
            'grant_super_admin','create_app_password','edit_files'];
        $base = array_fill_keys(array_merge($ordinary, $floor), true);
        $known = Access::grants(['administrator' => ['capabilities' => $base]]);
        $resolved = Access::resolve($base, $defaults, $known);
        foreach ($ordinary as $cap) {
            expect_true(in_array($cap, $resolved, true), 'AI inherits ' . $cap);
        }
        $extra = Policy::parse('{"version":1,"grant":["custom_plugin_options","manage_options"],"deny":["manage_options"]}', $known);
        expect_true(Access::resolve([], $extra, $known) === ['custom_plugin_options'], 'AI custom grant survives and denial wins');
        expect_true(!in_array('upload_files', Access::resolve($base, $sample, $known), true), 'AI protected media overrides inheritance');
        foreach (['options-general.php','nav-menus.php','widgets.php','customize.php','plugins.php'] as $screen) {
            expect_true(Requests::screen($screen, '', '', $sample), 'AI example preserves ' . $screen);
        }
        expect_true(Requests::screen('options-general.php', 'custom-settings', '', $sample), 'AI third-party settings remain open');
        expect_true(!Requests::screen('admin.php', 'gf_entries', '', $sample), 'AI protected provider dashboard closed');
        expect_true(!Requests::ajax('elementor_ajax', $sample) && Requests::ajax('custom_plugin_save', $sample), 'AI AJAX decisions are scoped');
        expect_true(Access::denied('activate_plugins', ['deny'=>['activate_plugins']] + $defaults), 'AI can deny plugin activation by file');
        foreach (['gravityforms_view_entries', 'wpcf7_read_contact_forms', 'wpforms_view_entries', 'elementor_submissions'] as $cap) {
            expect_true(Access::denied($cap, $sample) && !Access::denied($cap, $defaults), 'AI file controls ' . $cap);
        }
        expect_true(Requests::screen('options-general.php', '', '', $defaults) && !Requests::screen('options-general.php', '', '', ['screens'=>['options-general.php']] + $defaults), 'AI can explicitly block General Settings');
        expect_true(!Requests::screen('admin.php', 'shop', '', ['menus'=>['shop']] + $defaults), 'AI plugin page slug blocks direct requests');
        expect_true(!Requests::ajax('save_custom', ['ajax'=>['save_custom']] + $defaults), 'AI blocked custom AJAX action');
        // Summary: Keep inherited settings access separate from permanent account and executable-tool limits.
        // Issue: Changing registration defaults or opening a PHP editor can bypass an ordinary capability denial.
        // Solution: Verify the no-file policy, tool entry points and both directions of plugin membership changes.
        foreach (['users_can_register', 'default_role', 'admin_email', 'new_admin_email', 'adminhash',
            'wp_user_roles', 'wp_15_user_roles', 'user_roles', 'registration', 'registrationnotification',
            'site_admins', 'add_new_users', 'DEFAULT_ROLE'] as $key) {
            expect_true(Content::privateOption($key, $defaults), 'AI permanent option protection ' . $key);
        }
        expect_true(!Content::privateOption('start_of_week', $defaults), 'AI can save harmless General fields');
        expect_true(Content::privateOption('harmless', ['options' => ['harmless']] + $defaults), 'AI file can restrict additional settings');
        foreach (['snippets', 'add-snippet', 'edit-snippet', 'snippets-settings', 'import-code-snippets',
            'wp-crontrol', 'wp-crontrol-schedules', 'ai1wm_import', 'wpcode', 'wp_file_manager',
            'wpide', 'adminer', 'pmxi-admin-import', 'gplvault_settings', 'mwp-support'] as $page) {
            expect_true(!Requests::screen('admin.php', $page, '', $defaults), 'AI protected tool page ' . $page);
        }
        foreach (['code_snippets_switch_version', 'ai1wm_import', 'crontrol_record_referral', 'mk_file_folder_manager',
            'gplvault_updater_request', 'wpcode_save'] as $action) {
            expect_true(!Requests::ajax($action, $defaults), 'AI protected tool AJAX ' . $action);
        }
        foreach (['/code-snippets/v1/snippets', '/ai1wm/v1/import', '/wpcode/v1/snippets', '/pmxi/v1/import'] as $route) {
            expect_true(RestrictedPlugins::matches('rest', $route), 'AI protected REST namespace ' . $route);
        }
        expect_true(!RestrictedPlugins::matches('rest', '/code-snippetsx/v1'), 'AI REST names have boundaries');
        expect_true(RestrictedPlugins::blocked(['crontrol_action' => 'edit']), 'AI direct tool form refused');
        expect_true(RestrictedPlugins::blocked(['option_page' => 'code_snippets_settings']), 'AI tool settings refused');
        expect_true(RestrictedPlugins::blocked(['checked' => ['ordinary/test.php', 'code-snippets/code-snippets.php']]), 'AI mixed bulk switch refused');
        expect_true(!RestrictedPlugins::blocked(['plugin' => 'ordinary/test.php']), 'AI ordinary plugin action available');
        expect_true(RestrictedPlugins::listed('code-snippets%2Fcode-snippets'), 'AI REST plugin basename protected');
        $tool = 'code-snippets/code-snippets.php';
        expect_true(RestrictedPlugins::changed([], [$tool]), 'AI cannot activate protected plugin');
        expect_true(RestrictedPlugins::changed([$tool], []), 'AI cannot deactivate protected plugin');
        expect_true(RestrictedPlugins::changed([], [$tool => 123], true), 'AI cannot network activate protected plugin');
        expect_true(RestrictedPlugins::changed([$tool => 123], [], true), 'AI cannot network deactivate protected plugin');
        expect_true(!RestrictedPlugins::changed([$tool], ['normal/plugin.php', $tool]), 'AI ordinary plugin switching preserved');
        expect_true(!RestrictedPlugins::changed([$tool => 123], [$tool => 123, 'normal/plugin.php' => 456], true), 'AI ordinary network plugin switching preserved');
        foreach (['manage_snippets', 'manage_network_snippets', 'manage_database', 'wpcode_edit_snippets', 'ai1wm_import'] as $cap) {
            $registered = Access::grants(['administrator' => ['capabilities' => [$cap => true]]]);
            expect_true(!in_array($cap, $registered, true) && Access::denied($cap, $defaults), 'AI cannot grant tool permission ' . $cap);
            expect_true(!Access::resolve([$cap => true], ['grant' => [$cap]] + $defaults, [$cap]), 'AI cannot restore tool power ' . $cap);
        }
        foreach ($floor as $cap) {
            expect_true(!in_array($cap, $resolved, true), 'AI protected even on Administrator ' . $cap);
        }
        foreach (array_merge($floor, ['administrator','unknown_capability']) as $cap) {
            self::reject(json_encode(['version' => 1, 'grant' => [$cap]]), 'grant[0]');
        }
        foreach ([
            ['{', 'file'], ['[]', 'file'], ['{}', 'version'], ['{"version":"1"}', 'version'],
            ['{"version":1,"version":1}', 'duplicate'], ['{"version":1,"allow":true}', 'allow'],
            ['{"version":1,"grant":{"read":true}}', 'grant'], ['{"version":1,"file_editing":false}', 'file_editing'],
            ['{"version":1,"options":["<?php"]}', 'markup'], ['{"version":1,"ajax":["<script>"]}', 'ajax[0]'],
            ['{"version":1,"rest":["/wp/v2/../users"]}', 'rest[0]'], ['{"version":1,"post_ids":[0]}', 'post_ids[0]'],
            ['{"version":1,"user_data":["foo"]}', 'user_data[0]'], ['{"version":1,"forms":["unknown:*"]}', 'forms[0]'],
            ['{"version":1,"menus":["edit.php","edit.php"]}', 'menus[1]'], [str_repeat(' ', Policy::LIMIT + 1), 'maximum'],
        ] as [$json, $field]) {
            self::reject($json, $field);
        }
    }

    /** A refusal must identify the specific field or structural fault. */
    private static function reject(string $json, string $field): void {
        $error = '';
        try {
            Policy::parse($json, ['read', 'manage_options']);
        } catch (\InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
        expect_true(str_contains($error, $field), 'AI invalid document reports ' . $field);
    }
}
