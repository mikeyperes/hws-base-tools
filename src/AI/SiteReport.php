<?php
/** Build an editable policy from the selected site's registered identifiers only. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use HWS\BaseTools\Newsletter\NewsletterModule;

/** Inventory names without exporting entries, settings, account details or table contents. */
final class SiteReport {
    /** Use WordPress registries and scope table discovery to the current installation. */
    public static function inventory(): array {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugins = [];
        foreach (array_keys(get_plugins()) as $file) {
            $plugins[] = str_contains($file, '/') ? explode('/', $file)[0] : basename($file, '.php');
        }
        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix) . '%'));
        if ($wpdb->last_error) {
            throw new \InvalidArgumentException('Cannot list the site tables.');
        }
        if (is_multisite() && $wpdb->prefix === $wpdb->base_prefix) {
            $tables = array_filter($tables, static fn($name) => !preg_match('/^[0-9]+_/', substr($name, strlen($wpdb->prefix))));
        }
        $caps = [];
        foreach (wp_roles()->roles as $name => $role) {
            if (!str_starts_with($name, Roles::PREFIX)) {
                $caps += array_filter($role['capabilities']);
            }
        }
        return ['plugins' => $plugins, 'menus' => self::menus(), 'post_types' => array_keys(get_post_types()),
            'forms' => self::forms(), 'tables' => $tables, 'deny' => array_keys($caps)];
    }

    /** Build the same menu WordPress shows the selected administrator, including plugin submenus. */
    private static function menus(): array {
        // Summary: Share WordPress's menu sorting arrays with its global comparison function.
        // Issue: A menu-order filter otherwise reads null arrays when the menu loads in a method.
        // Solution: Use the same global variables as wp-admin before including its menu builder.
        global $menu_order, $default_menu_order, $compat;
        global $menu, $submenu, $pagenow, $typenow, $taxnow, $plugin_page, $parent_file, $submenu_file,
            $admin_page_hooks, $_registered_pages, $_parent_pages, $_wp_real_parent_file,
            $_wp_menu_nopriv, $_wp_submenu_nopriv, $self, $current_user, $wp_version, $wpdb;
        if (!did_action('admin_menu')) {
            if (!is_admin()) {
                \WP_CLI::warning('Administration is disabled in this process. The menu list may be incomplete.');
            }
            require_once ABSPATH . 'wp-admin/includes/admin.php';
            $pagenow = $self = 'index.php';
            set_current_screen('dashboard');
            require_once ABSPATH . 'wp-admin/menu.php';
        }
        $names = [];
        foreach (array_merge([(array) $menu], array_values((array) $submenu)) as $rows) {
            foreach ($rows as $row) {
                $link = (string) ($row[2] ?? '');
                if (!$link || str_starts_with($link, 'separator') || wp_parse_url($link, PHP_URL_HOST)) {
                    continue;
                }
                parse_str((string) wp_parse_url(html_entity_decode($link, ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $args);
                $names[] = (string) ($args['page'] ?? $args['post_type'] ?? wp_parse_url($link, PHP_URL_PATH));
            }
        }
        return $names;
    }

    /** Read form identifiers from the provider's registry or saved form definitions. */
    private static function forms(): array {
        global $wpdb;
        $forms = [];
        foreach (['wpforms' => 'wpforms', 'wpcf7_contact_form' => 'cf7'] as $type => $provider) {
            if (post_type_exists($type)) {
                foreach (get_posts(['post_type' => $type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']) as $id) {
                    $forms[] = $provider . ':' . $id;
                }
            }
        }
        if (class_exists('GFAPI')) {
            foreach (\GFAPI::get_forms(null) as $form) {
                $forms[] = 'gravity:' . $form['id'];
            }
        }
        if (shortcode_exists('hws_newsletter')) {
            foreach (array_merge(['default'], array_keys(NewsletterModule::newsletters())) as $id) {
                $forms[] = 'core:' . $id;
            }
        }
        if (defined('ELEMENTOR_VERSION')) {
            $cursor = 0;
            do {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT m.meta_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id
                    WHERE m.meta_id > %d AND m.meta_key='_elementor_data' AND m.meta_value LIKE %s
                    AND p.post_type <> 'revision' AND p.post_status <> 'trash' ORDER BY m.meta_id LIMIT 10",
                    $cursor, '%"form"%'));
                if ($wpdb->last_error) {
                    throw new \InvalidArgumentException('Cannot inspect Elementor form definitions.');
                }
                foreach ($rows as $row) {
                    $cursor = (int) $row->meta_id;
                    self::widgets((array) json_decode($row->meta_value, true), $forms);
                }
            } while (count($rows) === 10);
        }
        return $forms;
    }

    /** Match internal Elementor widget IDs, including widgets inside nested containers. */
    private static function widgets(array $nodes, array &$forms): void {
        foreach ($nodes as $node) {
            if (($node['widgetType'] ?? '') === 'form' && isset($node['id'])) {
                $forms[] = 'elementor:' . $node['id'];
            }
            if (!empty($node['elements']) && is_array($node['elements'])) {
                self::widgets($node['elements'], $forms);
            }
        }
    }

    /** Keep each page parseable under the existing item and byte limits without silent truncation. */
    public static function pages(array $inventory): array {
        $blank = ['version' => 1] + array_fill_keys(array_keys($inventory), []);
        $pages = [$blank];
        foreach ($inventory as $field => $values) {
            $values = array_unique($values);
            sort($values, SORT_STRING);
            $page = 0;
            foreach ($values as $value) {
                if (!Policy::identifier($field, (string) $value)) {
                    \WP_CLI::warning('Unrepresentable ' . $field . ' identifier skipped: ' . json_encode($value));
                    continue;
                }
                while (isset($pages[$page]) && (count($pages[$page][$field]) >= Policy::ITEMS
                    || strlen(json_encode($pages[$page], JSON_UNESCAPED_SLASHES)) + strlen($value) + 4 >= Policy::LIMIT)) {
                    ++$page;
                }
                $pages[$page] ??= $blank;
                $pages[$page][$field][] = (string) $value;
            }
        }
        return array_map(static function (array $page): string {
            $json = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            Policy::parse($json);
            return $json;
        }, $pages);
    }
}
