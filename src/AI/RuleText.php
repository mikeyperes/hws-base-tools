<?php
/** Read and write the block rules as simple lines, such as "plugin: gravityforms". */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Lines are only another way to write the rules. Policy checks every rule, whichever way it arrives. */
final class RuleText {
    /** Rule field => the words that start its line. */
    public const KINDS = [
        'plugins' => 'plugin', 'tables' => 'table', 'screens' => 'screen', 'menus' => 'menu', 'post_types' => 'content type',
        'post_ids' => 'item', 'forms' => 'form', 'user_data' => 'people', 'options' => 'setting', 'rest' => 'data address',
        'ajax' => 'background action', 'exports' => 'exports', 'file_editing' => 'file editing',
        'deny' => 'remove ability', 'grant' => 'add ability',
    ];
    /** The two rules that are a choice, not a name: the word in the line => the stored value. */
    private const CHOICES = ['exports' => ['blocked' => true, 'allowed' => false], 'file_editing' => ['blocked' => true]];

    /**
     * Read rules from any source: lines, or a JSON document when the text starts like one.
     *
     * Returns the checked policy, the rules as lines, the line number of every rule, and the text to keep when a person wrote lines.
     */
    public static function read(string $document): array {
        // Windows editors put an invisible mark in front of a text file.
        $document = str_starts_with($document, "\xEF\xBB\xBF") ? substr($document, 3) : $document;
        if (preg_match('/^\s*[{\[]/', $document)) {
            $policy = Policy::parse($document);
            $text = self::write($policy);
            return ['policy' => $policy, 'text' => $text, 'lines' => self::compile($text)[1], 'typed' => null];
        }
        if (strlen($document) > Policy::LIMIT) {
            throw new \InvalidArgumentException('file: maximum size is 65,536 bytes.');
        }
        if (preg_match('/[^\P{C}\s\p{Cf}]/u', $document) !== 0) {
            throw new \InvalidArgumentException('file: the text holds characters that cannot be read. Use plain text.');
        }
        $text = rtrim(str_replace(["\r\n", "\r"], "\n", $document));
        [$rules, $lines, $errors] = self::compile($text);
        try {
            $policy = Policy::check(['version' => 1] + $rules);
        } catch (\InvalidArgumentException $refusal) {
            $errors += self::locate($refusal->getMessage(), $lines, $rules);
        }
        if ($errors) {
            ksort($errors);
            throw new \InvalidArgumentException(implode("\n", array_map(static fn($line, $problem) => "Line $line: $problem", array_keys($errors), $errors)));
        }
        return ['policy' => $policy, 'text' => $text, 'lines' => $lines, 'typed' => $text];
    }

    /** Write a policy as lines. File editing is left out, because it is always blocked. */
    public static function write(array $policy): string {
        $lines = [];
        foreach (self::KINDS as $field => $word) {
            if ($field === 'exports') {
                $lines = array_merge($lines, !empty($policy['exports']) ? ["$word: blocked"] : []);
            } elseif ($field !== 'file_editing') {
                foreach ($policy[$field] ?? [] as $value) {
                    $lines[] = "$word: $value";
                }
            }
        }
        return implode("\n", $lines);
    }

    /** Give the lines to show for a saved version: the text as it was typed with its notes, or the lines of its file. */
    public static function saved(array $revision): string {
        return $revision['text'] ?? self::write($revision['policy']);
    }

    /** Suggest the one known name that differs by a letter or two, or nothing. */
    public static function nearest(string $name, array $known): string {
        $best = '';
        $least = min(3, max(1, intdiv(strlen($name), 3) + 1));
        foreach ($known as $candidate) {
            $distance = levenshtein(strtolower($name), strtolower((string) $candidate));
            if ($distance < $least) {
                [$best, $least] = [(string) $candidate, $distance];
            }
        }
        return $best;
    }

    /** Sort the lines into rule fields. Returns the fields, the line number of every value and the problems by line number. */
    private static function compile(string $text): array {
        $rules = $lines = $errors = [];
        foreach (explode("\n", $text) as $index => $line) {
            $number = $index + 1;
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            [$word, $value] = array_map('trim', explode(':', $line, 2)) + [1 => null];
            $field = self::field($word);
            if ($value === null) {
                $errors[$number] = 'start with the kind of rule and a colon, for example “plugin: gravityforms”. Start a note with #.';
            } elseif ($field === '') {
                $close = self::nearest($word, self::KINDS);
                $errors[$number] = '“' . self::brief($word) . '” is not a kind of rule. ' . ($close !== '' ? "Did you mean “{$close}”?" : 'Use one of these: ' . implode(', ', self::KINDS) . '.');
            } elseif ($value === '') {
                $errors[$number] = 'write what to block after “' . self::KINDS[$field] . ':”.';
            } elseif (isset(self::CHOICES[$field])) {
                $choice = self::CHOICES[$field][strtolower($value)] ?? null;
                if ($choice === null) {
                    $errors[$number] = 'write “' . self::KINDS[$field] . ': blocked”' . ($field === 'exports' ? ' or “exports: allowed”' : '') . '.';
                } elseif (isset($rules[$field])) {
                    $errors[$number] = 'this was already set in line ' . $lines[$field][0] . '.';
                } else {
                    [$rules[$field], $lines[$field]] = [$choice, [$number]];
                }
            } else {
                $rules[$field][] = $field === 'post_ids' && preg_match('/^[1-9]\d{0,17}$/D', $value) ? (int) $value : $value;
                $lines[$field][] = $number;
            }
        }
        return [$rules, $lines, $errors];
    }

    /** Accept the line words and the JSON field names, in any case. */
    private static function field(string $word): string {
        $plain = static fn(string $name): string => (string) preg_replace('/[\s_-]+/', ' ', strtolower($name));
        foreach (self::KINDS as $field => $kind) {
            if (in_array($plain($word), [$kind, $plain($field)], true)) {
                return $field;
            }
        }
        return '';
    }

    /** Turn the checker's list positions into line numbers, with what the line should hold. */
    private static function locate(string $message, array $lines, array $rules): array {
        $errors = [];
        foreach (explode("\n", $message) as $problem) {
            if (preg_match('/^([a-z_]+)\[(\d+)\]: (.*)$/', $problem, $found)) {
                [, $field, $index, $reason] = $found;
                $value = (string) $rules[$field][(int) $index];
                if ($reason === 'duplicate value.') {
                    $reason = 'this repeats line ' . $lines[$field][array_search($rules[$field][(int) $index], $rules[$field], true)] . '.';
                } elseif ($field !== 'grant') {
                    $reason = '“' . self::brief($value) . '” cannot be used here. ' . (preg_match('/[\s,;#]/', $value) ? 'Write one name on each line, and notes on their own line. ' : '')
                        . 'Expected: ' . Guide::accepts($field);
                }
                $errors[$lines[$field][(int) $index]] = $reason;
            } else {
                // Only the number of values has no position of its own. The first line past the limit is the one to look at.
                $field = strstr($problem, ':', true);
                $errors[$lines[$field][Policy::ITEMS] ?? 1] = 'there are more than ' . Policy::ITEMS . ' “' . (self::KINDS[$field] ?? $field) . '” lines. Use fewer, or a name ending in * where that is allowed.';
            }
        }
        return $errors;
    }

    /** Shorten a refused word, so one problem stays one readable line. */
    private static function brief(string $value): string {
        return mb_strlen($value) > 60 ? mb_substr($value, 0, 60) . '…' : $value;
    }
}
