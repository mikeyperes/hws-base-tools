<?php
/** Create a dedicated WordPress account and optionally send its sign-in details once. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** WordPress owns password hashing. The browser shows the original input once on success. */
final class Accounts {
    /** Validate before creation and report delivery failures separately from account creation. */
    public static function create(string $slug, array $input): array {
        if (!Roles::admin() || !current_user_can('create_users') || !isset(Roles::all()[$slug]) || !get_role($slug)) {
            throw new \InvalidArgumentException('You cannot create a user on this role.');
        }
        $login = trim((string) ($input['login'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $recipient = strtolower(trim((string) ($input['recipient'] ?? get_option('admin_email'))));
        $mail = ($input['send'] ?? '') === '1';
        $password = (string) ($input['password'] ?? '');
        if (!validate_username($login) || $login !== sanitize_user($login, true) || !is_email($email) || ($mail && !is_email($recipient))) {
            throw new \InvalidArgumentException('Enter a valid username, account email and, if selected, delivery address.');
        }
        if (strlen($password) < 16 || strlen($password) > 256 || trim($password) !== $password || preg_match('/[\x00-\x1f]/', $password)) {
            throw new \InvalidArgumentException('Use a 16–256 byte password without control characters or surrounding spaces.');
        }
        $id = wp_insert_user(['user_login' => $login, 'user_email' => $email, 'role' => $slug, 'user_pass' => $password]);
        if (is_wp_error($id)) {
            throw new \InvalidArgumentException('Could not create the account. Check that the username and email are available.');
        }
        Roles::log('AI user created', ['id' => $id, 'role' => $slug]);
        $message = 'Account created.';
        if ($mail) {
            try {
                $sent = wp_mail($recipient, 'Your WordPress sign-in details', wp_login_url() . "\nUsername: $login\nPassword: $password");
            } catch (\Throwable $error) {
                $sent = false;
            }
            Roles::log($sent ? 'AI sign-in details emailed' : 'AI sign-in email failed', ['address' => $recipient]);
            $message .= $sent ? ' Email accepted for delivery.' : ' Email failed. Copy the password now.';
        }
        return ['message' => $message, 'user' => $id];
    }
}
