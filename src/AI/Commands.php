<?php
/** Manage one site's AI rules through authenticated WP-CLI commands. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** JSON goes to stdout and diagnostics to stderr so site loops can redirect safely. */
final class Commands {
    /** Use the same human administrator boundary as the AI tab. */
    private static function authorize(): void {
        if (!Roles::admin()) {
            \WP_CLI::error('Use --user with a site administrator.');
        }
    }

    /**
     * Validate or replace the block rules of an existing AI role.
     *
     * ## OPTIONS
     *
     * <role>
     * : AI role slug.
     *
     * <file>
     * : Local .json file, or .txt file with one rule per line such as "plugin: gravityforms".
     *
     * [--dry-run]
     * : Check the complete change without saving or recording activity.
     *
     * [--revision=<number>]
     * : Refuse a change if this revision is no longer current.
     */
    public function apply(array $args, array $options): void {
        self::authorize();
        [$slug, $path] = $args;
        if (!stream_is_local($path) || str_contains($path, '://') || !is_file($path) || !is_readable($path)) {
            \WP_CLI::error('Choose a readable local .json or .txt file.');
        }
        $json = file_get_contents($path, false, null, 0, Policy::LIMIT + 1);
        if ($json === false) {
            \WP_CLI::error('Could not read the rules file.');
        }
        $revision = $options['revision'] ?? null;
        if ($revision !== null && !preg_match('/^[1-9][0-9]*$/D', (string) $revision)) {
            \WP_CLI::error('Use a positive revision number.');
        }
        $result = Roles::apply($slug, basename($path), $json, !empty($options['dry-run']), $revision === null ? null : (int) $revision);
        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());
        }
        foreach ($result['warnings'] as $warning) {
            \WP_CLI::warning($warning);
        }
        unset($result['warnings']);
        \WP_CLI::line(wp_json_encode($result, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Print only the current rules, or the current revision number.
     *
     * ## OPTIONS
     *
     * <role>
     * : AI role slug.
     *
     * [--revision]
     * : Print only the revision.
     */
    public function read(array $args, array $options): void {
        self::authorize();
        $role = Roles::definition($args[0]);
        if (!$role) {
            \WP_CLI::error('Unknown AI role on this site.');
        }
        \WP_CLI::line(!empty($options['revision']) ? (string) count($role['history'])
            : wp_json_encode($role['policy'], JSON_UNESCAPED_SLASHES));
    }

    /**
     * Print an editable inventory. Remove everything the role should retain before applying.
     *
     * ## OPTIONS
     *
     * [--page=<number>]
     * : Select one inventory page on large sites.
     */
    public function report(array $args, array $options): void {
        self::authorize();
        $page = (int) ($options['page'] ?? 1);
        // Summary: Let plugins register admin menus, then build them after WordPress finishes loading.
        // Issue: The CLI admin context builds menus at the start of init, before some plugin editors exist.
        // Solution: Bootstrap one normal CLI process with the admin flag, keeping the site and caller.
        // Test: AiPolicyTest checks the one-time report bootstrap and forwarding of the page number.
        if (!defined('WP_ADMIN')) {
            \WP_CLI::runcommand('hws ai report --page=' . $page . ' --exec=' . escapeshellarg('define("WP_ADMIN", true);'));
            return;
        }
        try {
            $pages = SiteReport::pages(SiteReport::inventory());
            if (!isset($pages[$page - 1])) {
                \WP_CLI::error('Choose a page from 1 to ' . count($pages) . '.');
            }
            if (count($pages) > 1) {
                \WP_CLI::warning('Inventory page ' . $page . ' of ' . count($pages) . '. Use --page to review all pages before combining selected restrictions.');
            }
            \WP_CLI::line($pages[$page - 1]);
        } catch (\InvalidArgumentException $error) {
            \WP_CLI::error($error->getMessage());
        }
    }
}
