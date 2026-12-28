<?php
/** Write the message a person pastes to their AI assistant. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Plain sentences built from the role in force. It is returned once with the new key and never stored. */
final class Handover {
    /** Stands in the text for a password, which the browser fills in because the site does not send it back. */
    public const PASSWORD = '{password}';

    /** Describe the connection first, then what the account may and may not do. */
    public static function text(\WP_User $user, string $key = ''): string {
        $role = Access::role($user);
        $policy = $role['policy'];
        $words = Abilities::summary(Access::effective($role), Access::grants());
        $lines = array_merge(
            ['Please work on my WordPress website with the account below. Keep these details private and do not repeat them in your answers.', '',
                'Website: ' . wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES), 'Address: ' . home_url('/')],
            $key !== '' ? self::withKey($user, $key, $policy) : self::withPassword($user),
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
            '5. If you cannot send signed-in web requests from this chat, say so and stop. Do not ask me for another password.'];
    }

    /** Explain the ordinary sign-in for an assistant that can use a web browser. */
    private static function withPassword(\WP_User $user): array {
        return ['Sign-in page: ' . wp_login_url(), 'Username: ' . $user->user_login, 'Password: ' . self::PASSWORD, '', 'HOW TO CONNECT',
            '1. Open the sign-in page in the web browser you control.',
            '2. Enter the username and the password.',
            '3. Tell me when you see the WordPress dashboard.',
            '4. If you cannot use a web browser from this chat, say so and stop. Do not ask me for another password.'];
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
