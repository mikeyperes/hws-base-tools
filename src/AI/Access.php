<?php
/** Calculate the privileges WordPress can use for each AI account. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Only reviewed content capabilities may pass, even when the base is Administrator. */
final class Access {
    public const SAFE = [
        'read', 'upload_files', 'moderate_comments', 'manage_categories', 'manage_links',
        'edit_posts', 'edit_others_posts', 'edit_published_posts', 'publish_posts',
        'edit_pages', 'edit_others_pages', 'edit_published_pages', 'publish_pages',
        'delete_posts', 'delete_others_posts', 'delete_published_posts',
        'delete_pages', 'delete_others_pages', 'delete_published_pages',
        'read_private_posts', 'edit_private_posts', 'delete_private_posts',
        'read_private_pages', 'edit_private_pages', 'delete_private_pages',
        'rank_math_onpage_analysis', 'rank_math_onpage_general', 'rank_math_onpage_snippet',
        'rank_math_onpage_social', 'rank_math_onpage_advanced', 'export', 'list_users',
        'gravityforms_view_entries', 'gravityforms_edit_forms', 'wpforms_view_entries',
        'wpcf7_read_contact_forms', 'wpcf7_edit_contact_forms',
    ];

    /** Recognize an assignment even when a role is missing or the user also has another role. */
    public static function assigned(\WP_User $user): array {
        return array_values(array_filter(array_keys((array) $user->caps),
            static fn($key) => str_starts_with((string) $key, Roles::PREFIX) && !empty($user->caps[$key])));
    }

    /** Empty or ambiguous assignments lock the account instead of falling back to another role. */
    public static function role(?\WP_User $user = null): ?array {
        $user ??= $GLOBALS['current_user'] ?? null;
        if (!$user instanceof \WP_User || !($ids = self::assigned($user))) {
            return null;
        }
        $role = count($ids) === 1 ? Roles::definition($ids[0]) : null;
        return $role ?: ['base' => '', 'policy' => Policy::parse('{"version":1}'), 'locked' => true];
    }

    /** Request guards use the current account. Capability checks can also target another user. */
    public static function policy(): ?array {
        return self::role()['policy'] ?? null;
    }

    /** Exclude dangerous primitives, additional roles and any capability vetoed by the site. */
    public static function capabilities(array $original, array $needed, array $args, \WP_User $user): array {
        $role = self::role($user);
        if (!$role) {
            return $original;
        }
        return array_fill_keys(self::effective($role), true);
    }

    /** Share the effective primitive list between the role inspector and WordPress. */
    public static function effective(array $role): array {
        $base = get_role($role['base']);
        if (!$base || !empty($role['locked'])) {
            return [];
        }
        $policy = $role['policy'];
        $caps = array_merge(array_keys(array_filter($base->capabilities)), $policy['grant']);
        $denied = $policy['deny'];
        if (self::noExport($policy)) {
            $denied[] = 'export';
        }
        if ($policy['user_data']) {
            array_push($denied, 'list_users', 'moderate_comments');
        }
        if ($policy['forms']) {
            $denied = array_merge($denied, array_filter(self::SAFE, static fn($name) => preg_match('/^(gravityforms|wpforms|wpcf7)_/', $name)));
        }
        if (in_array('attachment', $policy['post_types'], true)) {
            $denied[] = 'upload_files';
        }
        return array_values(array_unique(array_diff(array_intersect($caps, self::SAFE), $denied)));
    }

    /** Never expose bulk data when even one record must be hidden. */
    public static function noExport(array $policy): bool {
        return $policy['exports'] || $policy['post_types'] || $policy['post_ids'] || $policy['forms']
            || $policy['user_data'] || $policy['options'] || in_array('export', $policy['deny'], true);
    }

    /** Meta capabilities may map to "exist", including edits to one's own profile. */
    public static function map(array $required, string $ability, int $id, array $args): array {
        if (!$id || !($subject = get_userdata($id)) || !($role = self::role($subject))) {
            return $required;
        }
        $policy = $role['policy'];
        // Summary: Veto restricted provider capabilities before their mapped primitives are checked.
        // Issue: Contact Form 7 maps form access to ordinary editorial abilities such as edit_posts.
        // Solution: Inspect the original request after mapping, keeping editor rights on ordinary posts.
        $providerDenied = $policy['forms'] && preg_match('/^(wpcf7|flamingo|cf7|wpforms|gravityforms|gf_|gform|elementor.*submission|hexa.*submission)/i', $ability);
        // Summary: Classify file editing separately from safe media uploads.
        // Issue: A blanket "files" check also rejected upload_files on unrestricted media roles.
        // Solution: Keep the reviewed media primitive subject to the explicit attachment and denial checks.
        $deny = $providerDenied || (in_array($ability, self::SAFE, true) && !in_array($ability, self::effective($role), true))
            || !empty($role['locked']) || (is_multisite() && is_super_admin($id))
            || in_array($ability, $policy['deny'], true)
            || preg_match('/(?:^|_)(?:user|users|profile|application_passwords?|plugins?|themes?|files?|core|network|options|roles|capabilities|super_admin)(?:_|$)/', $ability) && !in_array($ability, ['list_users', 'upload_files'], true);
        if (in_array($ability, ['read_post', 'edit_post', 'delete_post', 'read_page', 'edit_page', 'delete_page',
            'add_post_meta', 'edit_post_meta', 'delete_post_meta', 'edit_attachment', 'delete_attachment'], true)) {
            $deny = $deny || Content::hidden((int) ($args[0] ?? 0), $policy);
        }
        if ($deny || apply_filters('hws_base_tools_ai_deny_capability', false, $ability, $args, $id, $policy)) {
            return ['do_not_allow'];
        }
        return $required;
    }

    /** Never allow application passwords even before the current user has been established. */
    public static function passwords(bool $available, \WP_User $user): bool {
        return $available && !self::assigned($user);
    }

    /** Disallow external API logins through legacy XML-RPC as well. */
    public static function authenticate($user) {
        if ($user instanceof \WP_User && self::assigned($user)
            && ((defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) || !empty(self::role($user)['locked']))) {
            return new \WP_Error('ai_forbidden', 'This account cannot sign in here.');
        }
        return $user;
    }
}
