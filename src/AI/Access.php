<?php
/** Calculate the privileges WordPress can use for each AI account. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Preserve the selected role's powers while keeping account and file protections mandatory. */
final class Access {
    // Summary: Inherit actual WordPress and extension capabilities, with explicit exceptions.
    // Issue: An editor-only ceiling removed settings, navigation and custom plugin privileges.
    // Solution: Exclude only protected operations and resolve grants from this site's live roles.
    private const FLOOR = [
        'create_users', 'create_user', 'add_users', 'add_user', 'edit_users', 'promote_users',
        'promote_user', 'delete_users', 'delete_user', 'remove_users', 'remove_user',
        'manage_network_users', 'grant_super_admin', 'revoke_super_admin', 'super_admin',
        'edit_files', 'edit_plugins', 'edit_themes', 'edit_plugin', 'edit_theme',
        'install_plugins', 'upload_plugins', 'install_themes', 'upload_themes',
        'update_plugins', 'update_themes', 'delete_plugins', 'delete_themes',
        'create_app_password', 'list_app_passwords', 'read_app_password', 'edit_app_password',
        'delete_app_password', 'delete_app_passwords', 'manage_ai_roles', 'hws_base_tools_manage_ai',
        // Summary: Hold back powers over server files, WordPress itself and other people's sign-in.
        // Issue: An Administrator-based role could edit .htaccess, update WordPress and switch off a colleague's two-factor sign-in.
        // Solution: Name them in this one list, so inheritance, uploaded grants and the screens all follow it.
        // The matching abilities for the account's own two-factor sign-in stay available.
        // Test: AiPolicyTest, "AI protected even on Administrator".
        'update_core', 'unfiltered_upload', 'rank_math_edit_htaccess', 'rank_math_role_manager',
        'wf2fa_activate_2fa_others', 'wfls_manage_passkey_others',
    ];

    /** Collect grantable primitive names from real roles, including custom plugin capabilities. */
    public static function grants(?array $roles = null): array {
        $roles ??= wp_roles()->roles;
        $known = [];
        foreach ($roles as $name => $role) {
            if (!str_starts_with($name, Roles::PREFIX)) {
                $known += $role['capabilities'] ?? [];
            }
        }
        $caps = array_diff(array_keys($known), self::FLOOR, RestrictedPlugins::names('caps'), array_keys($roles), ['do_not_allow']);
        sort($caps, SORT_STRING);
        return $caps;
    }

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
        // Switched off, the site treats every AI account as locked: no sign-in, no app key and no abilities.
        $role = count($ids) === 1 && SiteSwitch::on() ? Roles::definition($ids[0]) : null;
        if ($role && $ids[0] === Roles::ADMIN && (array_keys(array_filter($user->caps)) !== [Roles::ADMIN]
            || $role['base'] !== 'administrator' || !empty($role['policy']['grant']))) {
            $role = null;
        }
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
        return self::resolve($base->capabilities, $role['policy'], self::grants());
    }

    /** Apply denials last. A removed site capability cannot survive in a saved grant. */
    public static function resolve(array $base, array $policy, array $known): array {
        $caps = array_unique(array_merge(array_keys(array_filter($base)), array_intersect($policy['grant'], $known)));
        return array_values(array_filter($caps, static fn($cap) => !self::denied($cap, $policy)));
    }

    /** Test the original ability as well as WordPress's mapped primitives. */
    public static function denied(string $cap, array $policy): bool {
        if (in_array($cap, self::FLOOR, true) || RestrictedPlugins::denies($cap, $policy)
            || in_array($cap, $policy['deny'], true)) {
            return true;
        }
        // Summary: Veto protected form capabilities before mapped primitives are checked.
        // Issue: Contact Form 7 maps form access to ordinary editor abilities such as edit_posts.
        // Solution: Match the original provider capability without suppressing ordinary posts.
        if (Forms::blocked($cap, $policy)) {
            return true;
        }
        // Summary: Classify file editing separately from media uploads.
        // Issue: A blanket files check also rejected uploads on unrestricted roles.
        // Solution: Check only the explicit attachment restriction for upload_files.
        return ($cap === 'upload_files' && in_array('attachment', $policy['post_types'], true))
            || ($policy['user_data'] && in_array($cap, ['list_users', 'moderate_comments', 'edit_user'], true))
            || (self::noExport($policy) && preg_match('/(?:^|_)export(?:_|$)/i', $cap));
    }

    /** Never expose bulk data when even one record must be hidden. */
    public static function noExport(array $policy): bool {
        return !empty($policy['tables']) || $policy['exports'] || $policy['post_types'] || $policy['post_ids'] || $policy['forms']
            || $policy['user_data'] || $policy['options'] || in_array('export', $policy['deny'], true);
    }

    /** Meta capabilities may map to "exist", including edits to one's own profile. */
    public static function map(array $required, string $ability, int $id, array $args): array {
        if (!$id || !($subject = get_userdata($id)) || !($role = self::role($subject))) {
            return $required;
        }
        $policy = $role['policy'];
        $deny = !empty($role['locked']) || (is_multisite() && is_super_admin($id))
            || self::denied($ability, $policy)
            || (in_array($ability, ['activate_plugin', 'deactivate_plugin', 'activate_plugins', 'deactivate_plugins'], true)
                && is_string($args[0] ?? null) && RestrictedPlugins::listed($args[0], $policy))
            || ($ability === 'edit_user' && (int) ($args[0] ?? 0) !== $id);
        if (in_array($ability, ['read_post', 'edit_post', 'delete_post', 'read_page', 'edit_page', 'delete_page',
            'add_post_meta', 'edit_post_meta', 'delete_post_meta', 'edit_attachment', 'delete_attachment'], true)) {
            $deny = $deny || Content::hidden((int) ($args[0] ?? 0), $policy);
        }
        if ($deny || apply_filters('hws_base_tools_ai_deny_capability', false, $ability, $args, $id, $policy)) {
            return ['do_not_allow'];
        }
        return $required;
    }

    /** Keep application passwords closed for AI accounts, except to identify a data request sent with one of its app keys. */
    public static function passwords(bool $available, \WP_User $user): bool {
        return $available && (!self::assigned($user) || AppKeys::signsIn($user));
    }

    /** Refuse ambiguous assignments and network super administrators at sign-in. */
    public static function authenticate($user) {
        if ($user instanceof \WP_User && self::assigned($user)
            && (!empty(self::role($user)['locked']) || (is_multisite() && is_super_admin($user->ID)))) {
            return new \WP_Error('ai_forbidden', 'This account cannot sign in here.');
        }
        return $user;
    }
}
