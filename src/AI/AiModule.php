<?php
/** Connect AI administration and the optional runtime restrictions to Hexa WP Core. */
declare(strict_types=1);

namespace HWS\BaseTools\AI;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\StrongPassword\PasswordScript;
use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** Load the administrative actions independently from the account-specific filters. */
final class AiModule implements ModuleInterface {
    /** Register hooks only. No roles, jobs, pages or options are created at activation. */
    public function register(): void {
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('hws ai', Commands::class);
        }
        add_action('wp_roles_init', [Roles::class, 'register']);
        add_action('plugins_loaded', [self::class, 'boot'], 21);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        // These follow an account out of its AI role, so they also run on a site whose last AI role is gone.
        add_action('wp_authenticate_application_password_errors', [AppKeys::class, 'check'], PHP_INT_MAX, 3);
        add_action('remove_user_role', [RestrictedUsers::class, 'left'], 10, 2);
        add_action('deleted_user', [RestrictedUsers::class, 'forget']);
        AjaxActionRegistry::create([
            'action_prefix' => 'hws_base_tools', 'nonce_action' => 'hws_base_tools_ai',
            'nonce_field' => 'nonce', 'capability' => PluginMetadata::ADMIN_CAPABILITY,
        ])->register(['ai_save' => ['callback' => [Roles::class, 'handle']], 'ai_outcome' => ['callback' => [Outcome::class, 'handle']]]);
    }

    /** Roles may have initialized before this module. Refuse privileges even for orphaned assignments. */
    public static function boot(): void {
        $roles = Roles::all();
        if (!$roles && !is_multisite()) {
            return;
        }
        TableGuard::load($roles);
        add_filter('query', [TableGuard::class, 'filter'], PHP_INT_MAX);
        add_action('switch_blog', [Roles::class, 'reloadTables'], PHP_INT_MAX, 0);
        add_action('registered_post_type', [RestrictedPlugins::class, 'registeredType'], -PHP_INT_MAX, 2);
        if (isset($GLOBALS['wp_roles'])) {
            Roles::register(wp_roles());
        }
        foreach (RestrictedPlugins::names('filters') as $hook) {
            add_filter($hook, [RestrictedPlugins::class, 'capability'], PHP_INT_MAX);
        }
        foreach (['activate_plugin', 'deactivate_plugin'] as $hook) {
            add_action($hook, [RestrictedPlugins::class, 'changing'], -PHP_INT_MAX);
        }
        add_action('current_screen', [RestrictedPlugins::class, 'screen'], -PHP_INT_MAX);
        Content::protectSettings();
        add_filter('user_has_cap', [Access::class, 'capabilities'], PHP_INT_MAX, 4);
        add_filter('map_meta_cap', [Access::class, 'map'], PHP_INT_MAX, 4);
        add_filter('wp_is_application_passwords_available_for_user', [Access::class, 'passwords'], PHP_INT_MAX, 2);
        add_filter('authenticate', [Access::class, 'authenticate'], PHP_INT_MAX);
        add_action('init', [Requests::class, 'guard'], -PHP_INT_MAX);
        add_action('admin_init', [Requests::class, 'guard'], -PHP_INT_MAX);
        add_action('admin_init', [Requests::class, 'dispatch'], PHP_INT_MAX);
        add_filter('rest_pre_dispatch', [Requests::class, 'rest'], -PHP_INT_MAX, 3);
        add_filter('rest_request_before_callbacks', [self::class, 'beforeCallback'], PHP_INT_MAX, 3);
        add_action('export_wp', [Requests::class, 'export'], -PHP_INT_MAX);
        add_action('admin_menu', [Requests::class, 'menus'], PHP_INT_MAX);
        add_action('network_admin_menu', [Requests::class, 'menus'], PHP_INT_MAX);
        add_action('admin_bar_menu', [Requests::class, 'toolbar'], PHP_INT_MAX);
        add_action('pre_get_posts', [Content::class, 'query'], PHP_INT_MAX);
        add_filter('posts_where', [Content::class, 'where'], PHP_INT_MAX);
        add_filter('posts_results', [Content::class, 'results'], PHP_INT_MAX);
        add_filter('get_post_metadata', [Content::class, 'postMeta'], PHP_INT_MAX, 4);
        add_filter('get_user_metadata', [Content::class, 'userMeta'], PHP_INT_MAX, 4);
        add_filter('update_post_metadata', [ElementorForms::class, 'update'], PHP_INT_MAX, 5);
        add_filter('add_post_metadata', [ElementorForms::class, 'add'], PHP_INT_MAX, 5);
        foreach (['add_user_metadata', 'update_user_metadata', 'delete_user_metadata'] as $hook) {
            add_filter($hook, [Content::class, 'protectIdentity'], PHP_INT_MAX, 3);
        }
        add_filter('rest_authentication_errors', [Requests::class, 'requireNonce'], 99);
        add_filter('rest_prepare_post_type', [Requests::class, 'postType'], PHP_INT_MAX, 2);
        add_action('wp_dashboard_setup', [Requests::class, 'dashboard'], PHP_INT_MAX);
        add_filter('users_pre_query', [Content::class, 'users'], PHP_INT_MAX);
        add_filter('comments_pre_query', [Content::class, 'users'], PHP_INT_MAX);
        add_filter('pre_option', [Content::class, 'option'], PHP_INT_MAX, 2);
        add_filter('allowed_options', [Content::class, 'allowedOptions'], PHP_INT_MAX);
        add_filter('pre_update_option', [Content::class, 'update'], PHP_INT_MAX, 3);
        foreach (['the_author', 'the_author_posts_link', 'get_the_author_display_name', 'get_the_author_user_email',
            'get_the_author_first_name', 'get_the_author_last_name', 'get_the_author_description', 'get_avatar'] as $hook) {
            add_filter($hook, [Content::class, 'author'], PHP_INT_MAX);
        }
        foreach (['post', 'page', 'attachment', 'revision', 'autosave'] as $type) {
            add_filter('rest_prepare_' . $type, [Requests::class, 'redact'], PHP_INT_MAX, 3);
        }
        add_filter('pre_do_shortcode_tag', [Forms::class, 'shortcode'], PHP_INT_MAX, 3);
        add_filter('gform_get_form_filter', [Forms::class, 'gravity'], PHP_INT_MAX, 2);
        add_filter('elementor/widget/render_content', [Forms::class, 'elementor'], PHP_INT_MAX, 2);
        add_filter('wpforms_frontend_form_data', [self::class, 'wpformsData'], PHP_INT_MAX);
        add_filter('wpcf7_form_elements', [Forms::class, 'contact'], PHP_INT_MAX);
    }

    /** Recheck after the REST server resolves route parameters, including nested requests. */
    public static function beforeCallback($result, $handler, $request) {
        if (($policy = Access::policy()) && (RestrictedPlugins::owns($handler['callback'] ?? null, $policy)
            || RestrictedPlugins::owns($handler['permission_callback'] ?? null, $policy))) {
            return new \WP_Error('ai_forbidden', 'AI role access denied.', ['status' => 403]);
        }
        return Requests::rest($result, null, $request);
    }

    /** Stop WPForms display before it reads fields from a protected form. */
    public static function wpformsData($data) {
        return Forms::wpforms(true, $data) ? $data : [];
    }

    /** Tie the address to the file itself, because site caches keep one address for a year. */
    private static function version(string $file): string {
        return PluginMetadata::VERSION . '.' . (int) filemtime(PluginMetadata::root_path() . '/assets/admin/' . $file);
    }

    /** Load the script and stylesheet only when the administrator opens the AI tab. */
    public static function assets(): void {
        if (($_GET['page'] ?? '') === PluginMetadata::ADMIN_PAGE_SLUG && ($_GET['tab'] ?? '') === 'ai' && Roles::admin()) {
            wp_enqueue_style('hws-base-tools-ai', plugins_url('assets/admin/ai.css', PluginMetadata::plugin_file()), ['dashicons'], self::version('ai.css'));
            wp_enqueue_script('hws-base-tools-ai', plugins_url('assets/admin/ai.js', PluginMetadata::plugin_file()), [PasswordScript::register()], self::version('ai.js'), true);
        }
    }
}
