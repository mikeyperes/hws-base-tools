<?php
/** Identify installed tools that can write executable code, replace files or change the database. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Shared permissions such as manage_options stay available outside these tools. */
final class RestrictedPlugins {
    // Summary: Keep the permanent exclusions independent of role inheritance and uploaded policy.
    // Issue: A plugin can expose a PHP editor under an otherwise ordinary WordPress permission.
    // Solution: Identify the plugin, its own capabilities and every supported entry point together.
    private const TOOLS = [
        'code-snippets' => [
            'screens' => ['snippets', 'add-snippet', 'edit-snippet', 'import-code-snippets', 'snippets-settings'],
            'caps' => ['manage_snippets', 'manage_network_snippets'],
            'ajax' => ['code_snippets', 'snippets'], 'rest' => ['code-snippets'],
            'filters' => ['code_snippets_cap', 'code_snippets_network_cap'],
        ],
        'code-snippets-pro' => [],
        'insert-headers-and-footers' => [
            'screens' => ['wpcode'], 'caps' => ['wpcode_edit_snippets', 'wpcode_activate_snippets', 'wpcode_manage_settings'],
            'ajax' => ['wpcode'], 'rest' => ['wpcode'], 'types' => ['wpcode'],
        ],
        'wpcode-premium' => ['screens' => ['wpcode'], 'ajax' => ['wpcode'], 'rest' => ['wpcode']],
        'wp-crontrol' => [
            'screens' => ['crontrol'], 'ajax' => ['crontrol'], 'rest' => ['crontrol'],
            'fields' => ['crontrol_action'], 'caps' => ['manage_cron', 'edit_cron_events'],
        ],
        'wp-file-manager' => [
            'screens' => ['wp_file_manager', 'wp_file_manager_pro'], 'caps' => ['manage_file_manager'],
            'ajax' => ['mk_file_folder_manager', 'mk_file_manager', 'wp_file_manager'], 'rest' => ['file-manager'],
        ],
        'wp-file-manager-pro' => [],
        'file-manager-advanced' => [
            'screens' => ['file_manager_advanced', 'advanced_file_manager'], 'ajax' => ['fma', 'afm'],
            'rest' => ['fma'], 'caps' => ['manage_advanced_file_manager'],
        ],
        'wpide' => ['screens' => ['wpide-editor'], 'caps' => ['wpide_edit_files']],
        'theme-editor' => ['screens' => ['theme_editor', 'plugin_editor'], 'ajax' => ['theme_editor', 'plugin_editor']],
        'plugin-editor' => [],
        'wp-phpmyadmin-extension' => ['screens' => ['wp-phpmyadmin', 'phpmyadmin'], 'ajax' => ['wp_phpmyadmin'], 'rest' => ['phpmyadmin']],
        'adminer' => ['screens' => ['adminer.php'], 'caps' => ['manage_database']],
        'wp-adminer' => [],
        'wp-dbmanager' => ['screens' => ['wp-dbmanager', 'database-manager'], 'caps' => ['manage_database'], 'ajax' => ['dbmanager']],
        'wp-all-import' => ['screens' => ['pmxi'], 'caps' => ['manage_imports'], 'ajax' => ['pmxi'], 'rest' => ['pmxi']],
        'wp-all-import-pro' => [],
        'all-in-one-wp-migration' => [
            'screens' => ['ai1wm'], 'caps' => ['ai1wm_export', 'ai1wm_import', 'ai1wm_backup'],
            'ajax' => ['ai1wm'], 'rest' => ['ai1wm'],
        ],
        'duplicator' => ['screens' => ['duplicator'], 'ajax' => ['duplicator'], 'caps' => ['export_duplicator']],
        'duplicator-pro' => ['screens' => ['duplicator-pro'], 'ajax' => ['duplicator_pro']],
        'worker' => ['screens' => ['mwp-support', 'managewp'], 'ajax' => ['mwp', 'managewp'], 'rest' => ['managewp']],
        'gplvault-updater' => ['screens' => ['gplvault'], 'ajax' => ['gplvault'], 'rest' => ['gplvault']],
    ];

