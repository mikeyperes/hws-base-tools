<?php
/** Run AI policy regression cases in the plugin's existing offline test harness. */
declare(strict_types=1);

namespace HWS\BaseTools\Tests;

use HWS\BaseTools\AI\{Abilities, Access, Content, FieldError, Forms, Policy, Requests, RestrictedPlugins, RoleChoice, Roles, RuleText, SiteReport, SiteSwitch, TableGuard, Commands};

/** Exercise production parsing, resource selectors and mandatory limits without touching live records. */
final class AiPolicyTest {
    /** Verify the exact shipped example, strict failures and immutable capability ceilings. */
    public static function run(string $root): void {
        foreach (['Abilities', 'Access', 'Content', 'FieldError', 'Forms', 'Guide', 'Policy', 'RuleText', 'Requests', 'RestrictedPlugins', 'Roles', 'RoleChoice', 'Outcome', 'SiteSwitch', 'RestrictedUsers', 'AppKeys', 'UserActions', 'TableGuard', 'Commands', 'SiteReport'] as $name) {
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
        $ordinary = ['manage_options', 'activate_plugins', 'edit_theme_options', 'switch_themes', 'wf2fa_activate_2fa_self', 'rank_math_general',
            'unfiltered_html', 'manage_woocommerce', 'custom_plugin_options', 'upload_files', 'customize'];
        $floor = ['create_users','edit_users','delete_users','promote_users','install_plugins','edit_plugins',
            'edit_themes','update_plugins','delete_plugins','install_themes','update_themes','delete_themes',
            'grant_super_admin','create_app_password','edit_files',
            'update_core','unfiltered_upload','rank_math_edit_htaccess','rank_math_role_manager',
            'wf2fa_activate_2fa_others','wfls_manage_passkey_others'];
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
        expect_true(!Requests::editor('{"a":{"action":"pro_forms_panel_action_data"}}', $sample) && Requests::editor('{"a":{"action":"save_builder"}}', $sample)
            && Requests::ajax('custom_plugin_save', $sample), 'AI AJAX decisions are scoped');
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
            'site_admins', 'add_new_users', 'DEFAULT_ROLE', 'auto_update_core_dev', 'auto_update_core_minor',
            'auto_update_core_major'] as $key) {
            expect_true(Content::privateOption($key, $defaults), 'AI permanent option protection ' . $key);
        }
        // Summary: Hold the line on server files, WordPress updates and other people's sign-in security.
        // Issue: These saves run under general permissions or share an address with ordinary settings.
        // Solution: Check the refusal and the ordinary neighbour of each one together.
        expect_true(!Requests::screen('update-core.php', '', '', $defaults), 'AI cannot open WordPress updates');
        expect_true(!Requests::screen('admin.php', 'rank-math-role-manager', '', $defaults), 'AI Rank Math role manager closed');
        expect_true(Requests::screen('admin.php', 'rank-math-options-general', '', $defaults), 'AI Rank Math general settings stay open');
        expect_true(Requests::serverSave(['type' => 'roleCapabilities', 'settings' => []]), 'AI Rank Math role save refused');
        expect_true(Requests::serverSave(['type' => 'general', 'settings' => ['htaccess_allow_editing' => true]]), 'AI Rank Math .htaccess save refused');
        expect_true(Requests::serverSave(['htaccess_accept_changes' => '1']), 'AI Rank Math older .htaccess form refused');
        expect_true(!Requests::serverSave(['type' => 'general', 'settings' => ['htaccess_allow_editing' => false, 'breadcrumbs' => 'on']]), 'AI Rank Math ordinary save allowed');
        foreach (['activate' => 'user', 'deactivate' => 'user', 'regenerate' => 'user', 'begin_passkey_registration' => 'user',
            'finish_passkey_registration' => 'user', 'remove_passkey' => 'user', 'set_passkey_password_auth' => 'user',
            'reset_2fa_grace_period' => 'user_id', 'revoke_2fa_grace_period' => 'user_id'] as $save => $field) {
            expect_true(!Requests::signIn('wordfence_ls_' . $save, [$field => '7'], 9), 'AI sign-in security refused for others ' . $save);
            expect_true(Requests::signIn('wordfence_ls_' . $save, [$field => '9'], 9), 'AI sign-in security kept for itself ' . $save);
            expect_true(!Requests::signIn('wordfence_ls_' . $save, [], 9) && !Requests::signIn('wordfence_ls_' . $save, [$field => ['9']], 9), 'AI sign-in security needs one account ' . $save);
        }
        expect_true(Requests::signIn('custom_plugin_save', [], 9), 'AI sign-in security leaves other saves alone');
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
        $words = Abilities::summary(['edit_posts', 'level_3', 'edit_published_posts', 'custom_plugin_options'], ['edit_posts', 'publish_posts', 'upload_files', 'custom_plugin_options']);
        expect_true($words['can'] === ['Posts' => 'write and edit its own'], 'AI summary lists only held abilities');
        expect_true($words['cannot'] === ['Posts' => 'publish', 'Media' => 'upload images and files'], 'AI summary lists what is missing on this site');
        expect_true($words['other'] === 1, 'AI summary counts abilities added by other plugins');
        expect_true(Policy::lines("file: invalid JSON.\nscreens[0]: duplicate value.") === ['Invalid JSON.', 'screens, item 1: duplicate value.'], 'AI file errors read one per line and count from one');
        $error = new FieldError('policy', ['First.', 'Second.']);
        expect_true($error->field === 'policy' && $error->lines === ['First.', 'Second.'] && $error->getMessage() === "First.\nSecond.", 'AI field errors keep their field and lines');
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
        self::extensions($root, $defaults);
    }

    /** Verify that lines and JSON are two forms of the same rules, and that every wrong line is named by its number. */
    private static function lines(string $root, array $sample, array $defaults): void {
        $read = RuleText::read(file_get_contents($root . '/docs/ai-hipaa.txt'));
        expect_true($read['policy'] == $sample && str_starts_with($read['typed'], '# Example'), 'AI example as lines equals the JSON example and keeps its notes');
        $pasted = RuleText::read(file_get_contents($root . '/docs/ai-hipaa.json'));
        expect_true($pasted['typed'] === null && $pasted['policy'] === $sample && RuleText::read($pasted['text'])['policy'] == $sample, 'AI pasted JSON turns into lines that read back the same');
        expect_true(!array_diff_key(RuleText::KINDS, Policy::LABELS) && count(RuleText::KINDS) === count(Policy::LABELS), 'AI every rule of the JSON file has a line');
        $all = RuleText::read("Plugins : my-store\r\n\n  # Note: kept\nITEM: 12\ncontent_type: patient\nexports: Allowed\nremove ability: import\n");
        expect_true($all['policy']['plugins'] === ['my-store'] && $all['policy']['post_ids'] === [12] && $all['policy']['post_types'] === ['patient'] && !$all['policy']['exports'] && $all['policy']['deny'] === ['import'], 'AI lines accept any case, spaces, JSON names and Windows line ends');
        expect_true($all['lines']['post_ids'] === [4] && str_contains($all['typed'], "\n\n  # Note: kept\n"), 'AI lines keep notes, empty lines and their numbers');
        expect_true(RuleText::read("\xEF\xBB\xBFplugin: a")['policy']['plugins'] === ['a'] && RuleText::read('')['policy'] === $defaults && RuleText::read('# only a note')['typed'] === '# only a note', 'AI lines may be marked by Windows, empty or notes alone');
        $refusal = static function (string $text): array {
            try {
                RuleText::read($text);
            } catch (\InvalidArgumentException $error) {
                return explode("\n", $error->getMessage());
            }
            return [];
        };
        $wrong = $refusal("# note\nplugn: x\nplugin: a, b\nplugin: ok\nplugin: ok\njust words\nitem: 0\nexports: no\ntable:\nrest: wp/v2\nsetting: <b>\nplugin: ../x\nexports: blocked\nexports: blocked");
        $starts = ['Line 2: “plugn” is not a kind of rule. Did you mean “plugin”?', 'Line 3: “a, b” cannot be used here. Write one name on each line', 'Line 5: this repeats line 4.', 'Line 6: start with the kind of rule', 'Line 7: “0” cannot',
            'Line 8: write “exports: blocked” or “exports: allowed”.', 'Line 9: write what to block after “table:”.', 'Line 10: “wp/v2” cannot', 'Line 11: “<b>” cannot', 'Line 12: “../x” cannot', 'Line 14: this was already set in line 13.'];
        expect_true(count($wrong) === count($starts), 'AI lines report each wrong line once');
        foreach ($starts as $index => $start) {
            expect_true(str_starts_with($wrong[$index] ?? '', $start), 'AI wrong line reads: ' . $start);
        }
        expect_true($refusal(implode("\n", array_map(static fn($n) => "table: t$n", range(1, 257))))[0] === 'Line 257: there are more than 256 “table” lines. Use fewer, or a name ending in * where that is allowed.', 'AI lines report the first line past the limit');
        expect_true(str_contains($refusal("plugin: a\x00b")[0], 'cannot be read') && str_contains($refusal("plugin: \xff")[0], 'cannot be read') && str_contains($refusal(str_repeat("#\n", 32769))[0], 'maximum size') && str_contains($refusal('[1]')[0], 'JSON object'), 'AI lines refuse control characters, broken text, too much text and other JSON');
        expect_true(RuleText::nearest('gravityfroms', ['akismet', 'gravityforms']) === 'gravityforms' && RuleText::nearest('zzz', ['akismet']) === '', 'AI typo finds the near name only');
    }

    /** Verify role-scoped selectors, inventory paging and version-one compatibility. */
    private static function extensions(string $root, array $defaults): void {
        $rules = Policy::parse('{"version":1,"plugins":["my-store"],"tables":["wp_private"],"screens":["pay*"],"menus":["orders*"],"ajax":["save_*","only"]}');
        expect_true(!$defaults['plugins'] && !$defaults['tables'], 'AI old documents supply empty extension lists');
        expect_true(!Requests::screen('payments.php', '', '', $rules) && !Requests::screen('admin.php', 'ordersNew', '', $rules), 'AI family names block matching pages');
        expect_true(Requests::screen('repay.php', '', '', $rules) && Requests::ajax('only_more', $rules), 'AI exact names and non-prefix neighbors stay separate');
        expect_true(!Requests::ajax('save_item', $rules) && !Requests::ajax('save_', $rules), 'AI action family covers the start and its descendants');
        expect_true(!Requests::screen('admin.php', 'my_store-config', '', $rules) && !Requests::ajax('my_store_run', $rules), 'AI folder blocks screen and handler families');
        expect_true(RestrictedPlugins::matches('rest', '/my-store/v1/items', $rules) && !RestrictedPlugins::matches('rest', '/my-store/v1/items', $defaults), 'AI REST exclusions never leak across roles');
        expect_true(RestrictedPlugins::listed('my-store%2Fstart', $rules) && !RestrictedPlugins::listed('my-store-extra/main.php', $rules), 'AI folder identifiers have exact boundaries');
        $file = 'my-store/start.php';
        expect_true(RestrictedPlugins::changed([], [$file], false, $rules) && RestrictedPlugins::changed([$file => 1], [], true, $rules), 'AI site and network switching respect policy');
        expect_true(RestrictedPlugins::blocked(['checked' => ['normal/a.php', $file]], $rules) && !RestrictedPlugins::blocked(['plugin' => $file], $defaults), 'AI bulk changes stay role-specific');
        expect_true(Access::denied('manage_my_store', $rules) && !Access::denied('manage_options', $rules), 'AI denies plugin abilities and preserves shared settings');
        expect_true(!Access::resolve(['my_store_view' => true], ['grant' => ['my_store_view']] + $rules, ['my_store_view']), 'AI grant cannot revive a blocked plugin');
        expect_true(Access::noExport(['tables' => ['wp_private']] + $defaults), 'AI hidden tables close bulk export');
        foreach (['plugins' => ['../x', 'x/y', '*'], 'tables' => ['a.b', 'x*', 'a b', str_repeat('x', 65)],
            'screens' => ['*', 'pay*old'], 'menus' => ['a**'], 'ajax' => ['*save', 'a*b']] as $key => $bad) {
            foreach ($bad as $name) {
                self::reject(json_encode(['version' => 1, $key => [$name]], JSON_UNESCAPED_SLASHES), $key . '[0]');
            }
        }
        self::lines($root, Policy::parse(file_get_contents($root . '/docs/ai-hipaa.json')), $defaults);
        $pages = SiteReport::pages(['plugins' => ['one','one'], 'tables' => array_map(static fn($n) => 'wp_table_' . $n, range(1, 257))]);
        expect_true(count($pages) === 2 && count(Policy::parse($pages[0])['tables']) === 256 && count(Policy::parse($pages[1])['tables']) === 1, 'AI report emits valid complete inventory pages');
        require_once $root . '/tests/ai-wordpress.php';
        self::runtime($root, $rules);
    }

    /** Exercise actual role creation, command transport, activity records and SQL refusal in memory. */
    private static function runtime(string $root, array $rules): void {
        global $current_user, $wpdb, $wp_filter;
        $current_user = new class {
            public array $roles = ['administrator'];
            public array $caps = ['administrator' => true];
            public string $user_login = 'test_admin';
        };
        class_alias(get_class($current_user), 'WP_User');
        $error = new class {
            /** Retain the same error constructor shape as WordPress. */
            public function __construct(public string $code = '', public string $message = '') {}
            /** Give the message a command prints. */
            public function get_error_message(): string { return $this->message; }
        };
        class_alias(get_class($error), 'WP_Error');
        $console = new class {
            public static string $line = '';
            /** Record the admin bootstrap without starting a process in this offline harness. */
            public static function runcommand(string $command): void { self::$line = $command; }
            /** Capture command output without printing JSON into the test runner. */
            public static function line(string $line): void { self::$line = $line; }
            /** Keep every warning for the test. */
            public static function warning(string $text): void { $GLOBALS['ai_warnings'][] = $text; }
            /** Fail the test on unexpected command errors. */
            public static function error(string $message): void { throw new \RuntimeException($message); }
        };
        class_alias(get_class($console), 'WP_CLI');
        $wpdb = new class {
            public string $prefix = 'test_';
            public string $last_error = '';
            /** The synthetic site has one table that a rule may name. */
            public function get_col(string $query): array { return ['wp_gf_entry']; }
            /** Only the role writer's advisory lock calls reach this fixture. */
            public function prepare(string $query, string $lock): string { return $query; }
            /** Simulate successful acquisition and release. */
            public function get_var(string $query): int { return 1; }
        };
        $folder = basename($root);
        $owned = ['plugins' => [$folder]] + $rules;
        $wp_filter['unrelated_alias'] = (object) ['callbacks' => [[['function' => [Policy::class, 'parse']]]]];
        expect_true(RestrictedPlugins::ownsHook('unrelated_alias', $owned) && !RestrictedPlugins::ownsHook('unrelated_alias', $rules), 'AI live callback ownership finds unrelated hook names');
        RestrictedPlugins::menuCapabilities([['unrelated_alias', 'view_invoices'], ['unrelated_alias', 'manage_options']]);
        expect_true(Access::denied('view_invoices', $owned) && !Access::denied('manage_options', $owned), 'AI menu ownership recognizes a dedicated permission');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        expect_true(!SiteSwitch::on(), 'AI access starts off on a site without AI roles');
        $_POST = ['operation' => 'switch', 'enabled' => '1'];
        $created = Roles::handle();
        $again = Roles::handle();
        $role = Roles::definition(Roles::ADMIN);
        expect_true($created['on'] && $again['on'] && SiteSwitch::on() && array_keys(Roles::all()) === [Roles::ADMIN] && count($role['history']) === 1, 'AI switch on is idempotent and makes one ready role');
        expect_true(Access::effective($role) === ['manage_options'], 'AI Administrator inherits allowed capabilities only');
        $command = new Commands();
        $command->report([], ['page' => 2]);
        expect_true(str_starts_with(\WP_CLI::$line, 'hws ai report --page=2 --exec=')
            && str_contains(\WP_CLI::$line, 'define("WP_ADMIN", true)'),
            'AI report boots admin plugins in one separate WP-CLI invocation with the selected page');
        $args = [Roles::ADMIN, $root . '/docs/ai-hipaa.json'];
        $command->apply($args, ['dry-run' => true, 'revision' => 1]);
        expect_true(json_decode(\WP_CLI::$line, true)['dry_run'] && count(Roles::logger()->all()) === 2 && Roles::definition(Roles::ADMIN) === $role, 'AI server dry run writes no policy, history or events');
        expect_true(str_starts_with($GLOBALS['ai_warnings'][0], 'No plugin folder is named “wpforms”') && !preg_grep('/“gravityforms”|“wp_gf_entry”/', $GLOBALS['ai_warnings']), 'AI server command warns about names this site does not have');
        $command->apply($args, ['revision' => 1]);
        $command->read([Roles::ADMIN], []);
        $saved = Roles::definition(Roles::ADMIN);
        expect_true(Policy::parse(\WP_CLI::$line) === $saved['policy'] && count($saved['history']) === 2 && $saved['history'][1]['file'] === 'ai-hipaa.json', 'AI server apply and read round-trip the actual example');
        $events = Roles::logger()->all();
        expect_true(count($events) === 4 && $events[1]->message === 'AI access switched on' && $events[3]->message === 'AI restriction file uploaded' && $events[3]->actor === 'test_admin', 'AI server changes use Core activity history');
        $_POST = ['operation' => 'switch'];
        Roles::handle();
        foreach ([['dry-run' => true], []] as $options) {
            $refusal = '';
            try {
                $command->apply($args, $options);
            } catch (\RuntimeException $stopped) {
                $refusal = $stopped->getMessage();
            }
            expect_true(!SiteSwitch::on() && str_starts_with($refusal, 'AI access is off') && Roles::definition(Roles::ADMIN) === $saved, 'AI server apply is refused while AI access is off');
        }
        $command->read([Roles::ADMIN], []);
        expect_true(Policy::parse(\WP_CLI::$line) === $saved['policy'], 'AI server read keeps working while AI access is off');
        $_POST = ['operation' => 'switch', 'enabled' => '1'];
        Roles::handle();
        expect_true(SiteSwitch::on() && Roles::definition(Roles::ADMIN) === $saved, 'AI switch keeps roles and versions');
        foreach ([['{"version":1}', 1], ['{"version":1,"grant":["manage_options"]}', 2], ['{"version":1,"tables":["*"]}', 2]] as [$json, $revision]) {
            expect_true(Roles::apply(Roles::ADMIN, 'test.json', $json, false, $revision) instanceof \WP_Error && Roles::definition(Roles::ADMIN) === $saved, 'AI stale, additive or invalid changes leave revisions intact');
        }
        $_POST = ['operation' => 'restore', 'role' => RoleChoice::code(Roles::ADMIN), 'revision' => 2, 'source' => 1];
        expect_true(Roles::handle()['revision'] === 3 && Roles::definition(Roles::ADMIN)['policy'] === $role['policy'], 'AI restore appends after command upload');
        $GLOBALS['ai_warnings'] = [];
        $command->apply([Roles::ADMIN, $root . '/docs/ai-hipaa.txt'], ['revision' => 3]);
        $typed = Roles::definition(Roles::ADMIN);
        expect_true($typed['policy'] == $saved['policy'] && $typed['history'][3]['file'] === 'ai-hipaa.txt' && str_starts_with(RuleText::saved($typed['history'][3]), '# Example') && str_starts_with($GLOBALS['ai_warnings'][0], 'Line 7: no plugin folder is named “wpforms”'), 'AI server command takes lines, keeps their notes and warns by line');
        foreach (['plugin: a b', ' ', 'add ability: manage_options'] as $text) {
            expect_true(Roles::apply(Roles::ADMIN, 'rules.txt', $text, false, null) instanceof \WP_Error && Roles::definition(Roles::ADMIN) === $typed, 'AI wrong, empty or adding lines from the server change nothing');
        }
        TableGuard::load([Roles::ADMIN => ['policy' => $rules]]);
        $sql = 'DELETE FROM wp_private';
        expect_true(TableGuard::filter($sql) === $sql, 'AI table guard leaves human administrators untouched');
        $current_user->caps = [Roles::ADMIN => true];
        $current_user->roles = [Roles::ADMIN];
        expect_true(!Roles::admin() && Access::role()['base'] === 'administrator', 'AI account holds its own role and cannot administer AI');
        foreach ([$sql, 'SELECT * FROM db.' . chr(96) . 'WP_PRIVATE' . chr(96), 'UPDATE wp_private SET x=1', 'SELECT * FROM wp_posts JOIN wp_private p USING(id)', 'DROP TABLE wp_private'] as $statement) {
            expect_true(TableGuard::filter($statement) === '', 'AI table guard refuses ' . $statement);
        }
        $other = 'SELECT * FROM wp_private_extra';
        expect_true(TableGuard::filter($other) === $other, 'AI similar table names stay usable');
        $current_user->caps['administrator'] = true;
        expect_true(!empty(Access::role()['locked']), 'AI Administrator locks mixed assignments');
        $current_user->caps = ['hws_ai_other' => true];
        expect_true(TableGuard::filter($sql) === $sql, 'AI table guard isolates roles');
        unset($GLOBALS['current_user'], $GLOBALS['wpdb'], $GLOBALS['wp_filter']['unrelated_alias']);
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
