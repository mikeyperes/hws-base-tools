<?php
/** Tell the screen what became of a change whose answer never arrived. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

// Summary: Let the screen ask whether one change was saved.
// Issue: When a server error or a lost connection hid the answer, the screen could only say "No clear answer".
// Solution: Each change carries a one-time number that is kept with its activity entries. A second, read-only question
// looks that number up, which is certain where comparing lists or times would be a guess.
// Test: tests/ai-accounts.php, "AI outcome".
/** The number says nothing about the account or the change, and the activity list never shows it. */
final class Outcome {
    private static string $attempt = '';

    /** Remember the number the screen gave this change. */
    public static function begin(array $input): void {
        self::$attempt = self::number($input);
    }

    /** Return the number for the activity entry being written, or nothing for a change made on the server. */
    public static function mark(): array {
        return self::$attempt === '' ? [] : ['attempt' => self::$attempt];
    }

    /** Answer saved, none, or running while another request still holds the site's AI lock. */
    public static function handle(): array|\WP_Error {
        global $wpdb;
        if (!Roles::admin()) {
            return new \WP_Error('forbidden', 'Only site administrators can manage AI accounts.');
        }
        $attempt = self::number(wp_unslash($_POST));
        if ($attempt === '') {
            return new \WP_Error('invalid', 'This change has no number to look up.');
        }
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', Roles::lock())) !== 1) {
            return ['state' => 'running'];
        }
        foreach (Roles::logger()->all() as $entry) {
            if (($entry->context['attempt'] ?? '') === $attempt) {
                return ['state' => 'saved'];
            }
        }
        return ['state' => 'none'];
    }

    /** Accept only the format the screen makes. */
    private static function number(array $input): string {
        $value = (string) ($input['attempt'] ?? '');
        return preg_match('/^[a-f0-9]{32}$/D', $value) ? $value : '';
    }
}
