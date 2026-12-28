<?php
/** Let an administrator type, check and save the block rules of one AI role. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton};

/** One column: what a rule does, the box, the result of a check, the buttons, then the names and the line kinds in folds. */
final class RuleBox {
    /** The names on this site by group. Line numbers and words in the box use the same kinds. */
    private const GROUPS = ['plugins' => 'Plugins', 'menus' => 'Admin screens', 'post_types' => 'Content types', 'forms' => 'Forms', 'tables' => 'Database tables'];
    private const EXAMPLE = "For example:\nplugin: gravityforms\ntable: wp_gf_entry\nscreen: export.php\nexports: blocked";

    // Summary: Keep the form and its folds in one marked part.
    // Issue: The folds follow the form's closing tag, so the script looked for the names inside the form and selecting one did nothing.
    // Solution: The script finds the box and the names through this part. Folds stay outside the form, like those of the other forms.
    // Test: signed-in browser, "Names on this site", select a name and see its line in the box.
    /** Render the box with the rules in force. */
    public static function form(string $slug, array $role, array $current, int $number): string {
        $prefix = 'hws-ai-rules-' . $slug;
        $text = RuleText::saved($current);
        $area = str_replace('<textarea ', '<textarea placeholder="' . str_replace("\n", '&#10;', esc_attr(self::EXAMPLE)) . '" ', FormView::area($text, min(20, max(8, substr_count($text, "\n") + 2))));
        // The numbers beside the lines are for the eye. Every message says its line number in words.
        $area = '<div class="hws-ai-lines"><pre aria-hidden="true" data-lines></pre>' . $area . '</div>';
        return '<div data-rules>' . FormView::open($prefix, 'Block rules of ' . $role['name'])
            . '<p>Each line closes one thing, and Save applies the rules at once to every AI user with this role, also while one is signed in. You and other users are not affected.</p>'
            . '<p>Blocking a plugin closes its menu, its direct address and the data behind it. The other rules close one part, such as a screen or a database table.</p>'
            . FormView::field($prefix, 'policy', 'Rules, one on each line', $area, 'Start a note with #. You can also paste a JSON rules file: checking or saving turns it into lines.')
            . '<div class="hpc-dynamic-notice hws-ai-check" data-check-result tabindex="-1" hidden></div>'
            . '<div class="hws-ai-tools">' . DynamicButton::render(['label' => 'Check rules', 'working_label' => 'Checking…', 'class' => 'hpc-button secondary', 'attrs' => ['data-check-ai' => true]]) . '</div>'
            . FormView::close('rules', 'Save rules', 'Saving…', $slug, $number)
            . self::fold('Names on this site', '<p>Select a name to add it to the box as a rule.</p><div data-names></div>', 'hws-ai-names')
            . self::fold('Kinds of rules', Guide::kinds()) . '</div>';
    }

    /** Print the names once for the page. The script puts them into the fold that is opened. */
    public static function names(): string {
        try {
            $names = SiteReport::names();
        } catch (\InvalidArgumentException) {
            return '<template id="hws-ai-names"><p>The names could not be read from the database. Reload the page to try again.</p></template>';
        }
        $html = '';
        foreach (self::GROUPS as $field => $title) {
            // A screen that is both a menu and a submenu is one rule.
            $kind = RuleText::KINDS[$field === 'menus' ? 'screens' : $field];
            $rows = '';
            $count = 0;
            ksort($names[$field], SORT_NATURAL | SORT_FLAG_CASE);
            foreach ($names[$field] as $name => $label) {
                if (Policy::identifier($field, (string) $name)) {
                    ++$count;
                    $rows .= '<li><button type="button" data-rule="' . esc_attr($kind . ': ' . $name) . '"><code>' . esc_html((string) $name) . '</code>'
                        . ($label !== '' && $label !== (string) $name ? ' <span>' . esc_html($label) . '</span>' : '') . '</button></li>';
                }
            }
            $html .= self::fold($title . ' (' . $count . ')', $rows === '' ? '<p>None found.</p>' : '<ul>' . $rows . '</ul>');
        }
        return '<template id="hws-ai-names">' . $html . '</template>';
    }

    /** Reuse Core's fold for the parts a person opens only when needed. */
    private static function fold(string $title, string $body, string $class = ''): string {
        return CoreUi::collapsible(['title' => $title, 'body_html' => $body, 'query_state' => false, 'class' => trim('hws-ai-fold ' . $class)]);
    }
}
