<?php
/** Supply the AI tests with an in-memory WordPress user and command environment. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

if (PHP_SAPI !== 'cli' || !function_exists('expect_true')) {
    exit;
}

define('WP_CLI', true);
define('DB_NAME', 'ai_test');
define('WP_PLUGIN_DIR', dirname(__DIR__, 2));

/** Resolve the administrator or the synthetic AI user under test. */
function wp_get_current_user(): \WP_User {
    return $GLOBALS['current_user'];
}

/** The one synthetic account has the number 1. */
function get_current_user_id(): int {
    return 1;
}

/** Read back the same synthetic account the save is acting for. */
function get_userdata(int $id): \WP_User {
    return $GLOBALS['current_user'];
}

/** The synthetic account is never cached. */
function clean_user_cache(int $id): void {}

/** The test administrator has all management permissions. */
function current_user_can(string $cap): bool {
    return !empty(wp_get_current_user()->caps['administrator']);
}

/** Offer only the two synthetic base roles. */
function wp_roles(): object {
    return new class {
        public array $roles = ['administrator' => ['capabilities' => ['manage_options' => true, 'edit_users' => true]],
            'editor' => ['capabilities' => ['edit_posts' => true]]];

        /** Match the shape of the WordPress role registry. */
        public function get_names(): array {
            return ['administrator' => 'Administrator', 'editor' => 'Editor'];
        }
    };
}

/** Return the selected synthetic base role, leaving unregistered slugs empty. */
function get_role(string $slug): ?object {
    return isset(wp_roles()->roles[$slug]) ? (object) wp_roles()->roles[$slug] : null;
}

/** The harness stores options directly, without a cache. */
function wp_cache_delete(string $key, string $group): void {}

/** Synthetic POST fields are already unslashed. */
function wp_unslash(array $data): array {
    return $data;
}

/** Supply WordPress JSON encoding to exercise restore and readback. */
function wp_json_encode(mixed $data, int $flags = 0): string {
    return json_encode($data, $flags | JSON_THROW_ON_ERROR);
}

/** The synthetic site knows two content types. */
function get_post_types(): array {
    return ['post' => 'post', 'page' => 'page'];
}

/** Distinguish command failures from saved changes. */
function is_wp_error(mixed $result): bool {
    return $result instanceof \WP_Error;
}
