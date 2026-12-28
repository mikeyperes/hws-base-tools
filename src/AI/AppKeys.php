<?php
/** Create, check, list and delete the WordPress application passwords made for AI accounts. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** An app key signs in data requests only. The role, its file and the permanent limits apply to it like to any session. */
final class AppKeys {
    /** Marks the keys made in the AI section. WordPress keeps this value beside the scrambled key. */
    public const APP = '6f0c7a52-3d1e-4b86-9a47-c25be8d90f13';
    public const ACTIONS = ['key', 'revoke'];

    /**
     * Say why no key can be made here, or nothing when one can.
     *
     * This is the only place that decides it, for the screen and for the save. A future exception
     * for keys made in the AI section belongs here and in signsIn().
     */
    public static function blocked(): string {
        if (wp_is_application_passwords_available()) {
            return '';
        }
        if (class_exists('wfConfig') && \wfConfig::get('loginSec_disableApplicationPasswords')) {
            return 'Wordfence, the security plugin on this site, blocks app keys for every account. No key can be made here while its “Disable WordPress application passwords” setting is on.';
        }
        return wp_is_application_passwords_supported()
            ? 'Another plugin or setting on this site blocks app keys for every account, so no key can be made here.'
            : 'App keys need a secure address that starts with https, so no key can be made here.';
    }

    /** Make one key and return it readable for the only time. WordPress stores a scrambled copy. */
    public static function create(\WP_User $user): string {
        if ($reason = self::blocked()) {
            throw new \InvalidArgumentException($reason);
        }
        if (!($role = Access::role($user)) || !empty($role['locked'])) {
            throw new \InvalidArgumentException('This account needs a working AI role before it can have an app key.');
        }
        $name = 'AI key ' . wp_date('Y-m-d H:i:s');
        $made = \WP_Application_Passwords::create_new_application_password($user->ID, ['name' => $name, 'app_id' => self::APP]);
        if (is_wp_error($made)) {
            throw new \InvalidArgumentException('WordPress could not save the app key. No key was made.');
        }
        Roles::log('AI app key created', ['id' => $user->ID, 'name' => $name]);
        return $made[0];
    }

    /** List the keys made here, newest first. Nothing readable is stored, so nothing readable is returned. */
    public static function all(int $id): array {
        return array_reverse(array_values(array_filter(\WP_Application_Passwords::get_user_application_passwords($id), [self::class, 'ours'])));
    }

    /** Delete one key by its number. A password the person made before is never touched here. */
    public static function revoke(\WP_User $user, string $uuid): void {
        foreach (self::all($user->ID) as $item) {
            if ($item['uuid'] === $uuid) {
                if (is_wp_error(\WP_Application_Passwords::delete_application_password($user->ID, $uuid))) {
                    throw new \InvalidArgumentException('WordPress could not delete the app key. It still works.');
                }
                Roles::log('AI app key deleted', ['id' => $user->ID, 'name' => $item['name']]);
                return;
            }
        }
        throw new \InvalidArgumentException('This app key is already gone. Reload the page.');
    }

    /** Delete every key made here, before an account gets ordinary powers back. */
    public static function revokeAll(\WP_User $user): void {
        foreach (self::all($user->ID) as $item) {
            self::revoke($user, $item['uuid']);
        }
    }

    /** Recognize a key made in the AI section. */
    private static function ours(array $item): bool {
        return ($item['app_id'] ?? '') === self::APP;
    }

    // Summary: Let an AI account sign in a data request with an app key.
    // Issue: AI accounts could never use application passwords, so no assistant could connect without a browser.
    // Solution: Open that one check only while WordPress is identifying the sender of a REST request by this account's
    // name. A signed-in session, the profile screen, XML-RPC and every key-management address still get "not available".
    // Test: tests/ai-accounts.php, "AI key".
    /** Decide whether this request may be identified by an app key of this AI account. */
    public static function signsIn(\WP_User $user): bool {
        $name = $_SERVER['PHP_AUTH_USER'] ?? null;
        $current = $GLOBALS['current_user'] ?? null;
        return defined('REST_REQUEST') && REST_REQUEST && !(defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
            && is_string($name) && in_array(strtolower($name), [strtolower($user->user_login), strtolower($user->user_email)], true)
            && !($current instanceof \WP_User && $current->ID) && self::open($user);
    }

    /** A locked account, AI access switched off and a network administrator all refuse the key. */
    private static function open(\WP_User $user): bool {
        $role = Access::role($user);
        return $role && empty($role['locked']) && !(is_multisite() && is_super_admin($user->ID));
    }

    /** Tie keys and AI roles together: an AI account signs in only with a key made here, and such a key works for nobody else. */
    public static function check(\WP_Error $error, \WP_User $user, array $item): void {
        $assigned = (bool) Access::assigned($user);
        if ($assigned !== self::ours($item) || ($assigned && !self::open($user))) {
            $error->add('ai_key_refused', 'This app key cannot be used.', ['status' => 401]);
        }
    }
}
