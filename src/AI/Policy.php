<?php
/** Validate the complete restriction document before any role is changed. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Version one uses flat lists so every accepted value has a single interpretation. */
final class Policy {
    public const LIMIT = 65536;
    public const ITEMS = 256;
    public const LABELS = [
        'grant' => 'Add abilities', 'deny' => 'Deny abilities',
        'plugins' => 'Block plugins', 'tables' => 'Block database tables',
        'screens' => 'Block admin screens', 'menus' => 'Hide and block menu pages',
        'post_types' => 'Hide content types', 'post_ids' => 'Hide individual items',
        'forms' => 'Protect forms and entries', 'user_data' => 'Hide user details',
        'options' => 'Block settings', 'rest' => 'Block REST paths and descendants',
        'ajax' => 'Block AJAX actions', 'exports' => 'Block exports',
        'file_editing' => 'Block file editing (always enforced)',
    ];

    /** Accept only actual HTTP uploads, bound the read independently of PHP metadata and return the text. */
    public static function upload(array $file): string {
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new \InvalidArgumentException('file: upload failed. Choose a .json or .txt file up to 64 KiB.');
        }
        self::filename((string) $file['name']);
        if (!in_array(strtolower((string) ($file['type'] ?? '')), ['application/json', 'text/json', 'text/plain', 'application/octet-stream', ''], true)) {
            throw new \InvalidArgumentException('file: expected plain text or JSON.');
        }
        return (string) file_get_contents($file['tmp_name'], false, null, 0, self::LIMIT + 1);
    }

    /** Both transports record only a safe file name in revision history. */
    public static function filename(string $name): void {
        if (!preg_match('/^[a-zA-Z0-9_-]+\.(json|txt)$/D', $name)) {
            throw new \InvalidArgumentException('file: use a simple name ending in .json or .txt.');
        }
    }

    /** Match exact identifiers or one explicitly requested, nonempty name start. */
    public static function matches(array $rules, string $name): bool {
        foreach ($rules as $rule) {
            if ($name === $rule || (str_ends_with($rule, '*') && str_starts_with($name, substr($rule, 0, -1)))) {
                return true;
            }
        }
        return false;
    }

    /** Supply new fields on older saved policies without rewriting their history. */
    public static function defaults(array $policy): array {
        return $policy + ['exports' => false, 'file_editing' => true] + array_fill_keys(array_keys(self::LABELS), []);
    }

    /** Reject ambiguous encodings, duplicate keys, unknown fields and executable markup together. */
    public static function parse(string $json, ?array $grantable = null): array {
        if (strlen($json) > self::LIMIT) {
            throw new \InvalidArgumentException('file: maximum size is 65,536 bytes.');
        }
        try {
            $object = json_decode($json, false, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \InvalidArgumentException('file: invalid JSON. ' . $error->getMessage());
        }
        if (!$object instanceof \stdClass) {
            throw new \InvalidArgumentException('file: expected a JSON object.');
        }
        $data = (array) $object;
        $errors = [];
        if (strpbrk($json, "<>\\") !== false) {
            $errors[] = 'file: markup and escape sequences are forbidden.';
        }
        preg_match_all('/"([^"]*)"\s*:/', $json, $keys);
        foreach (array_count_values($keys[1]) as $key => $count) {
            if ($count > 1) {
                $errors[] = "$key: duplicate field.";
            }
        }
        return self::check($data, $grantable, $errors);
    }

    /** Check every rule and value. A JSON file, an upload, the text box and the server command all end here. */
    public static function check(array $data, ?array $grantable = null, array $errors = []): array {
        if (($data['version'] ?? null) !== 1) {
            $errors[] = 'version: exactly the integer 1 is required.';
        }
        // Summary: Check uploaded grants against the actual site.
        // Issue: Fixed editor capabilities excluded plugin-defined privileges.
        // Solution: Resolve the available names once per document, never from user-supplied grants.
        $grantable ??= !empty($data['grant']) ? Access::grants() : [];
        foreach ($data as $name => $values) {
            if ($name === 'version') {
                continue;
            }
            if (!isset(self::LABELS[$name])) {
                $errors[] = "$name: unknown field.";
                continue;
            }
            if ($name === 'exports' || $name === 'file_editing') {
                if (!is_bool($values) || ($name === 'file_editing' && !$values)) {
                    $errors[] = "$name: expected " . ($name === 'exports' ? 'a boolean.' : 'true.');
                }
                continue;
            }
            if (!is_array($values) || count($values) > self::ITEMS) {
                $errors[] = "$name: expected an array of at most 256 items.";
                continue;
            }
            $seen = [];
            foreach ($values as $index => $value) {
                $field = $name . '[' . $index . ']';
                if (!self::identifier($name, $value, $grantable)) {
                    $errors[] = "$field: " . self::shown($value) . ($name === 'grant'
                        ? ' is not an ability this site can give an AI role.' : ' is not in the accepted form.');
                } elseif (isset($seen[$value])) {
                    $errors[] = "$field: duplicate value.";
                } else {
                    $seen[$value] = true;
                }
            }
        }
        if ($errors) {
            throw new \InvalidArgumentException(implode("\n", $errors));
        }
        return self::defaults($data);
    }

    /** Quote a refused value briefly, so the administrator can find it in the file. */
    private static function shown(mixed $value): string {
        return is_scalar($value) ? '"' . substr((string) (is_bool($value) ? var_export($value, true) : $value), 0, 60) . '"' : 'this value';
    }

    /** Turn the parser's message into one readable line per problem, counting list items from one. */
    public static function lines(string $message): array {
        return array_map(static function (string $line): string {
            $line = preg_replace_callback('/^([a-z_]+)\[(\d+)\]:/', static fn($m) => $m[1] . ', item ' . ($m[2] + 1) . ':', $line);
            return str_starts_with($line, 'file: ') ? ucfirst(substr($line, 6)) : $line;
        }, explode("\n", $message));
    }

    /** Match the same identifiers that the request guards compare. */
    public static function identifier(string $field, mixed $value, array $grantable = []): bool {
        if ($field === 'post_ids') {
            return is_int($value) && $value > 0;
        }
        if (!is_string($value) || strlen($value) > 160) {
            return false;
        }
        return match ($field) {
            'forms' => (bool) preg_match('/^(gravity|cf7|elementor|wpforms|core):(\*|[a-zA-Z0-9_-]+)$/D', $value),
            'user_data' => in_array($value, ['list', 'emails', 'personal'], true),
            'rest' => (bool) preg_match('~^(/[a-zA-Z0-9_-]+)+$~D', $value),
            'plugins' => (bool) preg_match('/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$/D', $value),
            'tables' => (bool) preg_match('/^[a-zA-Z0-9_$-]{1,64}$/D', $value),
            'ajax' => (bool) preg_match('/^[a-zA-Z0-9_-]+\*?$/D', $value),
            'screens', 'menus' => (bool) preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*(?:\.php)?\*?$~D', $value),
            'post_types' => (bool) preg_match('/^[a-z0-9_-]{1,20}$/D', $value),
            'grant' => in_array($value, $grantable, true),
            default => (bool) preg_match('/^[a-zA-Z0-9_-]+$/D', $value),
        };
    }
}
