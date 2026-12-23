<?php
/** Authorize each request before display, dispatch or export. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Allow known content operations, closing unreviewed plugin endpoints by default. */
final class Requests {
    private const SCREENS = [
        'index.php', 'edit.php', 'post.php', 'post-new.php', 'edit-tags.php', 'term.php',
        'upload.php', 'media-new.php', 'media.php', 'async-upload.php', 'edit-comments.php',
        'comment.php', 'users.php', 'export.php', 'link-manager.php', 'link.php', 'link-add.php',
        'load-scripts.php', 'load-styles.php', 'admin-ajax.php',
    ];
    private const AJAX = [
        'heartbeat', 'autosave', 'inline-save', 'editpost', 'get-permalink', 'sample-permalink',
        'wp-remove-post-lock', 'closed-postboxes', 'meta-box-order', 'hidden-columns',
        'query-attachments', 'upload-attachment', 'save-attachment', 'send-attachment-to-editor',
        'delete-post', 'trash-post', 'untrash-post', 'get-tagcloud', 'ajax-tag-search',
        'add-tag', 'inline-save-tax', 'delete-tag', 'wp-link-ajax', 'rest-nonce',
    ];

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
        if ($page !== '' || !in_array($file, self::SCREENS, true) || in_array($file, $blocked, true)
            || in_array($type, Forms::types($policy), true) || in_array($type, $blocked, true)) {
            return false;
        }
        if ($file === 'export.php' && Access::noExport($policy)) {
            return false;
        }
        if ($policy['user_data'] && in_array($file, ['users.php', 'edit-comments.php', 'comment.php'], true)) {
            return false;
        }
        if (in_array('attachment', $policy['post_types'], true) && in_array($file, ['upload.php', 'media-new.php', 'media.php', 'async-upload.php'], true)) {
            return false;
        }
        return !apply_filters('hws_base_tools_ai_deny_request', false, 'admin', $file, $policy);
    }

    /** Protect admin, admin-post and AJAX early enough to precede plugin handlers. */
    public static function guard(): void {
        global $pagenow;
        $role = Access::role();
        if (!$role) {
            return;
        }
        $policy = $role['policy'];
        if (!empty($role['locked']) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) {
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
        $page = $_REQUEST['page'] ?? '';
        $type = $_REQUEST['post_type'] ?? '';
        if (!is_string($page) || !is_string($type) || !self::screen((string) $pagenow, $page, $type, $policy)) {
            self::refuse();
        }
        if (wp_doing_ajax() && $pagenow === 'admin-ajax.php') {
            $action = $_REQUEST['action'] ?? '';
            if (!is_string($action) || !self::ajax($action, $policy)) {
                self::refuse();
            }
        }
    }

    /** Prevent user directory lookups, embedded data requests and unreviewed form exports. */
    public static function ajax(string $action, array $policy): bool {
        if (!in_array($action, self::AJAX, true) || in_array($action, $policy['ajax'], true)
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
        return self::screen(basename((string) wp_parse_url($link, PHP_URL_PATH)), (string) ($args['page'] ?? ''), (string) ($args['post_type'] ?? ''), $policy);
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
        if (apply_filters('hws_base_tools_ai_deny_request', false, 'rest', $route, $policy)
            || !preg_match('~^/wp/v2/(posts|pages|media|categories|tags|types|taxonomies|statuses|search)(?:/([0-9]+|[a-z_-]+)(?:/(?:autosaves|revisions)(?:/[0-9]+)?)?)?$~D', $route, $parts)) {
            return $denied;
        }
        if ($parts[1] === 'types' && isset($parts[2]) && in_array($parts[2], Forms::types($policy), true)) {
            return $denied;
        }
        $type = ['posts' => 'post', 'pages' => 'page', 'media' => 'attachment'][$parts[1]] ?? '';
        // Summary: Allow ordinary collections while refusing author-based directory lookups.
        // Issue: REST injects empty author defaults after initial dispatch, blocking valid lists.
        // Solution: Check actual filter values in both callbacks, including internal dispatch.
        if (in_array($type, Forms::types($policy), true)
            || ($type && isset($parts[2]) && Content::hidden((int) $parts[2], $policy))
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
            foreach (['my-account', 'user-info', 'edit-profile', 'new-user', 'themes', 'customize', 'plugins', 'updates', 'comments', 'site-editor'] as $node) {
                $bar->remove_node($node);
            }
            $bar->add_node(['id' => 'hws-ai-logout', 'title' => 'Log out', 'href' => wp_logout_url()]);
        }
    }
}