    /** Build a request-local lookup once. Trusted extensions can only add selectors. */
    private static function index(): array {
        static $index;
        if (isset($index)) {
            return $index;
        }
        $tools = array_merge_recursive(self::TOOLS, (array) apply_filters('hws_base_tools_ai_restricted_plugins', []));
        $index = array_fill_keys(['plugins', 'screens', 'ajax', 'rest', 'caps', 'types', 'fields', 'filters'], []);
        foreach ($tools as $slug => $rules) {
            if (!is_string($slug) || !is_array($rules) || !preg_match('/^[a-z0-9_-]+$/D', $slug)) {
                continue;
            }
            $index['plugins'][$slug] = true;
            foreach (['screens', 'ajax', 'rest'] as $channel) {
                $index[$channel][str_replace('_', '-', $slug)] = true;
            }
            foreach (['screens', 'ajax', 'rest', 'caps', 'types', 'fields', 'filters'] as $key) {
                foreach ((array) ($rules[$key] ?? []) as $selector) {
                    if (is_string($selector) && $selector !== '') {
                        $name = in_array($key, ['screens', 'ajax', 'rest'], true) ? str_replace('_', '-', strtolower($selector)) : $selector;
                        $index[$key][$name] = true;
                    }
                }
            }
        }
        return $index;
    }

    /** Accept plugin basenames and WordPress REST identifiers with the .php suffix removed. */
    public static function listed(string $file): bool {
        $path = ltrim(str_replace('\\', '/', strtolower(rawurldecode($file))), '/');
        $slug = explode('/', $path)[0];
        return isset(self::index()['plugins'][preg_replace('/\.php$/', '', $slug)]);
    }

    /** Screen and action families use a separator boundary, never an arbitrary substring. */
    public static function matches(string $channel, string $value): bool {
        if ($value === '') {
            return false;
        }
        $value = str_replace('_', '-', strtolower(ltrim($value, '/')));
        foreach (self::index()[$channel] as $prefix => $_) {
            if ($value === (string) $prefix || (str_starts_with($value, (string) $prefix)
                && str_contains('-/.&', $value[strlen((string) $prefix)]))) {
                return true;
            }
        }
        return false;
    }

    /** Return exact names for capabilities, protected content types and integration hooks. */
    public static function names(string $key): array {
        return array_keys(self::index()[$key]);
    }

    /** Compare both old and new membership without blocking changes to unrelated plugins. */
    public static function changed($old, $new, bool $network = false): bool {
        if (!is_array($new)) {
            return true;
        }
        $before = $network ? array_keys((array) $old) : (array) $old;
        $after = $network ? array_keys($new) : $new;
        foreach ([$before, $after] as $files) {
            foreach ($files as $file) {
                if (!is_string($file) || (self::listed($file) && in_array($file, $before, true) !== in_array($file, $after, true))) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Check both submitted sources so a POST field cannot mask a GET screen or bulk action. */
    public static function blocked(array $input): bool {
        foreach (self::names('fields') as $key) {
            if (isset($input[$key])) {
                return true;
            }
        }
        foreach (['page' => 'screens', 'option_page' => 'screens', 'action' => 'ajax', 'action2' => 'ajax'] as $key => $channel) {
            if (isset($input[$key]) && (!is_string($input[$key]) || self::matches($channel, $input[$key]))) {
                return true;
            }
        }
        foreach (['plugin', 'checked'] as $field) {
            foreach ((array) ($input[$field] ?? []) as $file) {
                if (is_string($file) && self::listed($file)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Catch additional endpoints registered by listed plugins under unrelated names. */
    public static function owns($callback): bool {
        if (!is_callable($callback)) {
            return false;
        }
        try {
            $file = (new \ReflectionFunction(\Closure::fromCallable($callback)))->getFileName();
        } catch (\Throwable $error) {
            return false;
        }
        $root = WP_PLUGIN_DIR . '/';
        return $file && str_starts_with($file, $root) && self::listed(substr($file, strlen($root)));
    }

    /** Check the actual admin screen, AJAX or admin-post handler before dispatch. */
    public static function guardHook(string $hook): void {
        global $wp_filter;
        foreach ($wp_filter[$hook]->callbacks ?? [] as $callbacks) {
            foreach ($callbacks as $handler) {
                if (self::owns($handler['function'])) {
                    Requests::refuse();
                }
            }
        }
    }

    /** Check screen callbacks after WordPress resolves the plugin page hook. */
    public static function screen(\WP_Screen $screen): void {
        if (Access::role()) {
            self::guardHook($screen->id);
        }
    }

    /** Refuse activation callbacks before they can modify plugin data. */
    public static function changing(string $file): void {
        if (Access::role() && self::listed($file)) {
            Requests::refuse();
        }
    }

    /** Replace shared capabilities only in plugins that expose a dedicated capability filter. */
    public static function capability($cap) {
        return Access::role() ? 'do_not_allow' : $cap;
    }

    /** List installed matches, including inactive plugins that may otherwise be switched on. */
    public static function installed(): array {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $found = [];
        foreach (get_plugins() as $file => $data) {
            if (self::listed($file)) {
                $found[] = $data['Name'] . ' (' . (is_plugin_active($file) ? 'active' : 'inactive') . ')';
            }
        }
        return $found;
    }
}
