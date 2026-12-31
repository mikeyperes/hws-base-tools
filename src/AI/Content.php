<?php
/** Apply visibility rules to collections, linked records, metadata and public views. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Protect direct lookups as well as the ordinary WordPress list and search queries. */
final class Content {
    /** Follow parent links so revisions and attachments cannot reveal their parent. */
    public static function hidden(int $id, array $policy): bool {
        $seen = [];
        $types = Forms::types($policy);
        while ($id > 0 && !isset($seen[$id])) {
            $seen[$id] = true;
            if (in_array($id, $policy['post_ids'], true) || apply_filters('hws_base_tools_ai_hide_post', false, $id, $policy)) {
                return true;
            }
            $post = get_post($id);
            if (!$post) {
                break;
            }
            if (in_array($post->post_type, $types, true)) {
                return true;
            }
            $id = (int) $post->post_parent;
        }
        return false;
    }

    /** Intersect exclusions with existing queries, including post__in and suppress_filters queries. */
    public static function query(\WP_Query $query): void {
        if (!($policy = Access::policy())) {
            return;
        }
        $ids = $policy['post_ids'];
        $types = Forms::types($policy);
        if ($ids) {
            $query->set('post__not_in', array_merge((array) $query->get('post__not_in', []), $ids));
            $query->set('post_parent__not_in', array_merge((array) $query->get('post_parent__not_in', []), $ids));
            if ($query->get('post__in')) {
                $query->set('post__in', array_values(array_diff((array) $query->get('post__in'), $ids)) ?: [0]);
            }
        }
        if ($types || $ids || has_filter('hws_base_tools_ai_hide_post')) {
            $query->set('suppress_filters', false);
            $query->set('cache_results', false);
        }
        if ($policy['user_data'] && $query->is_author()) {
            $query->set('post__in', [0]);
        }
    }

    /** Restrict the SQL result before pagination, including ID-only and singular requests. */
    public static function where(string $where): string {
        global $wpdb;
        if (!($policy = Access::policy())) {
            return $where;
        }
        $types = Forms::types($policy);
        if ($types) {
            $where .= $wpdb->prepare(" AND {$wpdb->posts}.post_type NOT IN (" . implode(',', array_fill(0, count($types), '%s')) . ')', ...array_values($types));
        }
        if ($policy['post_ids']) {
            $ids = implode(',', array_map('intval', $policy['post_ids']));
            $where .= " AND {$wpdb->posts}.ID NOT IN ($ids) AND {$wpdb->posts}.post_parent NOT IN ($ids)";
        }
        return $where;
    }

    /** Catch hierarchy and developer restrictions on results supplied outside normal SQL. */
    public static function results(array $posts): array {
        $policy = Access::policy();
        if (!$policy) {
            return $posts;
        }
        return array_values(array_filter($posts, static fn($post) => !self::hidden((int) ($post->ID ?? $post), $policy)));
    }

    /** Keep hidden posts' data out of metadata reads, and protected forms' private settings out of page data. */
    public static function postMeta($value, $id, $key, $single) {
        $policy = Access::policy();
        if (!$policy) {
            return $value;
        }
        if (self::hidden((int) $id, $policy)) {
            return $single ? '' : [];
        }
        // Summary: Let an AI account read page data with only the protected forms' settings taken out.
        // Issue: Any form rule blanked every Elementor setting, so the editor opened empty and a save could erase a page.
        // Solution: Hand page data to the form protection and leave all other Elementor settings readable.
        // Test: tests/ai-accounts.php, "AI Elementor".
        return ElementorForms::read($value, (int) $id, (string) $key, (bool) $single, $policy);
    }

    /** Do not expose personal user fields, including aggregate metadata requests. */
    public static function userMeta($value, $id, $key, $single) {
        $current = $GLOBALS['current_user'] ?? null;
        // Summary: Preserve role resolution when checking a different account.
        // Issue: A privacy filter can strip capability data needed by WordPress for user_can().
        // Solution: Pass through the site-specific capability and level keys before considering personal data.
        global $wpdb;
        if ($key === $wpdb->get_blog_prefix() . 'capabilities' || $key === $wpdb->get_blog_prefix() . 'user_level') {
            return $value;
        }
        if (!$current instanceof \WP_User || (int) $current->ID === (int) $id || empty(Access::policy()['user_data'])) {
            return $value;
        }
        return $single ? '' : [];
    }

    /** Keep account assignments and application passwords immutable through user metadata APIs. */
    public static function protectIdentity($result, $id, $key) {
        // Summary: Protect identity keys regardless of the site's database prefix.
        // Issue: A prefix with no trailing underscore let a synthetic capability marker be saved.
        // Solution: Match the WordPress key suffix directly, including keys for other sites in a network.
        if (Access::role() && ($key === '_application_passwords' || str_ends_with((string) $key, 'capabilities') || str_ends_with((string) $key, 'user_level'))) {
            return false;
        }
        return $result;
    }

    /** Block other users' directory queries before any rows are returned. */
    public static function users($results) {
        return !empty(Access::policy()['user_data']) ? [] : $results;
    }

    /** Suppress author output when user privacy is enabled. */
    public static function author($value) {
        return !empty(Access::policy()['user_data']) ? '' : $value;
    }

