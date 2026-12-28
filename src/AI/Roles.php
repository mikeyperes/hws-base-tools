<?php
/** Manage AI role definitions and immutable policy revisions in WordPress. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\ActivityLog\{ActivityLogConfig, ActivityLogEntry, ActivityLogger};
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Account assignments persist, but no administrative capability is written into a WordPress role. */
final class Roles {
    public const PREFIX = 'hws_ai_';
    public const ADMIN = self::PREFIX . 'administrator';
    public const OPTION = 'hws_base_tools_ai_roles';
    /** Marks a choice of an ordinary WordPress role in the role list, such as base:editor. */
    public const TYPICAL = 'base:';

    private const STALE = 'This role was changed or deleted somewhere else. Reload the page to see the latest version.';

    private static bool $reading = false;

    /** Inspect only the assigned policy while keeping the raw role option private. */
    public static function definition(string $slug): ?array {
        return self::privately(static function () use ($slug): ?array {
            $role = self::all()[$slug] ?? null;
            if ($role) {
                $role['policy'] = Policy::defaults($role['policy']);
            }
            return $role;
        });
    }

    /** Run one internal read of the AI settings, which stay hidden from the AI account being checked. */
    public static function privately(callable $read): mixed {
        $before = self::$reading;
        self::$reading = true;
        try {
            return $read();
        } finally {
            self::$reading = $before;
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

    /** Read the destination site's table rules outside the SQL filter, even when switching as AI. */
    public static function reloadTables(): void {
        self::privately(static fn() => TableGuard::load(self::all()));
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
        self::logger()->add(new ActivityLogEntry($event, $details + Outcome::mark(), wp_get_current_user()->user_login, 'AI'));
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
        $input = wp_unslash($_POST);
        Outcome::begin($input);
        return self::save(RoleChoice::read($input), $_FILES['policy'] ?? []);
    }

    /** Server delivery is restricted to existing roles and the same administrator as the screen. The document is JSON or lines. */
    public static function apply(string $slug, string $name, string $json, bool $dryRun, ?int $revision): array|\WP_Error {
        if (!defined('WP_CLI') || !WP_CLI || !self::admin()) {
            return new \WP_Error('forbidden', 'Use --user with a site administrator.');
        }
        return self::save(['operation' => 'edit', 'role' => $slug, 'revision' => $revision],
            ['name' => $name, 'error' => UPLOAD_ERR_OK], $json, $dryRun);
    }

    /** Name the one lock that every AI change on this site holds while it saves. */
    public static function lock(): string {
        global $wpdb;
        return 'hws_ai_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 48);
    }

    /** Lock and re-read the site once so browser and server writes cannot overwrite a stale revision. */
    private static function save(array $input, array $file, ?string $json = null, bool $dryRun = false): array|\WP_Error {
        global $wpdb;
        // Summary: Serialize saves on the site's database connection.
        // Issue: Simultaneous option-based locks let a second writer reach a stale update.
        // Solution: A nonblocking named lock is atomic, releases on disconnect and requires no stored lock option.
        $lock = self::lock();
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            return new \WP_Error('busy', 'Another change is in progress. Refresh and try again.');
        }
        try {
            wp_cache_delete(self::OPTION, 'options');
            return self::route($input, $file, $json, $dryRun);
        } catch (FieldError $e) {
            if ($json !== null) {
                return new \WP_Error('invalid', $e->getMessage());
            }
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

    /** Send each change to its owner. While AI access is off, only the switch itself works, from the screen and from the server. */
    private static function route(array $input, array $file, ?string $json, bool $dryRun): array {
        if (!RestrictedUsers::actorIsAdministrator()) {
            throw new \InvalidArgumentException('Only site administrators can manage AI accounts.');
        }
        $action = (string) ($input['operation'] ?? '');
        if ($action === 'switch') {
            return SiteSwitch::change(($input['enabled'] ?? '') === '1');
        }
        if (!SiteSwitch::on()) {
            throw new \InvalidArgumentException('AI access is off on this site, so nothing was changed. Switch it on in the AI section of the HWS Base Tools settings first.');
        }
        return in_array($action, UserActions::ALL, true) ? UserActions::run($action, $input) : self::change($input, $file, $json, $dryRun);
    }

    /** Return the AI role a form chose: an existing one at the version shown, or a typical WordPress role made ready now. */
    public static function pick(array $input): string {
        $choice = (string) ($input['role'] ?? '');
        if (str_starts_with($choice, self::TYPICAL)) {
            return self::ready(substr($choice, strlen(self::TYPICAL)));
        }
        if (!isset(self::all()[$choice]) || (int) ($input['revision'] ?? 0) !== count(self::all()[$choice]['history'])) {
            throw new \InvalidArgumentException(self::STALE);
        }
        return $choice;
    }

    /** Return the ready-made AI role for an ordinary WordPress role, creating it without a restriction file when it is missing. */
    public static function ready(string $base): string {
        $slug = self::PREFIX . $base;
        if (isset(self::all()[$slug])) {
            return $slug;
        }
        $label = self::bases()[$base] ?? null;
        if ($label === null) {
            throw new FieldError('role', 'Choose a role that exists on this site.');
        }
        if (get_role($slug)) {
            throw new \InvalidArgumentException('The identifier of the AI ' . $label . ' role is already in use.');
        }
        $taken = array_map('strtolower', wp_roles()->get_names());
        $name = in_array(strtolower('AI ' . $label), $taken, true) ? 'AI ' . $label . ' (ready-made)' : 'AI ' . $label;
        self::change(['operation' => 'create', 'name' => $name, 'base' => $base], [], null, false, $slug);
        // WordPress built its role list before this role existed, and an account can only receive a listed role.
        if (wp_roles() instanceof \WP_Roles) {
            self::register(wp_roles());
        }
        return $slug;
    }

    /** Check the name and starting role of a new or edited role. */
    private static function identity(string $action, string $slug, array $input): array {
        $name = trim(sanitize_text_field($input['name'] ?? ''));
        $base = (string) ($input['base'] ?? '');
        if ($name === '' || strlen($name) > 80) {
            throw new FieldError('name', 'Enter a name of up to 80 characters.');
        }
        if (($action === 'edit' && $slug === self::ADMIN && $base !== 'administrator') || !isset(self::bases()[$base])) {
            throw new FieldError('base', 'Choose a starting role that exists on this site.');
        }
        foreach (wp_roles()->get_names() as $id => $label) {
            if (($action === 'create' || $id !== $slug) && strcasecmp($name, $label) === 0) {
                throw new FieldError('name', 'Another role already has this name. Choose a different one.');
            }
        }
        return ['name' => $name, 'base' => $base];
    }

    /** Read the rules this change brings, from the text box, an uploaded file or the server, and add what the site does not have. */
    private static function rules(string $slug, array $file, ?string $document, bool $box): array {
        try {
            if ($document === null) {
                $document = Policy::upload($file);
            } else {
                Policy::filename($file['name']);
            }
            // Clearing the box is a choice. An empty file is more likely a failed copy, and would remove every rule.
            if (!$box && trim($document) === '') {
                throw new \InvalidArgumentException('file: this file is empty. To remove every rule, clear the block rules on the AI tab.');
            }
            $read = RuleText::read($document);
        } catch (\InvalidArgumentException $e) {
            throw new FieldError('policy', Policy::lines($e->getMessage()));
        }
        // A ready-made role can only subtract. Legacy roles retain version one's grant semantics.
        if ($slug === self::ADMIN && $read['policy']['grant']) {
            throw new FieldError('policy', $read['typed'] === null ? 'AI Administrator only accepts restrictions. Leave grant empty.'
                : array_map(static fn($line) => "Line $line: AI Administrator only accepts restrictions. Remove this line.", $read['lines']['grant']));
        }
        // Line numbers help where the person sees lines: in the box, or in a file they wrote as lines.
        $numbered = $box || $read['typed'] !== null;
        $read['warnings'] = [];
        foreach (SiteReport::warnings($read['policy'], $read['lines']) as $line => $words) {
            $read['warnings'][] = $numbered ? "Line $line: $words" : ucfirst($words);
        }
        return $read;
    }

    /** Validate the whole operation and commit the resulting role and history in one option write. */
    private static function change(array $input, array $file, ?string $json, bool $dryRun, string $ready = ''): array {
        $roles = self::all();
        $action = $input['operation'] ?? '';
        $slug = (string) ($input['role'] ?? '');
        $role = $roles[$slug] ?? null;
        if ($json !== null && $role) {
            $input['revision'] ??= count($role['history']);
            $input['name'] = $role['name'];
            $input['base'] = $role['base'];
        }
        if ($action !== 'create' && (!$role || (int) ($input['revision'] ?? 0) !== count($role['history']))) {
            throw new \InvalidArgumentException(self::STALE);
        }
        $event = 'AI role changed';
        // The text box sends its rules like an uploaded file. Only the box asks for a check, which saves nothing.
        $box = in_array($action, ['rules', 'check'], true);
        $dryRun = $dryRun || $action === 'check';
        $read = [];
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
                $text = $revision['text'] ?? null;
                $event = 'AI restriction file restored';
            } elseif ($box || in_array($action, ['create', 'edit'], true)) {
                $identity = $box ? [] : self::identity($action, $slug, $input);
                if ($action === 'create') {
                    $slug = $ready !== '' ? $ready : self::PREFIX . str_replace('-', '', wp_generate_uuid4());
                    $event = 'AI role created';
                    $role = ['history' => [], 'policy' => Policy::parse('{"version":1}')];
                }
                if ($box || $uploaded) {
                    $read = self::rules($slug, $file, $json, $box);
                }
                $policy = $read['policy'] ?? $role['policy'];
                $text = $read ? $read['typed'] : (end($role['history'])['text'] ?? null);
                $event = $box ? 'AI block rules saved' : $event;
                $role = $identity + $role;
            } else {
                throw new \InvalidArgumentException('Unknown operation.');
            }
            if ($dryRun) {
                $result = ['role' => $slug, 'revision' => count($role['history']), 'dry_run' => true, 'warnings' => $read['warnings']];
                return $box ? $result + ['text' => $read['text'], 'converted' => $read['typed'] === null, 'html' => RoleView::rules($policy)] : $result;
            }
            $previous = $role['history'] ? end($role['history']) : [];
            $role['policy'] = $policy;
            $role['history'][] = [
                'policy' => $policy, 'actor' => wp_get_current_user()->user_login,
                'time' => time(), 'source' => $source, 'event' => $event,
                // Rules from the box have no file. Their text keeps the notes and the order they were typed in.
                'file' => $uploaded ? ($box ? '' : $file['name']) : ($revision['file'] ?? $previous['file'] ?? 'Built-in defaults'),
                'uploader' => $uploaded ? wp_get_current_user()->user_login : ($revision['uploader'] ?? $previous['uploader'] ?? ''),
                'uploaded' => $uploaded ? time() : ($revision['uploaded'] ?? $previous['uploaded'] ?? 0),
            ] + ($text === null ? [] : ['text' => $text]);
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
        return ['message' => $event . '.', 'role' => $slug, 'revision' => count($role['history']), 'warnings' => $read['warnings'] ?? []];
    }
}
