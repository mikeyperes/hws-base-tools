<?php
/** Authorize each request before display, dispatch or export. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Leave unrelated screens and endpoints under their native WordPress permission checks. */
final class Requests {
    // Summary: Keep the permanent request limits separate from the site's restriction file.
    // Issue: The previous fixed set of allowed routes shut out settings, menus and third-party tools.
    // Solution: Match protected operations explicitly and then apply the document's resource rules.
    private const BLOCKED_SCREENS = ['user-new.php', 'user-edit.php', 'plugin-install.php',
        'theme-install.php', 'plugin-editor.php', 'theme-editor.php', 'authorize-application.php'];
    private const BLOCKED_ACTIONS = ['add-user', 'create-user', 'delete-user', 'promote-user', 'save-user',
        'install-plugin', 'install-theme', 'update-plugin', 'update-theme', 'delete-plugin', 'delete-theme',
        'edit-theme-plugin-file', 'create-application-password', 'delete-application-password', 'delete-application-passwords'];

    /** End direct requests without reflecting query parameters or protected values. */
    public static function refuse(): void {
        if (wp_doing_ajax()) {
            wp_send_json_error(['message' => 'AI role access denied.'], 403);
        }
        wp_die('AI role access denied.', 'Access denied', ['response' => 403]);
    }

    /** Apply identical menu and direct-address checks, including custom post type screens. */
    public static function screen(string $file, string $page, string $type, array $policy): bool {
        $blocked = array_merge($policy['screens'], $policy['menus']);
        if (RestrictedPlugins::matches('screens', $page) || RestrictedPlugins::matches('screens', $file)
            || in_array($file, self::BLOCKED_SCREENS, true) || in_array($file, $blocked, true)
            || in_array($page, $blocked, true) || Forms::blocked($page, $policy)
            || (Access::noExport($policy) && preg_match('/(?:^|[_-])export(?:[_-]|$)/i', $page))
            || in_array($type, Forms::types($policy), true) || in_array($type, $blocked, true)) {
            return false;
        }
        if ($file === 'export.php' && Access::noExport($policy)) {
            return false;
        }
        if ($policy['user_data'] && in_array($file, ['users.php', 'profile.php', 'edit-comments.php', 'comment.php', 'export-personal-data.php', 'erase-personal-data.php'], true)) {
            return false;
        }
        if (in_array('attachment', $policy['post_types'], true) && in_array($file, ['upload.php', 'media-new.php', 'media.php', 'async-upload.php'], true)) {
            return false;
        }
        return !apply_filters('hws_base_tools_ai_deny_request', false, 'admin', $file, $policy)
            && ($page === '' || !apply_filters('hws_base_tools_ai_deny_request', false, 'admin', $page, $policy));
    }

