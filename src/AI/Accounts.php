<?php
/** Create a dedicated WordPress account and optionally send its sign-in details once. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** WordPress owns password hashing. The browser shows the original input once on success. */
final class Accounts {
    /** Validate every field before a role is prepared or an account is created. */
    public static function check(array $input): array {
        if (!Roles::admin() || !current_user_can('create_users')) {
            throw new \InvalidArgumentException('You are not allowed to create users.');
        }
        $login = trim((string) ($input['login'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $recipient = strtolower(trim((string) ($input['recipient'] ?? get_option('admin_email'))));
        $mail = ($input['send'] ?? '') === '1';
        $password = (string) ($input['password'] ?? '');
        if (!validate_username($login) || $login !== sanitize_user($login, true)) {
            throw new FieldError('login', 'Use letters, numbers, spaces and . - _ @ only.');
        }
        if (username_exists($login)) {
            throw new FieldError('login', 'This username is already taken.');
        }
        if (!is_email($email)) {
            throw new FieldError('email', 'Enter a complete email address, such as name@example.com.');
        }
        if (email_exists($email)) {
            throw new FieldError('email', 'Another account already uses this email address.');
        }
        if (strlen($password) < 16 || strlen($password) > 256 || trim($password) !== $password || preg_match('/[\x00-\x1f]/', $password)) {
            throw new FieldError('password', 'Use 16 to 256 characters, with no space at the start or end.');
        }
        if ($mail && !is_email($recipient)) {
            throw new FieldError('recipient', 'Enter a complete email address, such as name@example.com.');
        }
        return compact('login', 'email', 'recipient', 'mail', 'password');
    }

    /** Create the checked account and report delivery failures separately from account creation. */
    public static function create(string $slug, array $account): array {
        ['login' => $login, 'email' => $email, 'recipient' => $recipient, 'mail' => $mail, 'password' => $password] = $account;
        if (!isset(Roles::all()[$slug]) || !get_role($slug)) {
            throw new \InvalidArgumentException('You cannot create a user on this role.');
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
        return ['message' => $message, 'user' => $id, 'login' => $login, 'mail' => $mail ? ($sent ? 'sent' : 'failed') : 'off'];
    }
}
