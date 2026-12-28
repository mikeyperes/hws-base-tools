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

    /** Add the selected role's folders without mutating the permanent index or other users. */
    private static function selectors(string $channel, array $policy): array {
        $selectors = self::index()[$channel];
        foreach ($policy['plugins'] ?? [] as $folder) {
            $slug = strtolower($folder);
            $selectors[$channel === 'plugins' ? $slug : str_replace('_', '-', $slug)] = true;
        }
        return $selectors;
    }

    /** Accept plugin basenames and WordPress REST identifiers with the .php suffix removed. */
    public static function listed(string $file, array $policy = []): bool {
        $path = ltrim(str_replace('\\', '/', strtolower(rawurldecode($file))), '/');
        $slug = explode('/', $path)[0];
        return isset(self::selectors('plugins', $policy)[preg_replace('/\.php$/', '', $slug)]);
    }

    /** Screen and action families use a separator boundary, never an arbitrary substring. */
    public static function matches(string $channel, string $value, array $policy = []): bool {
        if ($value === '') {
            return false;
        }
        $value = str_replace('_', '-', strtolower(ltrim($value, '/')));
        foreach (self::selectors($channel, $policy) as $prefix => $_) {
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
    public static function changed($old, $new, bool $network = false, array $policy = []): bool {
        if (!is_array($new)) {
            return true;
        }
        $before = $network ? array_keys((array) $old) : (array) $old;
        $after = $network ? array_keys($new) : $new;
        foreach ([$before, $after] as $files) {
            foreach ($files as $file) {
                if (!is_string($file) || (self::listed($file, $policy) && in_array($file, $before, true) !== in_array($file, $after, true))) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Check both submitted sources so a POST field cannot mask a GET screen or bulk action. */
    public static function blocked(array $input, array $policy = []): bool {
        foreach (self::names('fields') as $key) {
            if (isset($input[$key])) {
                return true;
            }
        }
        foreach (['page' => 'screens', 'option_page' => 'screens', 'action' => 'ajax', 'action2' => 'ajax'] as $key => $channel) {
            if (isset($input[$key]) && (!is_string($input[$key]) || self::matches($channel, $input[$key], $policy))) {
                return true;
            }
        }
        foreach (['plugin', 'checked'] as $field) {
            foreach ((array) ($input[$field] ?? []) as $file) {
                if (is_string($file) && self::listed($file, $policy)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Catch additional endpoints registered by listed plugins under unrelated names. */
    public static function owns($callback, array $policy = []): bool {
        $file = self::callbackFile($callback);
        return $file !== '' && self::listed($file, $policy);
    }

    /** Resolve a callable to its real WordPress plugin basename, including registered symlinks. */
    private static function callbackFile($callback): string {
        if (!is_callable($callback)) {
            return '';
        }
        try {
            $file = (new \ReflectionFunction(\Closure::fromCallable($callback)))->getFileName();
        } catch (\Throwable $error) {
            return '';
        }
        if (!$file) {
            return '';
        }
        if (str_starts_with($file, WP_PLUGIN_DIR . '/')) {
            return substr($file, strlen(WP_PLUGIN_DIR) + 1);
        }
        return function_exists('plugin_basename') && !str_starts_with($file, ABSPATH) ? plugin_basename($file) : '';
    }

    /** Resolve each registered handler once per inspection, regardless of the displayed page label. */
    private static function hookFiles(string $hook): array {
        global $wp_filter;
        $files = [];
        foreach ($wp_filter[$hook]->callbacks ?? [] as $callbacks) {
            foreach ($callbacks as $handler) {
                if ($file = self::callbackFile($handler['function'])) {
                    $files[] = $file;
                }
            }
        }
        return $files;
    }

    /** Check the actual admin screen, AJAX or admin-post handler before dispatch. */
    public static function ownsHook(string $hook, array $policy): bool {
        foreach (self::hookFiles($hook) as $file) {
            if (self::listed($file, $policy)) {
                return true;
            }
        }
        return false;
    }

    /** Refuse the handler before dispatch, including actions registered late. */
    public static function guardHook(string $hook, array $policy): void {
        if (self::ownsHook($hook, $policy)) {
            Requests::refuse();
        }
    }

    /** Check screen callbacks after WordPress resolves the plugin page hook. */
    public static function screen(\WP_Screen $screen): void {
        if ($policy = Access::policy()) {
            self::guardHook($screen->id, $policy);
            self::guardHook('load-' . $screen->id, $policy);
            if (!Requests::screen($screen->id, '', (string) $screen->post_type, $policy)) {
                Requests::refuse();
            }
        }
    }

    /** Remember the registering plugin, since WordPress's REST posts controller lives in Core. */
    public static function registeredType(string $name, \WP_Post_Type $type): void {
        if ($type->_builtin) {
            return;
        }
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 16) as $frame) {
            $file = $frame['file'] ?? '';
            if (str_starts_with($file, WP_PLUGIN_DIR . '/')) {
                self::$owners[$name] = substr($file, strlen(WP_PLUGIN_DIR) + 1);
                self::$contentCaps = null;
                return;
            }
        }
    }

    // A plugin using a standard permission does not own that permission.
    private const SHARED = ['read', 'manage_options', 'edit_theme_options', 'activate_plugins',
        'manage_categories', 'upload_files', 'moderate_comments', 'list_users', 'customize',
        'edit_posts', 'edit_pages', 'publish_posts', 'publish_pages', 'import', 'export'];

    private static array $owners = [];
    private static ?array $contentCaps = null;
    private static array $menuCaps = [];

    /** Record a non-shared menu permission for the plugin whose callback renders the page. */
    public static function menuCapabilities(array $pages): void {
        $owned = [];
        $shared = [];
        foreach ($pages as [$hook, $cap]) {
            if (in_array($cap, self::SHARED, true)) {
                continue;
            }
            $files = self::hookFiles($hook);
            if (!$files) {
                $shared[$cap] = true;
            }
            foreach ($files as $file) {
                $owned[$cap][explode('/', $file)[0]] = $file;
            }
        }
        self::$menuCaps = [];
        foreach (array_diff_key($owned, $shared) as $cap => $files) {
            if (count($files) === 1) {
                self::$menuCaps[$cap] = reset($files);
            }
        }
    }

    /** Restrict the plugin's content through ordinary WordPress screens and collection APIs. */
    public static function types(array $policy): array {
        $types = self::names('types');
        if (empty($policy['plugins'])) {
            return $types;
        }
        foreach (self::$owners as $name => $file) {
            if (self::listed($file, $policy)) {
                $types[] = $name;
            }
        }
        return $types;
    }

    /** Refuse dedicated plugin namespaces and custom content capabilities, keeping shared primitives. */
    public static function denies(string $cap, array $policy): bool {
        if (in_array($cap, self::names('caps'), true)) {
            return true;
        }
        if (empty($policy['plugins']) || in_array($cap, self::SHARED, true)) {
            return false;
        }
        if (isset(self::$menuCaps[$cap]) && self::listed(self::$menuCaps[$cap], $policy)) {
            return true;
        }
        if (self::$contentCaps === null && self::$owners) {
            $shared = self::SHARED;
            foreach (get_post_types(['_builtin' => true], 'objects') as $type) {
                $shared = array_merge($shared, array_values((array) $type->cap));
            }
            self::$contentCaps = [];
            foreach (self::$owners as $type => $file) {
                if ($object = get_post_type_object($type)) {
                    foreach (array_diff((array) $object->cap, $shared) as $custom) {
                        self::$contentCaps[$custom][] = $file;
                    }
                }
            }
        }
        foreach (self::$contentCaps[$cap] ?? [] as $file) {
            if (self::listed($file, $policy)) {
                return true;
            }
        }
        // WordPress keeps no owner for primitive abilities. Only infer a complete folder namespace.
        $name = str_replace('_', '-', strtolower($cap));
        foreach ($policy['plugins'] as $folder) {
            $prefix = str_replace('_', '-', strtolower($folder));
            if (str_starts_with($name, $prefix . '-') || str_ends_with($name, '-' . $prefix)
                || str_contains($name, '-' . $prefix . '-')) {
                return true;
            }
        }
        return false;
    }

    /** Refuse activation callbacks before they can modify plugin data. */
    public static function changing(string $file): void {
        if (($policy = Access::policy()) && self::listed($file, $policy)) {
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
