<?php
/** Write the message a person pastes to their AI assistant. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Plain sentences built from the role in force. It is returned once with the new key and never stored. */
final class Handover {
    /** Describe the connection first, then what the account may and may not do. Without a key it covers a browser the person has signed in to. */
    public static function text(\WP_User $user, string $key = ''): string {
        $role = Access::role($user);
        $policy = $role['policy'];
        $words = Abilities::summary(Access::effective($role), Access::grants());
        $lines = array_merge(
            [$key !== '' ? 'Please work on my WordPress website with the account below. Keep these details private and do not repeat them in your answers.'
                : 'Please work on my WordPress website in this web browser.', '',
                'Website: ' . wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES), 'Address: ' . home_url('/')],
            $key !== '' ? self::withKey($user, $key, $policy) : self::inBrowser($user, $policy),
            ['', 'WHAT THIS ACCOUNT CAN DO'], self::areas($words['can']) ?: ['- Nothing at the moment.'],
            ['', 'WHAT THIS ACCOUNT IS NOT ALLOWED TO DO'], self::areas($words['cannot']), self::rules($policy), self::areas(Guide::LIMITS),
            ['', 'If the website refuses something, it is not allowed. Do not look for another way. Tell me what was refused and stop.',
                'Before you publish, delete or change something visitors can see, tell me what you will do and wait for my yes.']
        );
        return implode("\n", $lines);
    }

    /** Explain the connection by app key, with one harmless request that proves it works. */
    private static function withKey(\WP_User $user, string $key, array $policy): array {
        $test = $policy['user_data'] ? 'wp/v2/posts?per_page=1&context=edit' : 'wp/v2/users/me?context=edit';
        return ['Username: ' . $user->user_login, 'App key: ' . $key, '', 'HOW TO CONNECT',
            '1. Use the WordPress REST API at ' . rest_url(),
            '2. Sign in to every request with HTTP Basic authentication: the username above, and the app key as the password.',
            '3. First open ' . rest_url($test) . ' to check that you are signed in, and tell me the result.',
            '4. The app key does not work on the website’s sign-in page.',
            '5. If you cannot send signed-in web requests from this chat, say so and stop. Never ask me for the account’s password.'];
    }

    // Summary: Start an assistant in a browser where the person has already signed in for it.
    // Issue: The message held the password and told the assistant to type it, which assistants may refuse and which left the password in a chat.
    // Solution: The person signs in. The message says so, names the account to expect and never holds or asks for a password.
    // Test: tests/ai-accounts.php, "AI browser message".
    /** Say who is signed in, when to stop, and the harmless first step. */
    private static function inBrowser(\WP_User $user, array $policy): array {
        $shown = Requests::namesAccount($policy)
            ? 'The top right of the dashboard should show the username ' . $user->user_login . '.'
            : 'You are signed in as ' . $user->user_login . '. This account cannot see account names, so the top right of the dashboard should show only “Log out”.';
        return ['Dashboard: ' . admin_url(), '', 'SIGN-IN',
            '- I have already signed in for you in this browser. Never ask me for a password.',
            '- ' . $shown,
            '- If you are signed out or see another account, tell me and stop.',
            '- Never sign out, sign in or switch to another account.',
            '- If you cannot work in my browser from this chat, say so and stop.', '',
            'FIRST STEP', 'Open the dashboard and tell me which menus you see. Do not change anything yet.'];
    }

    /** One line per area of the site. */
    private static function areas(array $areas): array {
        return array_map(static fn(string $area, string $words) => '- ' . $area . ': ' . $words, array_keys($areas), $areas);
    }

    /** Put the restriction file into words without naming the hidden items, since their titles are what the file hides. */
    private static function rules(array $policy): array {
        $lines = $policy['post_ids'] ? ['- Hidden items: ' . count($policy['post_ids']) . ' chosen pages, posts or files, and everything under them'] : [];
        foreach (Abilities::rules(['post_ids' => [], 'exports' => Access::noExport($policy)] + $policy) as [$label, $values]) {
            $lines[] = '- ' . $label . ': ' . implode(', ', $values);
        }
        return $lines;
    }
}
