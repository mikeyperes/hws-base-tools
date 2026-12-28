<?php
/** Put ability names and block rules into words an administrator can read. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

/** Wording only. Access decides what an account may do. */
final class Abilities {
    /** Area of the site => [ability name => what it allows]. */
    private const AREAS = [
        'Dashboard' => ['read' => 'sign in and open the dashboard'],
        'Posts' => ['edit_posts' => 'write and edit its own', 'edit_others_posts' => 'edit other people’s', 'publish_posts' => 'publish',
            'delete_posts' => 'delete its own', 'delete_others_posts' => 'delete other people’s', 'read_private_posts' => 'read private ones'],
        'Pages' => ['edit_pages' => 'write and edit its own', 'edit_others_pages' => 'edit other people’s', 'publish_pages' => 'publish',
            'delete_pages' => 'delete its own', 'delete_others_pages' => 'delete other people’s', 'read_private_pages' => 'read private ones'],
        'Media' => ['upload_files' => 'upload images and files'],
        'Categories and tags' => ['manage_categories' => 'add, edit and delete'],
        'Comments' => ['moderate_comments' => 'approve, edit and delete'],
        'Menus and design' => ['edit_theme_options' => 'change menus, widgets and theme settings', 'switch_themes' => 'switch the theme'],
        'Settings' => ['manage_options' => 'change site settings and most plugin settings'],
        'Plugins' => ['activate_plugins' => 'switch plugins on and off'],
        'Search engine settings' => ['rank_math_general' => 'general', 'rank_math_titles' => 'titles and descriptions',
            'rank_math_sitemap' => 'sitemaps', 'rank_math_redirections' => 'redirections', 'rank_math_onpage_general' => 'single pages'],
        'Its own sign-in' => ['wf2fa_activate_2fa_self' => 'set up two-factor sign-in for itself'],
        'Sign-in security settings' => ['wf2fa_manage_settings' => 'change the site’s two-factor settings'],
        'Users' => ['list_users' => 'see the list of users'],
        'Import and export' => ['import' => 'import content', 'export' => 'export content'],
        'Code inside content' => ['unfiltered_html' => 'add scripts and embed codes to posts and pages'],
    ];
    /** Close relatives of the areas above and old WordPress levels, which add nothing for the reader. */
    private const RELATED = '/^(?:level_\d+|edit_dashboard|manage_links|rank_math_.+|(?:edit|delete)_(?:published|private|others)_(?:posts|pages)|read_private_(?:posts|pages))$/';
    /** WordPress screens that block rules commonly name. */
    private const SCREENS = [
        'users.php' => 'Users', 'user-edit.php' => 'Edit user', 'profile.php' => 'Profile', 'tools.php' => 'Tools', 'export.php' => 'Export',
        'import.php' => 'Import', 'edit-comments.php' => 'Comments', 'export-personal-data.php' => 'Export personal data',
        'erase-personal-data.php' => 'Erase personal data', 'options-general.php' => 'General settings', 'plugins.php' => 'Plugins',
        'themes.php' => 'Themes', 'nav-menus.php' => 'Menus', 'widgets.php' => 'Widgets', 'upload.php' => 'Media library',
        'gf_edit_forms' => 'Gravity Forms', 'gf_entries' => 'Gravity Forms entries', 'gf_export' => 'Gravity Forms export',
        'wpcf7' => 'Contact Form 7', 'flamingo_inbound' => 'Contact Form 7 messages', 'wpforms-overview' => 'WPForms',
        'wpforms-entries' => 'WPForms entries', 'e-form-submissions' => 'Elementor form submissions',
    ];
    private const FORMS = ['gravity' => 'Gravity Forms', 'cf7' => 'Contact Form 7', 'elementor' => 'Elementor', 'wpforms' => 'WPForms', 'core' => 'Hexa'];
    private const PEOPLE = ['list' => 'the list of users', 'emails' => 'email addresses', 'personal' => 'personal details'];

    /** Sort every area into what the role can and cannot do. Areas this site does not have are left out. */
    public static function summary(array $held, array $known): array {
        $can = $cannot = [];
        foreach (self::AREAS as $area => $words) {
            $words = array_intersect_key($words, array_flip(array_merge($known, $held)));
            $yes = array_intersect_key($words, array_flip($held));
            if ($yes) {
                $can[$area] = implode(', ', $yes);
            }
            if ($no = array_diff_key($words, $yes)) {
                $cannot[$area] = implode(', ', $no);
            }
        }
        return ['can' => $can, 'cannot' => $cannot, 'other' => self::other($held)];
    }

    /** Count what other plugins add, so the summary never hides that more exists. */
    public static function other(array $held): int {
        $named = array_merge(...array_values(array_map('array_keys', self::AREAS)));
        return count(array_filter(array_diff($held, $named), static fn($cap) => !preg_match(self::RELATED, $cap)));
    }

    /** Describe what a set of block rules takes away. Exact addresses are marked for display as code. */
    public static function rules(array $policy): array {
        $rows = [];
        $screens = array_unique(array_merge($policy['screens'], $policy['menus']));
        if ($screens) {
            $rows[] = ['Admin screens it cannot open', array_map(static fn($name) => self::SCREENS[$name] ?? $name, $screens), false];
        }
        if ($policy['post_types']) {
            $rows[] = ['Content types it cannot see', array_map([self::class, 'type'], $policy['post_types']), false];
        }
        if ($policy['post_ids']) {
            $rows[] = ['Single items it cannot see', array_map([self::class, 'item'], $policy['post_ids']), false];
        }
        if ($policy['forms']) {
            $rows[] = ['Forms and entries it cannot see', array_map([self::class, 'form'], $policy['forms']), false];
        }
        if ($policy['user_data']) {
            $rows[] = ['Details about people it cannot see', array_map(static fn($key) => self::PEOPLE[$key], $policy['user_data']), false];
        }
        if (Access::noExport($policy)) {
            $rows[] = ['Exports', ['every bulk export is blocked'], false];
        }
        if (!empty($policy['plugins'])) {
            $names = array_change_key_case(SiteReport::plugins());
            $rows[] = ['Plugins it cannot use or switch', array_map(static fn($folder) => isset($names[strtolower($folder)]) ? $names[strtolower($folder)] . ' (' . $folder . ')' : $folder, $policy['plugins']), false];
        }
        foreach (['tables' => 'Database tables it cannot query',
            'options' => 'Settings it cannot read or change', 'rest' => 'Data addresses it cannot use', 'ajax' => 'Background actions it cannot run'] as $key => $label) {
            if (!empty($policy[$key])) {
                $rows[] = [$label, $policy[$key], true];
            }
        }
        return $rows;
    }

    /** Use the site's own name for a content type, or a readable form of a type that is not installed. */
    private static function type(string $type): string {
        $object = get_post_type_object($type);
        return $object ? $object->labels->name : ucfirst(str_replace(['_', '-'], ' ', $type));
    }

    /** Name a hidden item by its title and number, since titles are not unique. */
    private static function item(int $id): string {
        $title = get_the_title($id);
        return ($title !== '' ? '“' . wp_strip_all_tags($title) . '”' : 'Item') . ' (number ' . $id . ')';
    }

    /** Turn provider:key into a form a person recognizes. */
    private static function form(string $rule): string {
        [$provider, $key] = explode(':', $rule, 2);
        return $key === '*' ? 'every ' . self::FORMS[$provider] . ' form' : self::FORMS[$provider] . ' form ' . $key;
    }
}