    /** Protect admin, admin-post and AJAX early enough to precede plugin handlers. */
    public static function guard(): void {
        global $pagenow;
        $role = Access::role();
        if (!$role) {
            return;
        }
        $policy = $role['policy'];
        if (!empty($role['locked']) || (is_multisite() && is_super_admin()) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST && Access::noExport($policy))) {
            self::refuse();
        }
        foreach (['post', 'post_ID', 'post_id', 'attachment_id', 'page_id', 'p', 'id', 'post_IDs'] as $key) {
            foreach ((array) ($_REQUEST[$key] ?? []) as $id) {
                if (!is_scalar($id) || (is_numeric($id) && Content::hidden(absint($id), $policy))) {
                    self::refuse();
                }
            }
        }
        if (!is_admin()) {
            return;
        }
        if (RestrictedPlugins::blocked($_GET) || RestrictedPlugins::blocked($_POST)) {
            self::refuse();
        }
        $page = $_REQUEST['page'] ?? '';
        $type = $_REQUEST['post_type'] ?? '';
        if (!is_string($page) || !is_string($type) || !self::screen((string) $pagenow, $page, $type, $policy)) {
            self::refuse();
        }
        $action = $_REQUEST['action'] ?? '';
        $tab = $_REQUEST['tab'] ?? '';
        if (!is_string($action) || !is_string($tab)) {
            self::refuse();
        }
        if (($page === 'hws-core-tools' || $action === 'hws_load_dashboard_tab') &&
            (sanitize_key($tab) === 'ai' || Forms::blocked('hws_base_tools_' . $tab, $policy))) {
            self::refuse();
        }
        if ($pagenow === 'users.php' && (in_array($action, ['delete', 'dodelete', 'remove', 'promote'], true) || isset($_REQUEST['new_role']))) {
            self::refuse();
        }
        if ($pagenow === 'options.php') {
            // Summary: Allow authorized saves but never expose the raw options table or change protected values.
            // Issue: Settings writes can name hidden options directly, before option-specific side effects run.
            // Solution: Gate bulk editor requests and strip restricted keys from registered settings groups.
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                self::refuse();
            }
            $group = sanitize_key((string) ($_POST['option_page'] ?? 'options'));
            if ($group === 'options') {
                foreach (explode(',', (string) ($_POST['page_options'] ?? '')) as $key) {
                    if (Content::privateOption(trim($key), $policy)) {
                        self::refuse();
                    }
                }
            } elseif (!self::screen('options-' . $group . '.php', $group, '', $policy)) {
                self::refuse();
            }
        }
        if (in_array($pagenow, ['admin-ajax.php', 'admin-post.php'], true)) {
            if (!self::ajax($action, $policy)) {
                self::refuse();
            }
            RestrictedPlugins::guardHook(($pagenow === 'admin-ajax.php' ? 'wp_ajax_' : 'admin_post_') . $action);
        }
    }

    /** Prevent user directory lookups, embedded data requests and unreviewed form exports. */
    public static function ajax(string $action, array $policy): bool {
        if (RestrictedPlugins::matches('ajax', $action) || str_starts_with($action, 'hws_base_tools_ai_') || in_array($action, self::BLOCKED_ACTIONS, true)
            || in_array($action, $policy['ajax'], true) || Forms::blocked($action, $policy)
            || ($policy['user_data'] && preg_match('/(?:^|[-_])(?:users?|comments?|profile|personal-data)(?:[-_]|$)/i', $action))
            || (Access::noExport($policy) && stripos($action, 'export') !== false)
            || apply_filters('hws_base_tools_ai_deny_request', false, 'ajax', $action, $policy)) {
            return false;
        }
        if (in_array('attachment', $policy['post_types'], true) && str_contains($action, 'attachment')) {
            return false;
        }
        return !($action === 'heartbeat' && !empty($_POST['data']) && ($policy['post_ids'] || $policy['user_data']));
    }

    /** Hide blocked links from both levels of the WordPress menu. */
    public static function menus(): void {
        global $menu, $submenu;
        if (!($policy = Access::policy())) {
            return;
        }
        foreach ((array) $menu as $row) {
            if (!self::link($row[2], $policy)) {
                remove_menu_page($row[2]);
            }
        }
        foreach ((array) $submenu as $parent => $items) {
            foreach ($items as $row) {
                if (!self::link($row[2], $policy)) {
                    remove_submenu_page($parent, $row[2]);
                }
            }
        }
    }

    /** Compare the target screen and type even when a menu uses URL parameters. */
    private static function link(string $link, array $policy): bool {
        parse_str((string) wp_parse_url($link, PHP_URL_QUERY), $args);
        $file = basename((string) wp_parse_url($link, PHP_URL_PATH));
        $page = (string) ($args['page'] ?? (str_ends_with($file, '.php') ? '' : $file));
        return self::screen($file, $page, (string) ($args['post_type'] ?? ''), $policy);
    }

    /** A missing REST nonce must not turn an authenticated AI request into an unrestricted public request. */
    public static function requireNonce($result) {
        if (!$result && Access::role() && empty($_REQUEST['_wpnonce']) && empty($_SERVER['HTTP_X_WP_NONCE'])) {
            return new \WP_Error('ai_nonce_required', 'An authenticated REST request is required.', ['status' => 403]);
        }
        return $result;
    }

    /** Avoid cross-plugin dashboard widgets that summarize users, submissions or private posts. */
    public static function dashboard(): void {
        global $wp_meta_boxes;
        if (($policy = Access::policy()) && Access::noExport($policy)) {
            $wp_meta_boxes['dashboard'] = [];
            remove_action('welcome_panel', 'wp_welcome_panel');
        }
    }

    /** Suppress blocked types in the WordPress REST type catalog. */
    public static function postType($response, $type) {
        $policy = Access::policy();
        if ($policy && in_array($type->name, Forms::types($policy), true) && $response instanceof \WP_REST_Response) {
            $response->set_data([]);
        }
        return $response;
    }

    /** Check even internal REST dispatches and nested paths, before a controller reads data. */
    public static function rest($result, $server, \WP_REST_Request $request) {
        if (!($policy = Access::policy())) {
            return $result;
        }
        $route = strtolower(rtrim(rawurldecode($request->get_route()), '/'));
        $denied = new \WP_Error('ai_forbidden', 'AI role access denied.', ['status' => 403]);
        foreach ($policy['rest'] as $prefix) {
            if (str_starts_with($route . '/', strtolower($prefix) . '/')) {
                return $denied;
            }
        }
        if (RestrictedPlugins::matches('rest', $route)
            || apply_filters('hws_base_tools_ai_deny_request', false, 'rest', $route, $policy)
            || Forms::blocked($route, $policy) || str_starts_with($route, '/hws-base-tools/v1/ai')
            || (Access::noExport($policy) && preg_match('~(?:^|[/_-])exports?(?:[/_-]|$)~', $route))
            || ($policy['user_data'] && preg_match('~/(?:users?|customers?|patients?|comments?|authors?|members?|orders?)(?:/|$)~', $route))) {
            return $denied;
        }
        if (preg_match('~^/wp/v2/users(?:/|$)~', $route)
            && (str_contains($route, '/application-passwords') || !in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true))) {
            return $denied;
        }
        if (preg_match('~^/wp/v2/(plugins|themes)(?:/|$)~', $route, $extension)
            && !in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            // WordPress allows status-only activation on existing plugins, never installation or removal here.
            if (RestrictedPlugins::listed(substr($route, strlen('/wp/v2/plugins/')))
                || (is_string($request['plugin']) && RestrictedPlugins::listed($request['plugin']))
                || $extension[1] !== 'plugins' || $route === '/wp/v2/plugins' || $request->get_method() === 'DELETE'
                || !in_array($request['status'], ['active', 'inactive'], true)) {
                return $denied;
            }
        }
        if ($route === '/wp/v2/settings' && !in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            foreach (array_keys($request->get_params()) as $key) {
                $option = $key === 'email' ? 'admin_email' : (string) $key;
                if (Content::privateOption($option, $policy)) {
                    return $denied;
                }
            }
        }
        $parts = explode('/', trim($route, '/'));
        $type = '';
        $id = 0;
        foreach (get_post_types([], 'objects') as $postType) {
            $base = strtolower(($postType->rest_namespace ?: 'wp/v2') . '/' . ($postType->rest_base ?: $postType->name));
            if (str_starts_with(trim($route, '/') . '/', $base . '/')) {
                $type = $postType->name;
                $id = absint(explode('/', substr(trim($route, '/'), strlen($base) + 1))[0]);
                break;
            }
        }
        if (str_starts_with($route, '/wp/v2/types/') && in_array($parts[3] ?? '', Forms::types($policy), true)) {
            return $denied;
        }
        // Summary: Allow ordinary collections while refusing author-based directory lookups.
        // Issue: REST injects empty author defaults after initial dispatch, blocking valid lists.
        // Solution: Check actual filter values in both callbacks, including internal dispatch.
        if (in_array($type, Forms::types($policy), true)
            || ($type && $id && Content::hidden($id, $policy))
            || ($policy['user_data'] && (!empty($request['author']) || !empty($request['author_exclude'])))) {
            return $denied;
        }
        return $result;
    }

    /** Strip identity links and raw private fields from allowed REST content responses. */
    public static function redact($response, $post, $request) {
        $policy = Access::policy();
        if (!$policy || !$response instanceof \WP_REST_Response) {
            return $response;
        }
        $data = $response->get_data();
        if ($policy['user_data']) {
            unset($data['author'], $data['author_email'], $data['author_name'], $data['author_url'], $data['author_avatar_urls'], $data['meta'], $data['acf']);
            $response->remove_link('author');
            $response->remove_link('replies');
        }
        if ($policy['forms']) {
            unset($data['meta'], $data['acf']);
        }
        $response->set_data($data);
        return $response;
    }

    /** Reject export routines reached without loading export.php. */
    public static function export(): void {
        if (($policy = Access::policy()) && Access::noExport($policy)) {
            self::refuse();
        }
    }

    /** Hide account and editor shortcuts for AI users. */
    public static function toolbar(\WP_Admin_Bar $bar): void {
        if (Access::role()) {
            $bar->remove_node('new-user');
            if (empty(Access::policy()['user_data'])) {
                return;
            }
            foreach (['my-account', 'user-info', 'edit-profile', 'comments'] as $node) {
                $bar->remove_node($node);
            }
            $bar->add_node(['id' => 'hws-ai-logout', 'title' => 'Log out', 'href' => wp_logout_url()]);
        }
    }
}
