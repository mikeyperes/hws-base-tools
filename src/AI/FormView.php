<?php
/** Build the AI tab's forms from Hexa WP Core controls, with help and errors under every field. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\WpAdminComponents\{DynamicButton, DynamicNotice};

/** Each form has its own prefix, so labels and errors keep pointing at the right field. */
final class FormView {
    /** Start a form that is checked by the script, which writes errors under the fields. */
    public static function open(string $prefix, string $label): string {
        return '<form method="post" enctype="multipart/form-data" autocomplete="off" novalidate id="' . esc_attr($prefix) . '" aria-label="' . esc_attr($label) . '">';
    }

    /** Stack the label, the control, its help and its errors. {attrs} receives the accessibility attributes. */
    public static function field(string $prefix, string $name, string $label, string $control, string $help = '', string $after = ''): string {
        $id = $prefix . '-' . $name;
        $attrs = 'id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" aria-describedby="' . esc_attr(($help ? $id . '-help ' : '') . $id . '-error') . '"';
        return '<div class="hpc-field hws-ai-field" data-field="' . esc_attr($name) . '"><label for="' . esc_attr($id) . '"><span>' . esc_html($label) . '</span></label>'
            . str_replace('{attrs}', $attrs, $control)
            . ($help ? '<p class="hpc-small" id="' . esc_attr($id) . '-help">' . esc_html($help) . '</p>' : '')
            . '<ul class="hws-ai-errors" id="' . esc_attr($id) . '-error" hidden></ul></div>' . $after;
    }

    /** Render one text, email, password or file input. */
    public static function input(string $type, string $value = '', string $extra = 'required'): string {
        return '<input type="' . esc_attr($type) . '" value="' . esc_attr($value) . '" {attrs} ' . $extra . '>';
    }

    /** Render a box for text of several lines. Braces are encoded, so typed text never looks like the {attrs} mark. */
    public static function area(string $value, int $rows): string {
        return '<textarea rows="' . $rows . '" spellcheck="false" autocapitalize="off" {attrs}>' . str_replace('{', '&#123;', esc_textarea($value)) . '</textarea>';
    }

    /** Render one list of roles. Each option is role => [label, optional data-revision]. */
    public static function select(array $options, string $chosen = ''): string {
        return '<select {attrs} required>' . self::options($options, $chosen) . '</select>';
    }

    /** Offer the ordinary WordPress roles first, then the AI roles this site already has. */
    public static function roles(array $roles, string $chosen = ''): string {
        $bases = Roles::bases();
        $typical = $own = [];
        foreach ($bases as $base => $label) {
            if (!isset($roles[Roles::PREFIX . $base])) {
                $typical[Roles::TYPICAL . $base] = [$label, 0];
            }
        }
        foreach ($roles as $slug => $role) {
            $rules = RuleText::write($role['policy']) === '' ? 'no block rules' : 'with block rules';
            $own[$slug] = [$role['name'] . ' (starts from ' . ($bases[$role['base']] ?? 'a missing role') . ', ' . $rules . ')', count($role['history'])];
        }
        if ($chosen === '') {
            // Start on a modest role, so nobody hands out administrator powers by not choosing.
            $chosen = isset($roles[Roles::PREFIX . 'editor']) ? Roles::PREFIX . 'editor' : Roles::TYPICAL . 'editor';
        }
        return '<select {attrs} required>'
            . ($typical ? '<optgroup label="Typical WordPress roles, no rules needed">' . self::options($typical, $chosen) . '</optgroup>' : '')
            . ($own ? '<optgroup label="AI roles on this site">' . self::options($own, $chosen) . '</optgroup>' : '') . '</select>';
    }

    /** Render the choices under their neutral codes. A version number lets the save notice that a role changed in the meantime. */
    private static function options(array $options, string $chosen): string {
        $html = '';
        foreach ($options as $value => [$label, $revision]) {
            $html .= '<option value="' . esc_attr(RoleChoice::code((string) $value)) . '"' . ($revision ? ' data-revision="' . (int) $revision . '"' : '')
                . selected($chosen, (string) $value, false) . '>' . esc_html($label) . '</option>';
        }
        return $html;
    }

    /** Name the account a form changes. */
    public static function account(int $id): string {
        return '<input type="hidden" name="user" value="' . $id . '">';
    }

    /** Close a form with its action, the version it was opened on and a place for the result. */
    public static function close(string $operation, string $label, string $working, string $slug = '', int $revision = 0, string $class = 'hpc-button'): string {
        $html = '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        if ($slug !== '') {
            $html .= '<input type="hidden" name="role" value="' . esc_attr(RoleChoice::code($slug)) . '"><input type="hidden" name="revision" value="' . $revision . '">';
        }
        return $html . DynamicNotice::render(['dismissible' => false])
            . '<div>' . DynamicButton::render(['label' => $label, 'working_label' => $working, 'class' => $class, 'attrs' => ['data-save-ai' => true]]) . '</div></form>';
    }
}
