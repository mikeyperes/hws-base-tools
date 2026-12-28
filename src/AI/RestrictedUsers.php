<?php
/** Put an existing WordPress account on an AI role, move it between AI roles and give its earlier role back. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** The earlier role is kept in a setting whose name every AI account is permanently barred from changing. */
final class RestrictedUsers {
    public const OPTION = 'hws_base_tools_ai_users';
    public const ACTIONS = ['restrict', 'move', 'release'];

    /** List every account holding an AI role, including one whose role is missing and which is therefore locked. */
    public static function all(): array {
        global $wpdb;
        $users = get_users(['meta_key' => $wpdb->get_blog_prefix() . 'capabilities', 'meta_compare' => 'LIKE',
            'meta_value' => '"' . Roles::PREFIX, 'orderby' => 'login']);
        return array_values(array_filter($users, [Access::class, 'assigned']));
    }

    /** Read the account behind a listed row, or refuse when it is no longer restricted. */
    public static function find(array $input): \WP_User {
        $user = get_userdata((int) ($input['user'] ?? 0));
        if (!$user || !Access::assigned($user)) {
            throw new \InvalidArgumentException('This user is no longer restricted. Reload the page.');
        }
        return $user;
    }

    /** Read the ordinary account named in the form, by username or email, and refuse the ones that must stay free. */
    public static function target(array $input): \WP_User {
        $name = trim((string) ($input['account'] ?? ''));
        $user = $name === '' ? false : (get_user_by('login', $name) ?: get_user_by('email', $name));
        if (!$user || (is_multisite() && !is_user_member_of_blog($user->ID))) {
            throw new FieldError('account', 'No user on this site has this username or email address.');
        }
        if (Access::assigned($user)) {
            throw new FieldError('account', 'This user already has an AI role. Change it in the list of restricted users.');
        }
        if ($reason = self::refusal($user)) {
            throw new FieldError('account', $reason);
        }
        return $user;
    }

    /** Name the accounts that may never be restricted. */
    private static function refusal(\WP_User $user): string {
        if ($user->ID === get_current_user_id()) {
            return 'You cannot restrict your own account.';
        }
        if (is_multisite() && is_super_admin($user->ID)) {
            return 'A network administrator cannot be restricted.';
        }
        if (in_array('administrator', $user->roles, true) && !self::administrators($user->ID)) {
            return 'This is the last administrator of the site.';
        }
        return current_user_can('promote_user', $user->ID) ? '' : 'You are not allowed to change this user.';
    }

    /** Count the administrators who would remain, read from the database because another request may have just changed one. */
    private static function administrators(int $except): int {
        $others = get_users(['role' => 'administrator', 'exclude' => [$except], 'cache_results' => false]);
        return count(array_filter($others, static fn(\WP_User $user) => !Access::assigned($user)));
    }

    /** Read the acting account again inside the lock, so an administrator who was just restricted cannot finish a change. */
    public static function actorIsAdministrator(): bool {
        $id = get_current_user_id();
        clean_user_cache($id);
        $user = get_userdata($id);
        return $user && in_array('administrator', $user->roles, true) && !Access::assigned($user);
    }

    /** Keep the earlier role and any direct abilities on record, then leave the account with the AI role alone. */
    public static function restrict(\WP_User $user, string $slug): void {
        $records = self::records();
        $records[$user->ID] = ['caps' => $user->caps, 'actor' => wp_get_current_user()->user_login, 'time' => time()];
        self::store($records);
        self::assign($user, [$slug => true]);
        Roles::log('AI user restricted', ['id' => $user->ID, 'role' => self::name($slug)]);
    }

    /** Move a restricted account to another AI role. Its record of the earlier role and its keys stay. */
    public static function move(\WP_User $user, string $slug): void {
        self::assign($user, [$slug => true]);
        Roles::log('AI user role changed', ['id' => $user->ID, 'role' => self::name($slug)]);
    }

    // Summary: Give ordinary powers back only to the person, never to an assistant still holding a way in.
    // Issue: An app key or an open session made under the restrictions would gain everything the earlier role allows.
    // Solution: Delete the keys and end the sessions first. If either fails, the account stays restricted.
    // Test: tests/ai-accounts.php, "AI release".
    /** Return the account to its earlier role, or to the chosen one when none is on record. */
    public static function release(\WP_User $user, string $fallback): void {
        $caps = self::earlier($user->ID);
        if (!$caps) {
            if (!isset(Roles::bases()[$fallback])) {
                throw new FieldError('base', 'Choose a WordPress role for this user.');
            }
            $caps = [$fallback => true];
        }
        AppKeys::revokeAll($user);
        \WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        self::assign($user, $caps);
        self::forget($user->ID);
        Roles::log('AI restriction removed', ['id' => $user->ID, 'role' => implode(', ', self::labels($caps))]);
    }

    /** Return the recorded role and abilities, or nothing when that role no longer exists on this site. */
    public static function earlier(int $id): array {
        $caps = (array) (self::records()[$id]['caps'] ?? []);
        return array_intersect_key(array_filter($caps), Roles::bases()) ? $caps : [];
    }

    /** Name the ordinary roles in a set of stored abilities. */
    public static function labels(array $caps): array {
        return array_values(array_intersect_key(Roles::bases(), array_filter($caps)));
    }

    /** Clear everything on the account, set the new assignment and read it back. */
    private static function assign(\WP_User $user, array $caps): void {
        $roles = array_keys(array_intersect_key(array_filter($caps), wp_roles()->get_names()));
        $user->remove_all_caps();
        $user->set_role((string) array_shift($roles));
        foreach ($roles as $role) {
            $user->add_role($role);
        }
        foreach (array_diff_key($caps, wp_roles()->get_names()) as $cap => $grant) {
            $user->add_cap((string) $cap, (bool) $grant);
        }
        clean_user_cache($user->ID);
        $saved = get_userdata($user->ID);
        if (!$saved || array_diff_key(array_filter($caps), array_filter($saved->caps)) || array_diff_key(array_filter($saved->caps), $caps)) {
            throw new \InvalidArgumentException('The role did not save completely. Check this user under Users → All Users.');
        }
    }

    /** Follow role changes made elsewhere in WordPress: once no AI role is left, its keys and its record go. */
    public static function left(int $id, string $role): void {
        if (str_starts_with($role, Roles::PREFIX) && ($user = get_userdata($id)) && !Access::assigned($user)) {
            try {
                AppKeys::revokeAll($user);
                self::forget($id);
            } catch (\InvalidArgumentException $error) {
                // The other screen must finish its save. A key left behind is refused at sign-in without an AI role.
                Roles::log('AI app keys could not be deleted', ['id' => $id]);
            }
        }
    }

    /** Drop the record of an account that is free again or deleted. */
    public static function forget(int $id): void {
        $records = self::records();
        if (isset($records[$id])) {
            unset($records[$id]);
            self::store($records);
        }
    }

    /** Read the stored records. */
    private static function records(): array {
        return (array) get_option(self::OPTION, []);
    }

    /** Save the records before an account changes, so its earlier role is never lost. */
    private static function store(array $records): void {
        if (!update_option(self::OPTION, $records, false)) {
            throw new \InvalidArgumentException('The earlier role could not be recorded, so nothing was changed.');
        }
    }

    /** Name an AI role in the activity record. */
    private static function name(string $slug): string {
        return Roles::all()[$slug]['name'] ?? $slug;
    }
}
