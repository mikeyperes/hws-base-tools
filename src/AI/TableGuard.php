<?php
/** Reject WordPress SQL that names a table protected for the signed-in AI role. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Keep the query callback independent of database reads, including option-cache misses. */
final class TableGuard {
    private static array $patterns = [];

    /** Refresh the site's rules outside the query filter, including on a blog switch. */
    public static function load(array $roles): void {
        self::$patterns = [];
        foreach ($roles as $slug => $role) {
            if ($tables = $role['policy']['tables'] ?? []) {
                self::$patterns[$slug] = self::pattern($tables);
            }
        }
    }

    /** Match bare, qualified and quoted identifiers, conservatively including literal mentions. */
    public static function pattern(array $tables): string {
        $names = array_map(static fn(string $name) => preg_quote($name, '~'), $tables);
        return '~(?<![a-z0-9_$\x80-\xff])(?:' . implode('|', $names) . ')(?![a-z0-9_$\x80-\xff])~i';
    }

    /** An empty query makes wpdb return false before sending any statement to MySQL. */
    public static function filter(mixed $sql): mixed {
        $user = $GLOBALS['current_user'] ?? null;
        if (self::$patterns && is_string($sql) && $user instanceof \WP_User) {
            foreach (Access::assigned($user) as $slug) {
                if (isset(self::$patterns[$slug]) && preg_match(self::$patterns[$slug], $sql) !== 0) {
                    return '';
                }
            }
        }
        return $sql;
    }
}
