<?php
/** Run AI policy regression cases in the plugin's existing offline test harness. */
declare(strict_types=1);

namespace HWS\BaseTools\Tests;

use HWS\BaseTools\AI\{Access, Forms, Policy, Requests};

/** Exercise production parsing, resource selectors and allowlists without touching live records. */
final class AiPolicyTest {
    /** Verify the exact shipped example, strict failures and immutable capability ceilings. */
    public static function run(string $root): void {
        foreach (['Access', 'Forms', 'Policy', 'Requests'] as $name) {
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
        foreach (['users.php', 'export.php', 'profile.php', 'plugin-editor.php', 'theme-editor.php', 'plugin-install.php', 'options.php'] as $screen) {
            expect_true(!Requests::screen($screen, '', '', $sample), 'AI screen blocked ' . $screen);
        }
        expect_true(!Requests::screen('edit.php', '', 'patient', $sample), 'AI hidden post type');
        expect_true(Requests::screen('edit.php', '', 'post', $sample), 'AI normal posts remain available');
        expect_true(!Requests::ajax('hws_base_tools_ai_save', $defaults), 'AI cannot alter rules');
        expect_true(Requests::ajax('rest-nonce', $sample), 'AI editor can request a REST nonce');
        foreach (['create_users','edit_users','delete_users','promote_users','manage_options','activate_plugins','install_plugins','edit_plugins','edit_themes','unfiltered_html','administrator'] as $cap) {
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
            Policy::parse($json);
        } catch (\InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
        expect_true(str_contains($error, $field), 'AI invalid document reports ' . $field);
    }
}
