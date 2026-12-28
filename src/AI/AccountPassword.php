<?php
/** Hold the password rules for a new AI user and print their checklist. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\StrongPassword\PasswordRules;

/** Hexa WP Core checks the rules on the page and here. This class only chooses the values, the words and the markup. */
final class AccountPassword {
    private const MIN = 16;
    private const MAX = 256;

    /** Give the one set of rules that the form shows and the save enforces. */
    public static function rules(): PasswordRules {
        return new PasswordRules([
            'min' => self::MIN, 'max' => self::MAX, 'labels' => ['length' => self::MIN . ' to ' . self::MAX . ' characters'],
            'forbid' => [
                // WordPress drops outer spaces when someone signs in, so such a password would never work.
                'edges' => ['label' => 'No space at the start or end', 'pattern' => '^ | $'],
                'control' => ['label' => 'No tabs or line breaks', 'pattern' => '[\x00-\x1f]'],
            ],
        ]);
    }

    /** Print one row per rule. The last two stay hidden until the password breaks them. */
    public static function checklist(string $input): string {
        $rules = self::rules();
        $first = array_column($rules->rows(''), 'id');
        $html = '<ul class="hws-ai-password" id="' . esc_attr($input) . '-rules" aria-label="What the password needs" data-password-for="' . esc_attr($input)
            . '" data-password-rules="' . esc_attr($rules->json()) . '">';
        foreach ($rules->labels() as $id => $words) {
            $needed = in_array($id, $first, true);
            // The mark is only drawn, so a screen reader hears the state in words: something to add, or something to take out.
            $html .= '<li data-password-rule="' . esc_attr($id) . '" data-ok="false"' . ($needed ? '' : ' hidden') . '>' . esc_html($words)
                . '<span class="screen-reader-text"> <span data-password-when="ok" hidden>(done)</span><span data-password-when="open">(' . ($needed ? 'missing' : 'remove it') . ')</span></span></li>';
        }
        return $html . '</ul>';
    }
}
