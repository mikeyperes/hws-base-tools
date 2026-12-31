<?php
/** Protect form managers, submissions and form output across the integrated providers. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Never expose an aggregate form manager that cannot isolate a restricted form. */
final class Forms {
    /** Match one exact provider and form key, or all forms belonging to that provider. */
    public static function protected(array $policy, string $provider, string $id = ''): bool {
        foreach ($policy['forms'] as $rule) {
            [$family, $key] = explode(':', $rule, 2);
            if ($provider === $family && ($id === '' || $key === '*' || $id === $key)) {
                return true;
            }
        }
        return false;
    }

    /** Recognize provider actions, REST namespaces, dashboard slugs and capability prefixes. */
    public static function blocked(string $name, array $policy): bool {
        if (!$policy['forms']) {
            return false;
        }
        $name = strtolower(ltrim($name, '/'));
        $families = [
            'gravity' => '~^(?:gravityforms|gravity_forms|gform|gf[/-]|gf_|rg_)~',
            'cf7' => '~^(?:contact-form-7|wpcf7|flamingo|cf7|cfdb7)~',
            'wpforms' => '~^wpforms~',
            // Summary: Close Elementor's submission screens and data, and the form panel's service lookups.
            // Issue: The editor's one request channel was closed too, so no page could be loaded or saved.
            // Solution: Leave the channel to Requests::editor, which judges each action inside it.
            // Test: tests/ai-accounts.php, "AI Elementor".
            'elementor' => '~^(?:e-form-submissions|pro_forms_|elementor.*(?:form|submission)|e_submissions)~',
            'core' => '~^(?:hws[-_]base[-_]tools|hexa).*?(?:form[-_]protection|newsletter|submission)~',
        ];
        foreach ($families as $provider => $pattern) {
            if (self::protected($policy, $provider) && preg_match($pattern, $name)) {
                return true;
            }
        }
        return false;
    }

    /** Cover form collections and entry post types even when opened via WordPress itself. */
    public static function types(array $policy): array {
        $types = array_merge($policy['post_types'], RestrictedPlugins::types($policy));
        foreach ([
            'cf7' => ['wpcf7_contact_form', 'flamingo_inbound', 'flamingo_contact', 'cf7db', 'cf7_entry'],
            'wpforms' => ['wpforms', 'wpforms_log', 'wpforms_entries', 'wpforms_payment'],
            // Templates and the site's kit stay open. ElementorForms protects the forms inside them.
            'elementor' => ['e_submissions'],
            'core' => ['hws_submission', 'hws_newsletter'],
        ] as $provider => $extra) {
            if (self::protected($policy, $provider)) {
                $types = array_merge($types, $extra);
            }
        }
        return array_unique($types);
    }

    /** Hide individual shortcode forms without exposing providers' combined administration. */
    public static function shortcode($output, string $tag, $attributes) {
        $policy = Access::policy();
        $provider = ['gravityform' => 'gravity', 'gravityforms' => 'gravity', 'wpforms' => 'wpforms',
            'contact-form-7' => 'cf7', 'contact-form' => 'cf7', 'hws_newsletter' => 'core'][$tag] ?? '';
        if (!$policy || !$provider) {
            return $output;
        }
        $id = (string) ($attributes['id'] ?? '');
        if ($provider === 'core' && self::protected($policy, 'core', (string) ($attributes['list'] ?? 'default'))) {
            return '';
        }
        if ($provider === 'cf7' && function_exists('wpcf7_get_contact_form_by_hash') && !is_numeric($id)) {
            $form = wpcf7_get_contact_form_by_hash($id);
            if ($form && self::protected($policy, $provider, (string) $form->id())) {
                return '';
            }
        }
        return self::protected($policy, $provider, $id) ? '' : $output;
    }

    /** Protect Gravity Forms embeds outside shortcodes. */
    public static function gravity(string $html, array $form): string {
        $policy = Access::policy();
        return $policy && self::protected($policy, 'gravity', (string) ($form['id'] ?? '')) ? '' : $html;
    }

    /** Protect Elementor Pro widgets by their internal element IDs. */
    public static function elementor(string $html, $widget): string {
        $policy = Access::policy();
        return $policy && $widget->get_name() === 'form' && self::protected($policy, 'elementor', (string) $widget->get_id()) ? '' : $html;
    }

    /** WPForms block and PHP embeds use the display permission filter. */
    public static function wpforms($allowed, $data) {
        $policy = Access::policy();
        return $policy && self::protected($policy, 'wpforms', (string) ($data['id'] ?? '')) ? false : $allowed;
    }

    /** Suppress rendered form HTML from the active Contact Form 7 instance. */
    public static function contact(string $html): string {
        $policy = Access::policy();
        if (!$policy || !self::protected($policy, 'cf7')) {
            return $html;
        }
        $form = class_exists('WPCF7_ContactForm') ? \WPCF7_ContactForm::get_current() : null;
        return self::protected($policy, 'cf7', $form ? (string) $form->id() : '') ? '' : $html;
    }
}