    /** WordPress uses false as its continue sentinel, so return a blank string to refuse an option. */
    public static function option($previous, string $key) {
        // Summary: Keep history private while resolving the current account's rules.
        // Issue: A direct option read exposed the uploader and audit events.
        // Solution: Allow the internal lookup only, before applying the broader option restrictions.
        if ($key === Roles::OPTION) {
            return !Roles::reading() && isset($GLOBALS['current_user']) && $GLOBALS['current_user'] instanceof \WP_User
                && Access::assigned($GLOBALS['current_user']) ? [] : $previous;
        }
        if (Roles::reading() || !($policy = Access::policy())) {
            return $previous;
        }
        return str_starts_with($key, 'hws_base_tools_ai_') || in_array($key, $policy['options'], true) || ($policy['user_data'] && in_array($key, ['admin_email', 'new_admin_email'], true)) ? '' : $previous;
    }

    // Summary: Protect account defaults before settings callbacks run.
    // Issue: An inherited settings permission must not let an AI change who can become an administrator.
    // Solution: Apply permanent write limits to ordinary, raw, REST and network settings independently of reads.
    private const ACCOUNT_OPTIONS = ['users_can_register', 'default_role', 'admin_email', 'new_admin_email', 'adminhash'];
    private const NETWORK_OPTIONS = ['registration', 'registrationnotification', 'site_admins', 'add_new_users'];
    // Summary: Keep the choice of automatic WordPress updates with administrators.
    // Issue: Without the update screen, the same choice could still be saved as an ordinary setting.
    // Solution: Protect the three stored values with the other permanent write limits.
    // Test: AiPolicyTest, "AI permanent option protection".
    private const UPDATE_OPTIONS = ['auto_update_core_dev', 'auto_update_core_minor', 'auto_update_core_major'];

    /** Network options use per-key hooks instead of WordPress's general pre_update_option filter. */
    public static function protectSettings(): void {
        add_action('add_option', [self::class, 'guardMutation'], -PHP_INT_MAX);
        add_action('delete_option', [self::class, 'guardMutation'], -PHP_INT_MAX);
        if (!is_multisite()) {
            return;
        }
        foreach (array_merge(self::ACCOUNT_OPTIONS, self::NETWORK_OPTIONS, self::UPDATE_OPTIONS, ['active_sitewide_plugins']) as $key) {
            add_filter('pre_update_site_option_' . $key, [self::class, 'networkUpdate'], PHP_INT_MAX, 3);
            add_filter('pre_add_site_option_' . $key, [self::class, 'networkAdd'], -PHP_INT_MAX, 2);
            add_action('pre_delete_site_option_' . $key, [self::class, 'guardMutation'], -PHP_INT_MAX);
        }
    }

    /** An add or delete has no old-value filter. Stop before the database operation. */
    public static function guardMutation(string $key): void {
        if (($policy = Access::policy()) && (self::privateOption($key, $policy)
            || in_array($key, ['active_plugins', 'active_sitewide_plugins'], true))) {
            Requests::refuse();
        }
    }

    /** Keep the existing network registration, administrator and protected plugin assignments. */
    public static function networkUpdate($new, $old, string $key) {
        return self::update($new, $key, $old);
    }

    /** Prevent creation of missing security settings while permitting unrelated network plugins. */
    public static function networkAdd($new, string $key) {
        if ($key !== 'active_sitewide_plugins' || RestrictedPlugins::changed([], $new, true, Access::policy() ?? [])) {
            self::guardMutation($key);
        }
        return $new;
    }

    /** Keep blocked options out of the settings update loop before any callbacks can send mail. */
    public static function allowedOptions(array $groups): array {
        if ($policy = Access::policy()) {
            foreach ($groups as $group => $keys) {
                if (is_array($keys)) {
                    $groups[$group] = array_values(array_filter($keys, static fn($key) => !self::privateOption((string) $key, $policy)));
                }
            }
        }
        return $groups;
    }

    /** Apply the same named restrictions to direct updates and settings form submissions. */
    public static function privateOption(string $key, array $policy): bool {
        $name = strtolower(trim($key));
        return in_array($key, $policy['options'], true) || str_starts_with($name, 'hws_base_tools_ai_')
            || str_ends_with($name, 'user_roles') || in_array($name, self::ACCOUNT_OPTIONS, true)
            || in_array($name, self::NETWORK_OPTIONS, true) || in_array($name, self::UPDATE_OPTIONS, true);
    }

    /** Keep settings and role definitions immutable for AI-originated writes. */
    public static function update($new, string $key, $old) {
        $policy = Access::policy();
        // Summary: Honor management permissions, including plugin activation.
        // Issue: Saving settings and active_plugins was unconditionally suppressed.
        // Solution: Protect role definitions, personal options and the administrator's explicit denials.
        if ($policy && (self::privateOption($key, $policy)
            || ($key === 'active_plugins' && RestrictedPlugins::changed($old, $new, false, $policy))
            || ($key === 'active_sitewide_plugins' && RestrictedPlugins::changed($old, $new, true, $policy)))) {
            return $old;
        }
        return $new;
    }
}
