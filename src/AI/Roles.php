<?php
/** Manage AI role definitions and immutable policy revisions in WordPress. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\ActivityLog\{ActivityLogConfig, ActivityLogEntry, ActivityLogger};
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Account assignments persist, but no administrative capability is written into a WordPress role. */
final class Roles {
    public const PREFIX = 'hws_ai_';
    public const OPTION = 'hws_base_tools_ai_roles';

    private static bool $reading = false;

    /** Inspect only the assigned policy while keeping the raw role option private. */
    public static function definition(string $slug): ?array {
        self::$reading = true;
        try {
            return self::all()[$slug] ?? null;
        } finally {
            self::$reading = false;
        }
    }

    /** A direct settings read must not disclose administrator identities and policy history. */
    public static function reading(): bool {
        return self::$reading;
    }

    /** Get the current non-autoloaded definitions. */
    public static function all(): array {
        return (array) get_option(self::OPTION, []);
    }

    /** Register empty roles in memory, including when WordPress switches blogs. */
    public static function register(\WP_Roles $registry): void {
        // Only populate the runtime indexes. A later save of another role cannot persist these entries.
        foreach (self::all() as $slug => $role) {
            $registry->role_objects[$slug] = new \WP_Role($slug, []);
            $registry->role_names[$slug] = $role['name'];
        }
    }

    /** A separate capability and role check keeps delegated settings managers out. */
    public static function admin(): bool {
        $user = wp_get_current_user();
        return !Access::assigned($user) && in_array('administrator', $user->roles, true)
            && current_user_can('manage_options') && current_user_can('promote_users');
    }

    /** Offer only ordinary WordPress roles as starting points. */
    public static function bases(): array {
        return array_filter(wp_roles()->get_names(), static fn($slug) => !str_starts_with($slug, self::PREFIX), ARRAY_FILTER_USE_KEY);
    }

    /** Keep audit fields explicit and never pass full request data to Core. */
    public static function log(string $event, array $details): void {
        self::logger()->add(new ActivityLogEntry($event, $details, wp_get_current_user()->user_login, 'AI'));
    }

    /** Use the same permanent Core activity store for reading and recording. */
    public static function logger(): ActivityLogger {
        return new ActivityLogger(new ActivityLogConfig([
            'storage' => 'permanent', 'storage_key' => 'hws_base_tools_ai_activity', 'max_entries' => 250,
        ]));
    }

