<?php
/** Run one change to an AI account and say what happened. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Called only by the locked save in Roles, after the administrator and the site's AI switch are checked. */
final class UserActions {
    public const ALL = ['user', ...RestrictedUsers::ACTIONS, ...AppKeys::ACTIONS];

    /** Pick the change by its name. The account is checked before a typical role is prepared, so a refusal leaves nothing behind. */
    public static function run(string $action, array $input): array {
        return match ($action) {
            'user' => self::create($input),
            'restrict' => self::restrict($input),
            'move' => self::move($input),
            'release' => self::release($input),
            'key' => self::key($input),
            'revoke' => self::revoke($input),
        };
    }

    /** Create an account, with its first app key when that was asked for and is possible here. */
    private static function create(array $input): array {
        $account = Accounts::check($input);
        $result = Accounts::create(Roles::pick($input), $account);
        $user = get_userdata($result['user']);
        $key = '';
        if (($input['key'] ?? '') === '1') {
            try {
                $key = AppKeys::create($user);
            } catch (\InvalidArgumentException $error) {
                $result['message'] .= ' ' . $error->getMessage();
            }
        }
        return $result + self::handover($user, $key);
    }

    /** Return the message for the assistant and which of the two result screens goes with it. */
    private static function handover(\WP_User $user, string $key): array {
        return ['handover' => Handover::text($user, $key), 'kind' => $key === '' ? 'browser' : 'key'];
    }

    /** Put an existing user on an AI role. */
    private static function restrict(array $input): array {
        $user = RestrictedUsers::target($input);
        RestrictedUsers::restrict($user, Roles::pick($input));
        return ['user' => $user->ID, 'message' => 'User restricted. The limits apply from now on, also where this user is already signed in.'];
    }

    /** Give a restricted user another AI role. */
    private static function move(array $input): array {
        $user = RestrictedUsers::find($input);
        $slug = Roles::pick($input);
        if (Access::assigned($user) === [$slug]) {
            throw new FieldError('role', 'This user already has this role.');
        }
        RestrictedUsers::move($user, $slug);
        return ['user' => $user->ID, 'message' => 'Role changed.'];
    }

    /** Give a restricted user ordinary powers back. */
    private static function release(array $input): array {
        $user = RestrictedUsers::find($input);
        RestrictedUsers::release($user, (string) ($input['base'] ?? ''));
        return ['user' => $user->ID, 'message' => 'Restriction removed. This user is signed out everywhere and its app keys are deleted.'];
    }

    /** Make an app key and the message that carries it. */
    private static function key(array $input): array {
        $user = RestrictedUsers::find($input);
        return ['user' => $user->ID, 'message' => 'App key created.'] + self::handover($user, AppKeys::create($user));
    }

    /** Delete one app key. */
    private static function revoke(array $input): array {
        $user = RestrictedUsers::find($input);
        AppKeys::revoke($user, (string) ($input['key'] ?? ''));
        return ['user' => $user->ID, 'message' => 'App key deleted. It stopped working.'];
    }
}
