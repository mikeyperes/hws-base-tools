<?php
/** Keep the private settings of protected Elementor forms out of an AI account's reach while pages stay editable. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

// Summary: Mask a protected form's private settings when page data is read, and put the stored ones back when it is saved.
// Issue: Elementor form rules hid every template and the whole page data, so AI accounts got a missing-kit warning
// and could not load or save a page. Masking on read alone would make a save wipe the form's recipients.
// Solution: Leave pages and templates open, and hold only the form's own action settings, matched by element ID.
// Test: tests/ai-accounts.php, "AI Elementor".
final class ElementorForms {
    private const DATA = '_elementor_data';
    private const CACHE = '_elementor_element_cache';
    /** Settings that say what happens to an entry: recipients, messages, addresses and outside services. */
    private const PRIVATE_SETTINGS = '~^(?:submit_actions$|actions-after-submit$|email(?:2)?(?:_|$)|redirect_(?:to|url)$|webhook|mailchimp_|drip_|activecampaign_|getresponse_|convertkit_|mailerlite|mailpoet|slack_|discord_)~';

    /** Answer a metadata read with the private settings removed. Other reads pass through unchanged. */
    public static function read(mixed $value, int $id, string $key, bool $single, array $policy): mixed {
        if (($key !== '' && $key !== self::DATA) || !self::applies($policy)) {
            return $value;
        }
        $all = $value === null ? self::stored($id) : null;
        if ($key === '') {
            $all ??= (array) $value;
            foreach ((array) ($all[self::DATA] ?? []) as $index => $json) {
                $all[self::DATA][$index] = self::mask($json, $policy);
            }
            return $all;
        }
        $rows = $value === null ? (array) ($all[self::DATA] ?? []) : (array) $value;
        if (!$rows) {
            return $value;
        }
        return array_map(static fn($json) => self::mask($json, $policy), array_values($rows));
    }

    /** Return page data without the private settings of protected forms. */
    public static function mask(mixed $json, array $policy): mixed {
        return self::rewrite($json, $policy, []);
    }

    /** Return page data whose protected forms carry exactly the private settings already stored for them. */
    public static function restore(mixed $json, array $stored, array $policy): mixed {
        $kept = [];
        foreach ($stored as $source) {
            $data = is_string($source) ? json_decode($source, true) : null;
            if (is_array($data)) {
                self::collect($data, $kept);
            }
        }
        return self::rewrite($json, $policy, $kept);
    }

    /** Save page data with the stored private settings, on every WordPress metadata update. */
    public static function update(mixed $check, int $id, string $key, mixed $value, mixed $previous = ''): mixed {
        return self::write($check, $id, $key, $value,
            static fn(string $clean) => update_metadata('post', $id, $key, wp_slash($clean), $previous));
    }

    /** Apply the same protection when page data is added for the first time, as for a new revision. */
    public static function add(mixed $check, int $id, string $key, mixed $value, bool $unique = false): mixed {
        return self::write($check, $id, $key, $value,
            static fn(string $clean) => add_metadata('post', $id, $key, wp_slash($clean), $unique));
    }

    /** Replace an AI account's write with the protected copy. The second pass through this filter changes nothing. */
    private static function write(mixed $check, int $id, string $key, mixed $value, callable $save): mixed {
        if ($check !== null || ($key !== self::DATA && $key !== self::CACHE) || !($policy = Access::policy()) || !self::applies($policy)) {
            return $check;
        }
        // Summary: Never let an AI request store Elementor's rendered copy of a page.
        // Issue: The AI sees protected forms blank, and that rendering could be cached and shown to visitors.
        // Solution: Refuse the cache write, so Elementor builds it again on a visitor's request.
        if ($key === self::CACHE) {
            return false;
        }
        $post = get_post($id);
        $sources = [];
        // A revision or autosave takes the live page's settings first, then its own.
        foreach (array_filter([$post && $post->post_type === 'revision' ? (int) $post->post_parent : 0, $id]) as $source) {
            $sources[] = self::stored($source)[self::DATA][0] ?? '';
        }
        $clean = self::restore($value, array_reverse($sources), $policy);
        return $clean === $value ? $check : $save($clean);
    }

    /** Tell whether the role protects any Elementor form. */
    private static function applies(array $policy): bool {
        return Forms::protected($policy, 'elementor');
    }

    /** Read a post's saved metadata past the read filters. */
    private static function stored(int $id): array {
        $all = wp_cache_get($id, 'post_meta');
        if (!is_array($all)) {
            $all = update_meta_cache('post', [$id])[$id] ?? [];
        }
        return $all;
    }

    /** Tell whether an element is an Elementor form, in the classic widget or the newer form element. */
    private static function form(array $element): bool {
        return in_array('e-form', [$element['elType'] ?? '', $element['widgetType'] ?? ''], true)
            || ($element['widgetType'] ?? '') === 'form';
    }

    /** Gather each stored form's private settings by element ID. Later sources replace earlier ones. */
    private static function collect(array $elements, array &$kept): void {
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            if (self::form($element) && isset($element['id'])) {
                $settings = (array) ($element['settings'] ?? []);
                $private = self::pick($settings);
                if ($dynamic = self::pick((array) ($settings['__dynamic__'] ?? []))) {
                    $private['__dynamic__'] = $dynamic;
                }
                $kept[(string) $element['id']] = $private;
            }
            self::collect((array) ($element['elements'] ?? []), $kept);
        }
    }

    /** Keep only the private settings of a settings list. */
    private static function pick(array $settings): array {
        return array_filter($settings, static fn($name) => preg_match(self::PRIVATE_SETTINGS, (string) $name) === 1, ARRAY_FILTER_USE_KEY);
    }

    /** Set each protected form's private settings to the kept ones, or none, and leave unchanged data exactly as it was. */
    private static function rewrite(mixed $json, array $policy, array $kept): mixed {
        if (!is_string($json) || (!str_contains($json, 'form'))) {
            return $json;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return $json;
        }
        $changed = false;
        $data = self::walk($data, $policy, $kept, $changed);
        return $changed ? wp_json_encode($data) : $json;
    }

    /** Visit every element, however deeply it is nested. */
    private static function walk(array $elements, array $policy, array $kept, bool &$changed): array {
        foreach ($elements as $index => $element) {
            if (!is_array($element)) {
                continue;
            }
            $id = (string) ($element['id'] ?? '');
            // An element without an ID cannot be matched to a rule, so it is protected.
            if (self::form($element) && ($id === '' || Forms::protected($policy, 'elementor', $id))) {
                $before = (array) ($element['settings'] ?? []);
                $settings = array_diff_key($before, self::pick($before));
                $dynamic = (array) ($settings['__dynamic__'] ?? []);
                $dynamic = array_diff_key($dynamic, self::pick($dynamic));
                $restore = $kept[$id] ?? [];
                $dynamic += $restore['__dynamic__'] ?? [];
                unset($restore['__dynamic__'], $settings['__dynamic__']);
                $settings += $restore + ($dynamic ? ['__dynamic__' => $dynamic] : []);
                if ($settings != $before) {
                    $element['settings'] = $settings;
                    $changed = true;
                }
            }
            if (!empty($element['elements'])) {
                $element['elements'] = self::walk((array) $element['elements'], $policy, $kept, $changed);
            }
            $elements[$index] = $element;
        }
        return $elements;
    }
}