    /** Reject concurrent writes and stale edits before changing either the policy or assignment. */
    public static function handle(): array|\WP_Error {
        if (!self::admin() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return new \WP_Error('forbidden', 'Only site administrators can manage AI accounts.');
        }
        global $wpdb;
        // Summary: Serialize saves on the site's database connection.
        // Issue: Simultaneous option-based locks let a second writer reach a stale update.
        // Solution: A nonblocking named lock is atomic, releases on disconnect and requires no stored lock option.
        $lock = 'hws_ai_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 48);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            return new \WP_Error('busy', 'Another change is in progress. Refresh and try again.');
        }
        try {
            wp_cache_delete(self::OPTION, 'options');
            return self::change(wp_unslash($_POST));
        } catch (FieldError $e) {
            // Core sends the extra keys with its normal refusal, so the screen can place each line.
            throw new AjaxFailure($e->getMessage(), 400, 'invalid', ['field' => $e->field, 'errors' => $e->lines]);
        } catch (\InvalidArgumentException $e) {
            return new \WP_Error('invalid', $e->getMessage());
        } catch (\Throwable $e) {
            return new \WP_Error('failed', 'The operation could not finish. Refresh and check the activity record before retrying.');
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** Validate the whole operation and commit the resulting role and history in one option write. */
    private static function change(array $input): array {
        $roles = self::all();
        $action = $input['operation'] ?? '';
        $slug = (string) ($input['role'] ?? '');
        $role = $roles[$slug] ?? null;
        if ($action !== 'create' && (!$role || (int) ($input['revision'] ?? 0) !== count($role['history']))) {
            throw new \InvalidArgumentException('This role was changed or deleted somewhere else. Reload the page to see the latest version.');
        }
        if ($action === 'user') {
            return Accounts::create($slug, $input);
        }
        $event = 'AI role changed';
        $file = $_FILES['policy'] ?? [];
        $uploaded = ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $source = 0;
        if ($action === 'delete') {
            $users = get_users(['role' => $slug, 'fields' => ['user_login']]);
            if ($users) {
                throw new \InvalidArgumentException('Move these users to another role in Users → All Users before deleting: ' . implode(', ', wp_list_pluck($users, 'user_login')));
            }
            unset($roles[$slug]);
            $event = 'AI role deleted';
        } else {
            if ($action === 'restore') {
                $source = (int) ($input['source'] ?? 0);
                $revision = $role['history'][$source - 1] ?? null;
                if (!$revision) {
                    throw new \InvalidArgumentException('Choose a previous version.');
                }
                // Summary: Revalidate a previous policy with literal path separators.
                // Issue: JSON's escaped REST slashes were refused by the strict file grammar on restore.
                // Solution: Serialize the stored data with the same options as the downloadable document.
                $policy = Policy::parse(wp_json_encode($revision['policy'], JSON_UNESCAPED_SLASHES));
                $event = 'AI restriction file restored';
            } elseif (in_array($action, ['create', 'edit'], true)) {
                $name = trim(sanitize_text_field($input['name'] ?? ''));
                $base = (string) ($input['base'] ?? '');
                if ($name === '' || strlen($name) > 80) {
                    throw new FieldError('name', 'Enter a name of up to 80 characters.');
                }
                if (!isset(self::bases()[$base])) {
                    throw new FieldError('base', 'Choose a starting role that exists on this site.');
                }
                foreach (wp_roles()->get_names() as $id => $label) {
                    if (($action === 'create' || $id !== $slug) && strcasecmp($name, $label) === 0) {
                        throw new FieldError('name', 'Another role already has this name. Choose a different one.');
                    }
                }
                if ($action === 'create') {
                    $slug = self::PREFIX . str_replace('-', '', wp_generate_uuid4());
                    $event = 'AI role created';
                    $role = ['history' => [], 'policy' => Policy::parse('{"version":1}')];
                }
                try {
                    $policy = $uploaded ? Policy::upload($file) : $role['policy'];
                } catch (\InvalidArgumentException $e) {
                    throw new FieldError('policy', Policy::lines($e->getMessage()));
                }
                $role['name'] = $name;
                $role['base'] = $base;
            } else {
                throw new \InvalidArgumentException('Unknown operation.');
            }
            $previous = $role['history'] ? end($role['history']) : [];
            $role['policy'] = $policy;
            $role['history'][] = [
                'policy' => $policy, 'actor' => wp_get_current_user()->user_login,
                'time' => time(), 'source' => $source, 'event' => $event,
                'file' => $uploaded ? $file['name'] : ($revision['file'] ?? $previous['file'] ?? 'Built-in defaults'),
                'uploader' => $uploaded ? wp_get_current_user()->user_login : ($revision['uploader'] ?? $previous['uploader'] ?? ''),
                'uploaded' => $uploaded ? time() : ($revision['uploaded'] ?? $previous['uploaded'] ?? 0),
            ];
            $roles[$slug] = $role;
        }
        if (!update_option(self::OPTION, $roles, false)) {
            throw new \InvalidArgumentException('Role could not be saved.');
        }
        $context = ['role' => $role['name'], 'id' => $slug, 'revision' => count($role['history']), 'restored_from' => $source];
        self::log($event, $context);
        if ($uploaded && in_array($action, ['create', 'edit'], true)) {
            self::log('AI restriction file uploaded', $context + ['file' => $file['name']]);
        }
        return ['message' => $event . '.', 'role' => $slug];
    }
}
