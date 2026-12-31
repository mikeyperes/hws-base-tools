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
        'theme-install.php', 'plugin-editor.php', 'theme-editor.php', 'authorize-application.php',
        'update-core.php', 'rank-math-role-manager'];
    private const BLOCKED_ACTIONS = ['add-user', 'create-user', 'delete-user', 'promote-user', 'save-user',
        'install-plugin', 'install-theme', 'update-plugin', 'update-theme', 'delete-plugin', 'delete-theme',
        'edit-theme-plugin-file', 'create-application-password', 'delete-application-password', 'delete-application-passwords'];

    // Summary: Name the Wordfence saves that change an account's second sign-in step, with the field naming the account.
    // Issue: Two of them reset or end another person's grace period under the general settings permission.
    // Solution: Compare the account itself, so an AI account can still set up its own two-factor sign-in.
    // Test: AiPolicyTest, "AI sign-in security".
    private const SIGN_IN_ACTIONS = [
        'wordfence_ls_activate' => 'user', 'wordfence_ls_deactivate' => 'user', 'wordfence_ls_regenerate' => 'user',
        'wordfence_ls_begin_passkey_registration' => 'user', 'wordfence_ls_finish_passkey_registration' => 'user',
        'wordfence_ls_remove_passkey' => 'user', 'wordfence_ls_set_passkey_password_auth' => 'user',
        'wordfence_ls_reset_2fa_grace_period' => 'user_id', 'wordfence_ls_revoke_2fa_grace_period' => 'user_id',
    ];

    /** End direct requests without reflecting query parameters or protected values. */
    public static function refuse(): void {
        if (wp_doing_ajax()) {
            wp_send_json_error(['message' => 'AI role access denied.'], 403);
        }
        wp_die('AI role access denied.', 'Access denied', ['response' => 403]);
    }

    /** Refuse a sign-in security save unless it names the account that sent it. */
    public static function signIn(string $action, array $input, int $self): bool {
        $field = self::SIGN_IN_ACTIONS[$action] ?? '';
        return $field === '' || ($self > 0 && is_scalar($input[$field] ?? null) && (int) $input[$field] === $self);
    }

    /** Recognize Rank Math's .htaccess and role saves, in its current endpoint and its older form. */
    public static function serverSave(array $input): bool {
        // Summary: Detect the two Rank Math saves that reach beyond search engine settings.
        // Issue: They share one address with ordinary SEO settings, so blocking the address would block those too.
        // Solution: Refuse only the role type and a save that switches .htaccess editing on.
        // Test: AiPolicyTest, "AI Rank Math".
        $settings = is_array($input['settings'] ?? null) ? $input['settings'] : [];
        return ($input['type'] ?? '') === 'roleCapabilities' || !empty($settings['htaccess_allow_editing'])
            || !empty($input['htaccess_accept_changes']);
    }

    /** Apply identical menu and direct-address checks, including custom post type screens. */
    public static function screen(string $file, string $page, string $type, array $policy): bool {
        $blocked = array_merge($policy['screens'], $policy['menus']);
        if (RestrictedPlugins::matches('screens', $page, $policy) || RestrictedPlugins::matches('screens', $file, $policy)
            || in_array($file, self::BLOCKED_SCREENS, true) || in_array($page, self::BLOCKED_SCREENS, true) || Policy::matches($blocked, $file)
            || Policy::matches($blocked, $page) || Forms::blocked($page, $policy)
            || (Access::noExport($policy) && preg_match('/(?:^|[_-])export(?:[_-]|$)/i', $page))
            || in_array($type, Forms::types($policy), true) || Policy::matches($blocked, $type)) {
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
        if (self::namesHidden($policy)) {
            self::refuse();
        }
        if (!is_admin()) {
            return;
        }
        if (RestrictedPlugins::blocked($_GET, $policy) || RestrictedPlugins::blocked($_POST, $policy) || !empty($_POST['htaccess_accept_changes'])) {
            self::refuse();
        }
        // A POST value must not mask a different screen or action in the URL.
        foreach ([$_GET, $_POST] as $input) {
            if (!is_string($input['post_type'] ?? '') || !self::screen((string) $pagenow, $input['page'] ?? '', $input['post_type'] ?? '', $policy)
                || (in_array($pagenow, ['admin-ajax.php', 'admin-post.php'], true) && isset($input['action'])
                    && !self::ajax($input['action'], $policy))) {
                self::refuse();
            }
        }
        $page = $_REQUEST['page'] ?? '';
        $type = $_REQUEST['post_type'] ?? '';
        if (!is_string($page) || !is_string($type) || !self::screen((string) $pagenow, $page, $type, $policy)) {
            self::refuse();
        }
        // Summary: Refuse exports started by a list's bulk action or a direct link.
        // Issue: With templates visible, Elementor's template exports were reachable outside the export screen.
        // Solution: Apply the export limit to the action fields of every admin request.
        if (Access::noExport($policy) && self::exports($_REQUEST)) {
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
            if (!self::signIn($action, wp_unslash($_POST), get_current_user_id())) {
                self::refuse();
            }
            self::dispatch();
        }
    }

    /** Find a request field that names an item the role must not see. */
    private static function namesHidden(array $policy): bool {
        foreach (['post', 'post_ID', 'post_id', 'attachment_id', 'page_id', 'p', 'id', 'post_IDs'] as $key) {
            foreach ((array) ($_REQUEST[$key] ?? []) as $id) {
                if (!is_scalar($id) || (is_numeric($id) && Content::hidden(absint($id), $policy))) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Catch handlers added after the early admin guard, before WordPress dispatches them. */
    public static function dispatch(): void {
        global $pagenow;
        if (in_array($pagenow, ['admin-ajax.php', 'admin-post.php'], true) && ($policy = Access::policy())) {
            $action = $_REQUEST['action'] ?? '';
            if (!is_string($action) || !self::ajax($action, $policy)) {
                self::refuse();
            }
            RestrictedPlugins::guardHook(($pagenow === 'admin-ajax.php' ? 'wp_ajax_' : 'admin_post_') . $action, $policy);
        }
    }

    /** Tell whether an admin request names an export action. */
    public static function exports(array $input): bool {
        foreach (['action', 'action2', 'library_action'] as $field) {
            if (is_string($input[$field] ?? null) && preg_match('/(?:^|[_-])export(?:[_-]|$)/i', $input[$field])) {
                return true;
            }
        }
        return false;
    }

    // Summary: Judge the Elementor editor's requests by the actions inside them.
    // Issue: Closing the whole channel for a form rule stopped the editor from loading or saving anything.
    // Solution: Hold every inner action to the same limits as a direct one, and refuse a list that cannot be read.
    // Test: tests/ai-accounts.php, "AI Elementor".
    public static function editor(mixed $actions, array $policy): bool {
        if ($actions === null || $actions === '') {
            return true;
        }
        $list = is_string($actions) ? json_decode($actions, true) : null;
        if (!is_array($list)) {
            return false;
        }
        foreach ($list as $item) {
            $name = is_array($item) ? ($item['action'] ?? null) : null;
            if (!is_string($name) || $name === 'elementor_ajax' || !self::ajax($name, $policy)) {
                return false;
            }
        }
        return true;
    }

    /** Prevent user directory lookups, embedded data requests and unreviewed form exports. */
    public static function ajax(string $action, array $policy): bool {
        if (RestrictedPlugins::matches('ajax', $action, $policy) || str_starts_with($action, 'hws_base_tools_ai_') || in_array($action, self::BLOCKED_ACTIONS, true)
            || Policy::matches($policy['ajax'], $action) || Forms::blocked($action, $policy)
            || ($policy['user_data'] && preg_match('/(?:^|[-_])(?:users?|comments?|profile|personal-data)(?:[-_]|$)/i', $action))
            || (Access::noExport($policy) && stripos($action, 'export') !== false)
            || apply_filters('hws_base_tools_ai_deny_request', false, 'ajax', $action, $policy)) {
            return false;
        }
        if ($action === 'elementor_ajax' && !self::editor(isset($_REQUEST['actions']) ? wp_unslash($_REQUEST['actions']) : null, $policy)) {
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
        $policy = Access::policy();
        if (!empty($policy['plugins']) || (!$policy && ($_GET['tab'] ?? '') === 'ai' && Roles::admin())) {
            $pages = [];
            foreach (['' => (array) $menu] + (array) $submenu as $parent => $items) {
                foreach ($items as $row) {
                    $pages[] = [get_plugin_page_hookname($row[2], (string) $parent), $row[1]];
                }
            }
            RestrictedPlugins::menuCapabilities($pages);
        }
        if (!$policy) {
            return;
        }
        foreach ((array) $menu as $row) {
            if (!self::link($row[2], $policy) || self::pluginPage($row[2], '', $policy)) {
                remove_menu_page($row[2]);
            }
        }
        foreach ((array) $submenu as $parent => $items) {
            foreach ($items as $row) {
                if (!self::link($row[2], $policy) || self::pluginPage($row[2], (string) $parent, $policy)) {
                    remove_submenu_page($parent, $row[2]);
                }
            }
        }
    }

    /** Inspect the actual menu callback even if the slug bears no resemblance to its folder. */
    private static function pluginPage(string $slug, string $parent, array $policy): bool {
        $hook = get_plugin_page_hookname($slug, $parent);
        $owned = RestrictedPlugins::ownsHook($hook, $policy) || RestrictedPlugins::ownsHook('load-' . $hook, $policy);
        if ($owned && ($slug === ($_GET['page'] ?? null) || $slug === ($_POST['page'] ?? null))) {
            self::refuse();
        }
        return $owned;
    }

    /** Compare the target screen and type even when a menu uses URL parameters. */
    private static function link(string $link, array $policy): bool {
        parse_str((string) wp_parse_url($link, PHP_URL_QUERY), $args);
        $file = basename((string) wp_parse_url($link, PHP_URL_PATH));
        $page = (string) ($args['page'] ?? (str_ends_with($file, '.php') ? '' : $file));
        if (!isset($args['page']) && str_contains($link, '/') && !str_contains($link, '://') && !str_starts_with($link, '/')) {
            $page = (string) wp_parse_url($link, PHP_URL_PATH);
        }
        return self::screen($file, $page, (string) ($args['post_type'] ?? ''), $policy);
    }

    /** A missing REST nonce must not turn an authenticated AI request into an unrestricted public request. */
    public static function requireNonce($result) {
        if (is_wp_error($result) || !($role = Access::role())) {
            return $result;
        }
        if (!$result && empty($_REQUEST['_wpnonce']) && empty($_SERVER['HTTP_X_WP_NONCE'])) {
            return new \WP_Error('ai_nonce_required', 'An authenticated REST request is required.', ['status' => 403]);
        }
        // Summary: Run the early account checks for a request signed in with an app key.
        // Issue: WordPress identifies such a request only after the early guard has run, so that guard saw nobody.
        // Solution: WordPress has just confirmed the key, which is why the result is already true. Check again here,
        // before any address answers.
        // Test: tests/ai-accounts.php, "AI key request".
        if ($result === true && (!empty($role['locked']) || (is_multisite() && is_super_admin()) || self::namesHidden($role['policy']))) {
            return new \WP_Error('ai_forbidden', 'AI role access denied.', ['status' => 403]);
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
        if (RestrictedPlugins::matches('rest', $route, $policy)
            || apply_filters('hws_base_tools_ai_deny_request', false, 'rest', $route, $policy)
            || Forms::blocked($route, $policy) || str_starts_with($route, '/hws-base-tools/v1/ai')
            || (Access::noExport($policy) && preg_match('~(?:^|[/_-])exports?(?:[/_-]|$)~', $route))
            || ($policy['user_data'] && preg_match('~/(?:users?|customers?|patients?|comments?|authors?|members?|orders?)(?:/|$)~', $route))) {
            return $denied;
        }
        if (str_starts_with($route, '/rankmath/v1/') && self::serverSave($request->get_params())) {
            return $denied;
        }
        if (preg_match('~^/wp/v2/users(?:/|$)~', $route)
            && (str_contains($route, '/application-passwords') || !in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true))) {
            return $denied;
        }
        if (preg_match('~^/wp/v2/(plugins|themes)(?:/|$)~', $route, $extension)
            && !in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            // WordPress allows status-only activation on existing plugins, never installation or removal here.
            if (RestrictedPlugins::listed(substr($route, strlen('/wp/v2/plugins/')), $policy)
                || (is_string($request['plugin']) && RestrictedPlugins::listed($request['plugin'], $policy))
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

    /** Tell whether the bar at the top still names the signed-in account, by the same rules toolbar() removes it with. */
    public static function namesAccount(array $policy): bool {
        return empty($policy['user_data']) && self::link(admin_url('profile.php'), $policy);
    }

    /** Hide account and editor shortcuts for AI users. */
    public static function toolbar(\WP_Admin_Bar $bar): void {
        if ($policy = Access::policy()) {
            foreach ((array) $bar->get_nodes() as $node) {
                if (!empty($node->href) && !self::link($node->href, $policy)) {
                    $bar->remove_node($node->id);
                }
            }
            $bar->remove_node('new-user');
            if (empty($policy['user_data'])) {
                return;
            }
            foreach (['my-account', 'user-info', 'edit-profile', 'comments'] as $node) {
                $bar->remove_node($node);
            }
            $bar->add_node(['id' => 'hws-ai-logout', 'title' => 'Log out', 'href' => wp_logout_url()]);
        }
    }
}
