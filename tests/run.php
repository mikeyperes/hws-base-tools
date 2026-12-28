<?php
/** Standalone PHP CLI only. Loading inside WordPress redeclares core functions and stops that process. */
declare( strict_types=1 );

defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/' );

$root = dirname( __DIR__ );
$failures = [];
$passes = 0;

function expect_true( bool $condition, string $message ): void {
    global $failures, $passes;

    if ( $condition ) {
        ++$passes;
        echo "PASS {$message}\n";
        return;
    }

    $failures[] = $message;
    echo "FAIL {$message}\n";
}

function source( string $relative ): string {
    global $root;
    $contents = file_get_contents( $root . '/' . $relative );

    return false === $contents ? '' : $contents;
}

$options = [];

function get_option( string $key, mixed $default = false ): mixed {
    global $options;

    return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
}

function update_option( string $key, mixed $value, mixed $autoload = null ): bool {
    global $options;
    $changed = ! array_key_exists( $key, $options ) || $options[ $key ] !== $value;
    $options[ $key ] = $value;

    return $changed;
}

function wp_generate_password(): string {
    return 'generated-test-secret-1234567890';
}

function wp_salt(): string {
    return 'hws-test-only-salt';
}

function sanitize_key( string $value ): string {
    return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
}

function sanitize_text_field( mixed $value ): string {
    return trim( strip_tags( (string) $value ) );
}

function sanitize_hex_color( mixed $value ): ?string {
    $value = trim( (string) $value );

    return preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value ) ? $value : null;
}

function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
    return $value;
}

require_once __DIR__ . '/bootstrap-fields.php';
require_once $root . '/lib/hexa-wordpress-plugin-core/src/WpAdminTabs/TabDefinition.php';
require_once $root . '/lib/hexa-wordpress-plugin-core/src/WpAdminTabs/TabRegistry.php';
require_once $root . '/lib/hexa-wordpress-plugin-core/src/SearchQuery/SearchQueryConfiguration.php';
require_once $root . '/lib/hexa-wordpress-plugin-core/src/SearchQuery/SearchTermParser.php';
require_once $root . '/lib/hexa-wordpress-plugin-core/src/SearchQuery/SearchQueryEngine.php';
require_once $root . '/src/PluginRuntime/PluginMetadata.php';
require_once $root . '/src/BrandAssets/HighlightColorResolver.php';
require_once $root . '/src/PageLayoutStyling/PageLayoutSettings.php';
require_once $root . '/src/MaintenanceMode/MaintenanceSettings.php';
require_once $root . '/src/AdminDashboard/DashboardModuleDefinition.php';
require_once $root . '/src/AdminDashboard/DashboardRegistry.php';
require_once $root . '/src/FeatureCatalog/FeatureValueResolver.php';
require_once $root . '/src/FrontendContent/SearchBoxFeature.php';
require_once $root . '/src/FrontendContent/SearchQueryFeature.php';
require_once $root . '/src/Security/SecretStore.php';
require_once $root . '/src/Security/RemoteActionPolicy.php';

$metadata = HWS\BaseTools\PluginRuntime\PluginMetadata::class;
$header = source( 'hws-base-tools.php' );
expect_true( str_contains( $header, 'Version: ' . $metadata::VERSION ), 'plugin header and metadata versions match' );
expect_true( str_contains( $header, 'Requires at least: ' . $metadata::REQUIRES_WORDPRESS ), 'WordPress requirement is declared' );
expect_true( str_contains( $header, 'Requires PHP: ' . $metadata::REQUIRES_PHP ), 'PHP requirement is declared' );
expect_true( substr_count( source( 'initialization.php' ), "\n" ) < 30, 'legacy initialization entry stays thin' );
expect_true( str_contains( $header, "require_once \$hexa_plugin_core_root . '/bootstrap.php'" ), 'canonical entry registers the shared Core package runtime' );
expect_true( ! str_contains( $header, 'Hexa\\PluginCore\\' ), 'canonical entry does not load a Core class before package selection' );
expect_true(
    ! str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'ArticleImageModule' ),
    'automatic fixed-ratio article image generation and front-end rewriting stay disabled'
);

$registry = HWS\BaseTools\AdminDashboard\DashboardRegistry::instance();
$tabs = $registry->navigation_tabs();
$tab_ids = array_keys( $tabs );
expect_true( array_slice( $tab_ids, 0, 2 ) === [ 'overview', 'quick-start' ], 'Quick Start is the second dashboard tab' );
expect_true( $registry->normalize( 'getting-started-checklist' ) === 'quick-start', 'legacy Quick Start route remains compatible' );
expect_true( isset( $tabs['snippets'] ) && $tabs['snippets']->deprecated, 'Legacy Snippets remains visible and deprecated' );
expect_true( isset( $tabs['shortcodes'] ), 'HWS Shortcodes tab is registered through the dashboard registry' );
expect_true( isset( $tabs['search'] ), 'HWS Search tab is registered through the dashboard registry' );
expect_true( isset( $tabs['seo'] ), 'SEO & Rank Math tab holds the Rank Math schema switch' );
expect_true( str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'new RankMathSchemaSetting()' ), 'the Rank Math schema switch is registered with Core' );
expect_true( isset( $tabs['brand-templates'] ), 'HWS Brand Templates tab is registered through the dashboard registry' );
expect_true( isset( $tabs['page-layout-styling'] ), 'Page Layout Styling has a dedicated dashboard tab' );
expect_true( isset( $tabs['maintenance-mode'] ), 'full-site Maintenance Mode has a dedicated dashboard tab' );
expect_true( isset( $tabs['mail-authentication'] ), 'HWS Mail Authentication tab is registered through the dashboard registry' );
expect_true( isset( $tabs['review-center'] ), 'HWS Review Center tab is registered through the dashboard registry' );
expect_true( isset( $tabs['litespeed'] ), 'HWS LiteSpeed tab is registered through the dashboard registry' );
expect_true(
    $registry->implementation_files_for_ajax_action( 'hws_plugin_library_install_activate' ) === [ 'settings-dashboard-check-plugins.php' ]
    && $registry->implementation_files_for_ajax_action( 'hws_plugin_status_install_activate' ) === [ 'settings-dashboard-check-plugins.php' ]
    && $registry->implementation_files_for_ajax_action( 'hws_unrecommended_plugins_delete' ) === [ 'settings-dashboard-check-plugins.php' ],
    'plugin inventory AJAX actions load their controller module before dispatch'
);
expect_true(
    $registry->implementation_files_for_tab( 'quick-start' ) === []
    && $registry->implementation_files_for_ajax_action( 'hws_getting_started_checklist_run_item' ) === [ 'settings-dashboard-check-plugins.php', 'settings-dashboard-getting-started.php' ],
    'Quick Start is namespaced while its legacy AJAX route retains compatibility loading'
);
$groups = $registry->navigation_groups();
$grouped_tab_ids = [];
foreach ( $groups as $group ) {
    $grouped_tab_ids = array_merge( $grouped_tab_ids, $group['tabs'] ?? [] );
}
$sorted_grouped_tab_ids = $grouped_tab_ids;
$sorted_tab_ids = $tab_ids;
sort( $sorted_grouped_tab_ids );
sort( $sorted_tab_ids );
expect_true(
    count( $grouped_tab_ids ) === count( array_unique( $grouped_tab_ids ) )
    && $sorted_grouped_tab_ids === $sorted_tab_ids,
    'grouped sidebar assigns every HWS tab exactly once'
);
// Summary: Verify all nine original groups and the new independent AI section.
// Issue: The previous group-count assertion rejected the requested additional AI section.
// Solution: Keep the original count and Overview invariant after separating the one AI group.
$ai_groups = array_values( array_filter( $groups, static fn( array $group ): bool => 'AI' === $group['label'] ) );
expect_true( count( $groups ) - count( $ai_groups ) === 9 && ( $groups[0]['label'] ?? '' ) === 'Overview', 'HWS retains its nine original sidebar groups' );
expect_true( count( $ai_groups ) === 1 && $ai_groups[0]['tabs'] === [ 'ai' ], 'AI has one dedicated sidebar section' );
$operations_groups = array_values( array_filter( $groups, static fn( array $group ): bool => 'Site Health' === ( $group['label'] ?? '' ) ) );
expect_true(
    1 === count( $operations_groups ) && in_array( 'maintenance-mode', $operations_groups[0]['tabs'] ?? [], true ),
    'Maintenance Mode has one canonical location in the Site Health sidebar group'
);
$brand_groups = array_values( array_filter( $groups, static fn( array $group ): bool => 'Brand & People' === ( $group['label'] ?? '' ) ) );
$layout_groups = array_values( array_filter( $groups, static fn( array $group ): bool => 'Pages & Layout' === ( $group['label'] ?? '' ) ) );
expect_true(
    1 === count( $brand_groups ) && 1 === count( $layout_groups )
    && in_array( 'page-layout-styling', $layout_groups[0]['tabs'] ?? [], true )
    && in_array( 'brand-templates', $brand_groups[0]['tabs'] ?? [], true ),
    'Brand Templates sit under Brand & People and Page Layout Styling under Pages & Layout'
);
$layout_definitions = HWS\BaseTools\PageLayoutStyling\PageLayoutSettings::definitions();
expect_true(
    7 === count( $layout_definitions )
    && 'Minimalist' === ( $layout_definitions['minimalist']['label'] ?? '' )
    && isset( $layout_definitions['none'] ),
    'Page Layout Styling exposes six visual designs plus No Style with Minimalist first'
);
expect_true(
    'minimalist' === HWS\BaseTools\PageLayoutStyling\PageLayoutSettings::normalize( 'not-a-design' )
    && 'none' === HWS\BaseTools\PageLayoutStyling\PageLayoutSettings::normalize( 'none' ),
    'Page Layout Styling normalizes invalid values to Minimalist and accepts No Style'
);
$maintenance_templates = HWS\BaseTools\MaintenanceMode\MaintenanceSettings::templates();
$maintenance_admin_source = source( 'src/MaintenanceMode/MaintenanceModeAdmin.php' );
$maintenance_feature_source = source( 'src/MaintenanceMode/MaintenanceModeFeature.php' );
$maintenance_operations_source = source( 'src/MaintenanceMode/MaintenanceModeOperations.php' );
expect_true(
    5 === count( $maintenance_templates )
    && 'Focused' === ( $maintenance_templates['focused']['label'] ?? '' )
    && isset( $maintenance_templates['editorial'], $maintenance_templates['blueprint'], $maintenance_templates['aurora'], $maintenance_templates['minimal'] ),
    'Maintenance Mode provides five named full-page designs'
);
expect_true(
    str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'new MaintenanceModeFeature()' )
    && str_contains( $maintenance_feature_source, "add_action( 'template_redirect'" )
    && str_contains( $maintenance_feature_source, "status_header( 503 )" )
    && str_contains( $maintenance_feature_source, "header( 'Retry-After: 3600' )" )
    && str_contains( $maintenance_feature_source, "add_filter( 'rest_pre_dispatch'" )
    && str_contains( $maintenance_feature_source, "add_filter( 'rest_request_before_callbacks'" )
    && str_contains( $maintenance_feature_source, "add_filter( 'xmlrpc_enabled'" ),
    'Maintenance Mode boots through Core and protects public HTML, REST, and XML-RPC with a proper 503 response'
);
expect_true(
    str_contains( $maintenance_admin_source, 'srcdoc=' )
    && str_contains( $maintenance_admin_source, 'MaintenanceTemplateRenderer::document( $template )' )
    && str_contains( $maintenance_admin_source, 'View exact front-end code' )
    && str_contains( $maintenance_admin_source, 'Complete HTTP response document' )
    && str_contains( $maintenance_admin_source, 'CodeDisplay::render( $document' ),
    'Maintenance previews and backend code views use the exact front-end response document'
);
expect_true(
    str_contains( $maintenance_admin_source, "['prepare','Validate'],['state','Save state'],['permalinks','Permalinks'],['cache','Clear caches'],['verify','Verify']" )
    && str_contains( $maintenance_operations_source, "flush_rewrite_rules( true )" )
    && str_contains( $maintenance_operations_source, "do_action( 'litespeed_purge_all' )" )
    && str_contains( $maintenance_operations_source, "MaintenanceSettings::TRANSITION_OPTION" ),
    'Maintenance enable and disable flows run a persisted real-time validation, state, permalink, cache, and verification checklist'
);
expect_true(
    HWS\BaseTools\BrandAssets\HighlightColorResolver::uses_legacy_defaults( null, null )
    && HWS\BaseTools\BrandAssets\HighlightColorResolver::uses_legacy_defaults( '#facc15', '#111827' )
    && ! HWS\BaseTools\BrandAssets\HighlightColorResolver::uses_legacy_defaults( '#124578', '#fefefe' ),
    'highlight resolver distinguishes legacy yellow defaults from genuine custom colors'
);
expect_true(
    '#ffffff' === HWS\BaseTools\BrandAssets\HighlightColorResolver::contrast_text( '#923131' )
    && '#000000' === HWS\BaseTools\BrandAssets\HighlightColorResolver::contrast_text( '#f7df72' ),
    'highlight resolver selects readable white text for dark colors and black text for light colors'
);
$page_layout_admin_source = source( 'src/PageLayoutStyling/PageLayoutAdmin.php' );
$page_layout_feature_source = source( 'src/PageLayoutStyling/PageLayoutFeature.php' );
$page_layout_css = source( 'assets/frontend/page-layout-styling.css' );
expect_true(
    str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'new PageLayoutFeature()' )
    && str_contains( $page_layout_feature_source, "'builder' !== (string) get_post_meta" )
    && str_contains( $page_layout_feature_source, "'default' !== \$template" ),
    'Page Layout Styling boots through Core and excludes Elementor-built and custom-template pages'
);
expect_true(
    str_contains( $page_layout_admin_source, 'PageLayoutDiscovery::current()' )
    && str_contains( $page_layout_admin_source, 'Default Page Template structure &amp; CSS' )
    && str_contains( $page_layout_admin_source, '<details class="hws-pla-tech">' ),
    'Page Layout Styling shows discovered template code and collapsible technical details'
);
expect_true(
    str_contains( $page_layout_admin_source, 'Default Page Content Styling' )
    && str_contains( $page_layout_admin_source, 'Default Page content style' )
    && str_contains( $page_layout_admin_source, 'Build a Stronger Digital Presence' )
    && str_contains( $page_layout_admin_source, 'What this style includes' )
    && str_contains( $page_layout_admin_source, 'Good content should feel clear, useful, and easy to explore.' )
    && str_contains( $page_layout_admin_source, 'Explore the guide' )
    && ! str_contains( $page_layout_admin_source, '<span class="hws-pla-sheet"><em></em><b></b>' ),
    'Default Page content chooser uses a real, readable content example instead of abstract wireframe bars'
);
expect_true(
    str_contains( $page_layout_admin_source, 'Default Page Template structure &amp; CSS' )
    && str_contains( $page_layout_admin_source, 'CodeDisplay::render( $template_structure' )
    && str_contains( $page_layout_admin_source, 'CodeDisplay::render( $override_css' )
    && str_contains( $page_layout_admin_source, "echo apply_filters( 'the_content', get_the_content() );" )
    && str_contains( $page_layout_admin_source, 'Technical selectors and renderer details' ),
    'Default Page template structure and CSS are visible code views with working copy controls'
);
expect_true(
    str_contains( $page_layout_css, 'body.hws-page-layout-style-minimalist #content.site-main' )
    && str_contains( $page_layout_css, 'body.hws-page-layout-style-editorial #content.site-main' )
    && str_contains( $page_layout_css, 'body.hws-page-layout-style-modern-card #content.site-main' )
    && str_contains( $page_layout_css, 'body.hws-page-layout-style-bold-accent #content.site-main' )
    && str_contains( $page_layout_css, 'body.hws-page-layout-style-soft-canvas #content.site-main' )
    && str_contains( $page_layout_css, 'body.hws-page-layout-style-classic-serif #content.site-main' ),
    'all six Page designs have distinct scoped frontend CSS'
);
expect_true(
    str_contains( source( 'src/PageLayoutStyling/PageLayoutDiscovery.php' ), "'theme-post-content' === ( \$element['widgetType'] ?? '' )" )
    && str_contains( source( 'src/PageLayoutStyling/PageLayoutDiscovery.php' ), "echo\\s+apply_filters\\(\\s*'the_content'" )
    && str_contains( $page_layout_css, '.elementor-location-single .elementor-element.elementor-widget-theme-post-content' )
    && str_contains( $page_layout_feature_source, "wp_style_is( 'elementor-frontend', 'registered' )" ),
    'Page Layout Styling discovers and targets the active Elementor Theme Builder Post Content renderer'
);
expect_true(
    str_contains( source( 'src/BrandAssets/legacy-brand-functions.php' ), 'HighlightColorResolver::active_elementor_primary()' )
    && str_contains( source( 'src/BrandAssets/legacy-brand-functions.php' ), 'HighlightColorResolver::contrast_text( $background )' ),
    'legacy/default highlight output follows Elementor Primary with automatic contrast text'
);
$security_groups = array_values( array_filter( $groups, static fn( array $group ): bool => 'Security' === ( $group['label'] ?? '' ) ) );
expect_true(
    1 === count( $security_groups ) && ( $security_groups[0]['tabs'] ?? [] ) === [ 'form-protection', 'masked-login' ],
    'Form Protection and Masked Login share one Security sidebar group'
);
expect_true(
    $registry->implementation_files_for_tab( 'sitemaps' ) === [ 'settings-dashboard-site-profile.php', 'settings-dashboard-sitemaps.php' ],
    'Sitemaps tab loads its Site Profile dependency first'
);
expect_true(
    $registry->implementation_files_for_ajax_action( 'hws_sitemap_scan' ) === [ 'settings-dashboard-site-profile.php', 'settings-dashboard-sitemaps.php' ],
    'Sitemap AJAX actions load their Site Profile dependency first'
);
expect_true(
    $registry->implementation_files_for_tab( 'footer-text' ) === [ 'settings-dashboard-website-types.php', 'settings-dashboard-footer-text.php' ],
    'Footer Text loads its shared toggle dependency before rendering'
);
expect_true(
    $registry->implementation_files_for_tab( 'features' ) === [ 'settings-dashboard-website-types.php', 'settings-dashboard-features.php' ],
    'Features loads its shared toggle dependency before rendering'
);
expect_true(
    $registry->implementation_files_for_tab( 'search' ) === [ 'settings-dashboard-search.php' ]
    && $registry->implementation_files_for_ajax_action( 'hws_search_display_save' ) === [ 'settings-dashboard-search.php' ],
    'Search tab and its AJAX save action load the focused Search Display adapter'
);
expect_true(
    $registry->implementation_files_for_ajax_action( 'hws_search_behavior_save' ) === [ 'settings-dashboard-search.php' ]
    && $registry->implementation_files_for_ajax_action( 'hws_listing_search_style_save' ) === [ 'settings-dashboard-search.php' ],
    'Search Behavior AJAX saves load the focused Search tab adapter'
);
expect_true(
    $registry->implementation_files_for_tab( 'mail-authentication' ) === [ 'settings-dashboard-mail-authentication.php' ]
    && $registry->implementation_files_for_ajax_action( 'hws_mail_authentication_run_test' ) === [ 'settings-dashboard-mail-authentication.php' ],
    'Mail Authentication tab and AJAX action load the focused adapter'
);
expect_true(
    $registry->implementation_files_for_tab( 'overview' ) === [
        'settings-dashboard-site-profile.php',
        'settings-dashboard-check-plugins.php',
        'settings-dashboard-backups.php',
    ],
    'Overview does not load Cleanup or log-maintenance controllers'
);

$dashboard_assets_source = source( 'src/AdminDashboard/DashboardAssets.php' );
expect_true(
    str_contains( $dashboard_assets_source, "private const MEDIA_TABS = [ 'brand-assets', 'footer-text' ]" )
    && str_contains( $dashboard_assets_source, "private const EDITOR_TABS = [ 'footer-text' ]" )
    && str_contains( $dashboard_assets_source, "in_array( \$tab, self::MEDIA_TABS, true )" )
    && str_contains( $dashboard_assets_source, "in_array( \$tab, self::EDITOR_TABS, true )" ),
    'media and editor dependencies are scoped to tabs that use them'
);
expect_true(
    ! str_contains( source( 'src/AdminDashboard/legacy-dashboard.php' ), "strpos( \$hook, 'hws-core-tools' )" )
    && str_contains( $dashboard_assets_source, "event.stopImmediatePropagation()" ),
    'asset-heavy tabs use a full navigation without a duplicate global media enqueue'
);

$mail_auth_source = source( 'src/MailAuthentication/Smtp2goAuthenticationService.php' );
$mail_admin_source = source( 'src/MailAuthentication/MailAuthenticationAdmin.php' );
$getting_started_source = source( 'src/QuickStart/SiteConfigurationService.php' );
expect_true(
    str_contains( $mail_auth_source, "private const VALIDATION_URL = 'https://api.smtp2go.com/v3/api_keys/view'" )
    && str_contains( $mail_auth_source, 'private function settings_step' )
    && str_contains( $mail_auth_source, 'private function api_key_step' )
    && str_contains( $mail_auth_source, 'private function test_email_step' ),
    'SMTP2GO authentication service owns the ordered settings, API-key, and test-email stages'
);
expect_true(
    str_contains( $mail_admin_source, 'DynamicButton::render' )
    && str_contains( $mail_admin_source, 'CoreUi::collapsible' )
    && str_contains( $mail_admin_source, 'Smtp2goAuthenticationService() )->run' ),
    'Mail Authentication tab uses Hexa Core UI and the shared SMTP2GO service'
);
expect_true(
    str_contains( $getting_started_source, '( new Smtp2goAuthenticationService() )->run( $recipient )' )
    && str_contains( source( 'src/QuickStart/QuickStartProfileRegistry.php' ), "'test_smtp'" )
    && str_contains( source( 'src/QuickStart/QuickStartTaskRunner.php' ), "'test_smtp'" ),
    'Quick Start calls the same full SMTP2GO authentication service'
);

$dashboard_source = source( 'src/AdminDashboard/legacy-dashboard.php' );
$dashboard_css = source( 'assets/admin/dashboard.css' );
expect_true(
    str_contains( $dashboard_source, "'layout'          => 'sidebar'" )
    && str_contains( $dashboard_source, "'sidebar_collapsible' => true" )
    && str_contains( $dashboard_source, "'sidebar_persist'     => true" ),
    'HWS dashboard uses the Hexa Core grouped, collapsible, persistent sidebar shell'
);
expect_true( str_contains( $dashboard_source, "'sidebar_identity'=> hws_dashboard_sidebar_identity()" ), 'HWS sidebar displays plugin and Core version identity' );
expect_true(
    str_contains( $dashboard_source, "get_site_transient( \$plugin_config->cache_key( 'github_version' ) )" )
    && ! str_contains( $dashboard_source, 'new PluginUpdateStatus' )
    && ! str_contains( $dashboard_source, 'new CorePackageStatus' ),
    'HWS sidebar identity uses only local and cached version data'
);
expect_true(
    ! in_array( 'settings-dashboard-plugin-info.php', $registry->implementation_files_for_tab( 'overview' ), true )
    && in_array( 'settings-dashboard-plugin-info.php', $registry->implementation_files_for_tab( 'update-center' ), true )
    && str_contains( source( 'src/Security/legacy-update-center.php' ), 'hws_ct_display_plugin_info();' )
    && ! str_contains( $dashboard_source, 'hws_ct_display_plugin_info();' ),
    'Git updater panels load in Update Center without blocking the default Overview'
);
expect_true(
    str_contains( $dashboard_css, '#hws-base-tools .hpc-host-tabs-shell.is-bar > .hpc-host-tabs' )
    && str_contains( $dashboard_css, '#hws-base-tools .hpc-host-rail .hpc-host-tabs' )
    && str_contains( $dashboard_css, 'border-left-color: #4055df' )
    && str_contains( $dashboard_css, '#hws-base-tools .hpc-host-tabs-shell.is-sidebar.is-sidebar-collapsed' )
    && str_contains( $dashboard_css, 'grid-template-columns: 44px minmax(0, 1fr)' ),
    'HWS preserves the flat titled Core sidebar instead of overriding it with wrapping tab cards'
);
expect_true(
    str_contains( $dashboard_source, 'class="hws-going-live-grid"' )
    && str_contains( $dashboard_css, 'grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr))' ),
    'Overview checklist grid remains responsive without horizontal overflow'
);

$team_directory_source = source( 'src/TeamMembers/TeamMemberDirectory.php' );
$team_feature_source = source( 'src/TeamMembers/TeamTab.php' );
expect_true(
    str_contains( $team_directory_source, "public const SHORTCODE = 'hws_team_members'" )
    && str_contains( $team_directory_source, "public const POST_TYPE = 'team-member'" ),
    'HWS owns the Team Member directory shortcode and canonical post type contract'
);
expect_true(
    str_contains( $team_directory_source, "'portrait_grid'" )
    && str_contains( $team_directory_source, "'editorial_list'" )
    && str_contains( $team_directory_source, "'compact_directory'" ),
    'HWS Team Member directory exposes exactly the three requested template identifiers'
);
expect_true(
    str_contains( $team_feature_source, 'Shortcode builder' )
    && str_contains( $team_feature_source, 'set_enabled' )
    && str_contains( $team_feature_source, 'HTML structure' ),
    'HWS Team tab includes the switch, shortcode builder and HTML structure'
);
expect_true(
    str_contains( source( 'src/FeatureCatalog/ShortcodeCatalog.php' ), "'shortcode' => '[hws_team_members]'" ),
    'HWS Shortcodes catalog documents the owned Team Member shortcode'
);
expect_true(
    str_contains( source( 'src/FeatureCatalog/ShortcodeCatalog.php' ), "'shortcode' => '[hws_testimonial_quote]'" )
    && str_contains( source( 'shortcodes.php' ), 'TestimonialQuoteShortcode::register()' ),
    'HWS registers and documents the Testimonial Quote shortcode'
);
$shared_content_types = source( 'src/ContentTypes/SharedContentTypes.php' );
expect_true(
    str_contains( $shared_content_types, "public const ORGANIZATION = 'organization'" )
    && str_contains( $shared_content_types, "public const TESTIMONIAL = 'testimonial'" )
    && str_contains( $shared_content_types, "public const TEAM_MEMBER = 'team-member'" )
    && str_contains( $shared_content_types, "public const SERVICES = 'services'" )
    && str_contains( $shared_content_types, 'OrganizationContentType::register()' )
    && ! str_contains( $shared_content_types, "self::ORGANIZATION => 'smp_enable_cpt_organization'" )
    && ! str_contains( $shared_content_types, "KNOWLEDGE_BASE" ),
    'HWS registers Organization through the shared provider'
);
$discussion_policy = source( 'src/FrontendContent/DiscussionPolicy.php' );
expect_true(
    str_contains( $discussion_policy, "add_filter( 'wp_insert_post_data'" )
    && str_contains( $discussion_policy, "add_filter( 'comments_open'" )
    && str_contains( $discussion_policy, "add_filter( 'pings_open'" )
    && str_contains( $discussion_policy, 'PHP_INT_MAX' )
    && str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'new DiscussionPolicy()' ),
    'HWS discussion policy has final precedence over later content writers and frontend checks'
);
expect_true(
    str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'SharedContentTypes::registry()' )
    && str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'SharedAcfStructures::registry()' )
    && ! str_contains( source( 'src/LegacyCompatibility/legacy-runtime.php' ), 'register-post-type-' ),
    'shared post types and ACF structures register only through Hexa WP Core'
);
$primary_entity_source = source( 'src/SiteProfile/PrimaryEntityIntegration.php' );
expect_true(
    str_contains( $primary_entity_source, "'wordpress_user' => [ 'label' => 'WordPress Author', 'kind' => 'user'" )
    && ! str_contains( $primary_entity_source, "'verified_profile' =>" )
    && ! str_contains( $primary_entity_source, "'organization' => [ 'label'" ),
    'HWS owns only the optional WordPress author source, not Verified Profile or Organization records'
);
expect_true(
    str_contains( $primary_entity_source, "'personal_website' => 'person'" )
    && str_contains( $primary_entity_source, "'company_website' => 'organization'" )
    && str_contains( $primary_entity_source, "'news_outlet' => 'publication'" )
    && str_contains( $primary_entity_source, "'podcast_website' => 'publication'" )
    && str_contains( $primary_entity_source, "'allow_entity_type_selection' => false" )
    && str_contains( $primary_entity_source, "'allow_empty_site_type' => true" )
    && str_contains( $primary_entity_source, "'site_type_placeholder' => 'Select website type'" ),
    'HWS derives a read-only semantic type from website type, including Podcast Website'
);
$primary_entity_renderer = source( 'lib/hexa-wordpress-plugin-core/src/EntitySources/PrimaryEntityRenderer.php' );
$core_ui_source = source( 'lib/hexa-wordpress-plugin-core/src/WpAdminComponents/CoreUi.php' );
$entity_profile_renderer = source( 'lib/hexa-wordpress-plugin-core/src/EntitySources/EntityProfileCardRenderer.php' );
$entity_inventory_renderer = source( 'lib/hexa-wordpress-plugin-core/src/EntitySources/EntityFieldInventoryRenderer.php' );
expect_true(
    ! str_contains( $primary_entity_renderer, 'hpc-primary-save' )
    && str_contains( $primary_entity_renderer, "document.addEventListener('hexa-search-selected'" )
    && str_contains( $primary_entity_renderer, "save(root,'selection')" )
    && str_contains( $primary_entity_renderer, 'preview_html' ),
    'primary author selection saves automatically and loads its profile without a manual save button'
);
expect_true(
    str_contains( $primary_entity_renderer, 'No primary author assigned' )
    && str_contains( $primary_entity_renderer, 'site_type_placeholder' )
    && str_contains( $core_ui_source, '.hpc-smart-search-selected[hidden]{display:none!important}' ),
    'unconfigured website and primary-author states are intentional and do not show an empty selected strip'
);
expect_true(
    str_contains( $entity_profile_renderer, '<dl class="hpc-entity-socials">' )
    && str_contains( $entity_profile_renderer, 'esc_html( $url )' )
    && str_contains( $primary_entity_renderer, '.hpc-entity-socials>div' ),
    'primary author social links use Core rows with complete visible URLs'
);
expect_true(
    str_contains( $primary_entity_source, "'show_field_inventory' => false" )
    && str_contains( source( 'src/AdminDashboard/ContentTypesTab.php' ), 'EntityFieldInventoryRenderer' )
    && str_contains( $entity_inventory_renderer, 'All available WordPress and ACF fields' ),
    'primary author field inventory is rendered by Core in Custom Post Types instead of Website & Primary Entity'
);
$primary_author_image = source( 'src/BrandAssets/PrimaryAuthorImage.php' );
expect_true(
    str_contains( $primary_author_image, 'PrimaryEntityIntegration::manager()->resolve()' )
    && str_contains( $primary_author_image, "Field::get( 'profile_photo'" )
    && str_contains( $primary_author_image, 'get_avatar_url' )
    && str_contains( $primary_author_image, "'edit_url'" )
    && str_contains( $primary_author_image, "'view_url'" ),
    'favicon profile-image source resolves the canonical primary author and both profile destinations'
);
expect_true(
    str_contains( $dashboard_source, 'hws-primary-author-favicon-preview' )
    && str_contains( $dashboard_source, 'Use Primary Author Profile Image' )
    && str_contains( $dashboard_source, "CoreUi::external_link( \$primary_author['edit_url'], 'Open Backend Profile' )" )
    && str_contains( $dashboard_source, "CoreUi::external_link( \$primary_author['view_url'], 'Open Frontend Author Page' )" )
    && str_contains( $dashboard_source, "source: 'primary_user'" )
    && str_contains( $dashboard_source, "\$source === 'primary_user'" )
    && str_contains( $dashboard_source, 'hws_create_square_brand_asset_from_path' ),
    'favicon panel links to the primary author backend and frontend and applies the image through the existing PNG and ICO workflow'
);
$ui_cleanup_source = source( 'src/UiCleanup/legacy-ui-cleanup.php' );
expect_true(
    str_contains( $ui_cleanup_source, "'hide_woocommerce_customer_billing_info'" )
    && str_contains( $ui_cleanup_source, '#fieldset-billing, #fieldset-shipping' )
    && str_contains( $ui_cleanup_source, "[ 'Customer billing address', 'Customer shipping address' ]" )
    && str_contains( $ui_cleanup_source, "add_filter( 'woocommerce_customer_meta_fields'" )
    && str_contains( $ui_cleanup_source, "[ 'profile.php', 'user-edit.php' ]" ),
    'WooCommerce billing cleanup removes complete billing and shipping profile sections'
);
expect_true(
    str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), "hexa_plugin_core_register_integration_tests" )
    && file_exists( $root . '/src/Diagnostics/IntegrationTests.php' )
    && file_exists( $root . '/lib/hexa-wordpress-plugin-core/src/IntegrationTests/TestRunner.php' ),
    'HWS registers plugin-specific checks with the bundled Core integration-test framework'
);
expect_true(
    ! glob( $root . '/src/AcfFields/LegacySmp/register-post-type-*.php' )
    && ! glob( $root . '/smp-core/register-post-type-*.php' ),
    'redundant legacy post-type registrars are removed'
);
expect_true(
    str_contains( source( 'src/AdminDashboard/ContentTypesTab.php' ), 'ContentTypeRenderer' )
    && str_contains( source( 'src/AdminDashboard/ContentTypesTab.php' ), 'AcfFieldGroupRenderer' )
    && str_contains( source( 'src/AdminDashboard/ContentTypesTab.php' ), 'EntityFieldInventoryRenderer' )
    && str_contains( source( 'src/AcfFields/SharedAcfStructures.php' ), "'legacy_option'" ),
    'CPT and ACF controls use the generic Core UI while retaining legacy option state'
);
$search_settings = HWS\BaseTools\FrontendContent\SearchBoxFeature::sanitize_header(
    [
        'style'       => 'overlay',
        'accent'      => '#2f6df6',
        'placeholder' => ' Find stories ',
    ]
);
expect_true(
    $search_settings === [ 'style' => 'icon-reveal', 'accent' => '#2f6df6', 'placeholder' => 'Find stories' ]
    && 'field' === HWS\BaseTools\FrontendContent\SearchBoxFeature::sanitize_header( [ 'style' => 'pill' ] )['style'],
    'The header search box keeps its look, accent and placeholder; old popup and pill looks map to the in-place reveal and the field'
);
$search_behavior = HWS\BaseTools\FrontendContent\SearchQueryFeature::sanitize_settings(
    [
        'enabled'          => '1',
        'scope'            => 'shortcode',
        'term_logic'       => 'any',
        'word_matching'    => 'prefix',
        'post_types'       => [ 'post', 'book', 'private' ],
        'fields'           => [ 'title', 'slug' ],
        'taxonomies'       => [ 'category', 'private_taxonomy' ],
        'authors'          => '1',
        'custom_fields'    => '_sku, publication_name',
        'results_per_page' => '18',
        'orderby'          => 'newest',
    ],
    [ 'post' => 'Posts', 'page' => 'Pages', 'book' => 'Books' ],
    [ 'category' => 'Categories' ]
);
expect_true(
    $search_behavior['enabled']
    && $search_behavior['term_logic'] === 'any'
    && $search_behavior['word_matching'] === 'prefix'
    && $search_behavior['post_types'] === [ 'post', 'book' ]
    && $search_behavior['fields'] === [ 'title', 'slug' ]
    && $search_behavior['taxonomies'] === [ 'category' ]
    && $search_behavior['custom_fields'] === [ '_sku', 'publication_name' ]
    && 18 === $search_behavior['results_per_page'],
    'HWS Search Behavior delegates a bounded post-type, source, matching, and result contract to Hexa Core'
);
expect_true(
    str_contains( source( 'src/FrontendContent/SearchBoxFeature.php' ), "public const HEADER_SHORTCODE = 'hws_search_box'" )
    && str_contains( source( 'src/FrontendContent/SearchBoxFeature.php' ), 'SearchBox::header(' )
    && str_contains( source( 'src/FrontendContent/SearchBoxFeature.php' ), 'SearchBox::render(' )
    && str_contains( source( 'src/FrontendContent/SearchBoxFeature.php' ), 'SearchQueryFeature::marker_fields()' )
    && str_contains( source( 'src/FrontendContent/search-display-settings.php' ), 'SearchBox::header(' )
    && ! is_dir( $root . '/lib/hexa-wordpress-plugin-core/src/ListingSearch' )
    && ! is_dir( $root . '/lib/hexa-wordpress-plugin-core/src/DirectorySearch' )
    && ! is_dir( $root . '/lib/hexa-wordpress-plugin-core/src/SearchDisplay' )
    && str_contains( source( 'src/FeatureCatalog/ShortcodeCatalog.php' ), "'shortcode' => '[hws_search_box]'" ),
    'Both search shortcodes, the admin previews and the catalog use Hexa Core\'s one search; the old searches are gone'
);
expect_true(
    str_contains( source( 'src/FrontendContent/search-display-settings.php' ), 'data-hws-search-form>' )
    && str_contains( source( 'src/FrontendContent/search-display-settings.php' ), 'HWSSettingsAutosave.bind(form' )
    && ! str_contains( source( 'src/FrontendContent/search-display-settings.php' ), '<form data-hws-search-form>' ),
    'Search settings avoid invalid nested forms while Core previews render native search forms'
);
expect_true(
    str_contains( source( 'src/FrontendContent/search-query-settings.php' ), 'hws_search_behavior_save' )
    && ! str_contains( source( 'src/FrontendContent/search-query-settings.php' ), 'Five-Plugin Search Criteria Audit' )
    && str_contains( source( 'src/FrontendContent/search-query-settings.php' ), 'HWSSettingsAutosave.bind(root' )
    && str_contains( source( 'src/FrontendContent/search-query-settings.php' ), "post_types:checked('post_types')" )
    && str_contains( source( 'src/FrontendContent/SearchQueryFeature.php' ), 'new SearchQueryEngine(' )
    && ! str_contains( source( 'src/FrontendContent/SearchQueryFeature.php' ), 'JetEngine' )
    && str_contains( source( 'src/FrontendContent/search-query-settings.php' ), 'Search-template compatibility' )
    && str_contains( source( 'src/FrontendContent/search-display.php' ), 'register_query_engine' ),
    'Search Behavior has no audit panel, autosave, reusable Core query engine, and no JetEngine bridge'
);
expect_true(
    str_contains( source( 'src/AdminDashboard/SettingsAutosave.php' ), 'HexaWpCoreDynamicNotice' )
    && ! str_contains( source( 'src/FrontendContent/search-display-settings.php' ), 'data-hws-search-save' )
    && ! str_contains( source( 'src/FrontendContent/search-query-settings.php' ), 'data-hws-search-query-save' )
    && str_contains( source( 'src/FrontendContent/listing-search-settings.php' ), 'HWSSettingsAutosave.bind(root' ),
    'Every Search tab section saves on change through the shared autosave and Core notice'
);
$getting_started_source = source( 'src/QuickStart/QuickStartModule.php' );
expect_true(
    str_contains( $getting_started_source, "'show_search'          => true" )
    && str_contains( $getting_started_source, "'search_label'         => 'Search Quick Start'" ),
    'Quick Start enables the reusable Hexa Core checklist search'
);
$quick_start_profiles = source( 'src/QuickStart/QuickStartProfileRegistry.php' );
$required_plugin_task_offset = strpos( $quick_start_profiles, "'install_essential_plugins'" );
$favicon_task_offset         = strpos( $quick_start_profiles, "'regenerate_favicon_ico'" );
expect_true(
    false !== $required_plugin_task_offset
    && false !== $favicon_task_offset
    && $required_plugin_task_offset < $favicon_task_offset,
    'Quick Start installs missing required plugins before plugin-dependent setup actions'
);
expect_true(
    str_contains( source( 'src/QuickStart/PluginStackService.php' ), 'PluginProvisioner::install_wordpress_org_plugin' )
    && str_contains( source( 'src/QuickStart/PluginStackService.php' ), 'PluginProvisioner::install_github_plugin' )
    && ! str_contains( source( 'src/QuickStart/PluginStackService.php' ), 'Plugin_Upgrader' ),
    'Quick Start provisions required plugins through the shared Hexa WP Core path'
);
$feature_catalog_source = source( 'src/FeatureCatalog/legacy-features.php' );
expect_true(
    str_contains( $feature_catalog_source, 'CoreUi::collapsible(' )
    && str_contains( $feature_catalog_source, "'open'      => false" )
    && str_contains( $feature_catalog_source, 'CoreUi::render_assets();' ),
    'Every HWS feature renders through a default-collapsed Hexa Core component'
);
$core_ui_source = source( 'lib/hexa-wordpress-plugin-core/src/WpAdminComponents/CoreUi.php' );
$core_checklist_assets_source = source( 'lib/hexa-wordpress-plugin-core/src/GettingStartedChecklist/GettingStartedChecklistAssets.php' );
$core_checklist_renderer_source = source( 'lib/hexa-wordpress-plugin-core/src/GettingStartedChecklist/GettingStartedChecklistRenderer.php' );
expect_true(
    version_compare( trim( source( 'lib/hexa-wordpress-plugin-core/VERSION' ) ), '3.0.1', '>=' )
    && is_readable( $root . '/lib/hexa-wordpress-plugin-core/src/WordPressOperations/UpdateOperations.php' )
    && is_readable( $root . '/lib/hexa-wordpress-plugin-core/src/LiteSpeedCache/LiteSpeedCacheService.php' ),
    'HWS bundles the current refactored Hexa WordPress Plugin Core'
);
expect_true(
    str_contains( $core_checklist_renderer_source, 'data-gsc-filter-item' )
    && str_contains( $core_ui_source, 'new MutationObserver(function() { applyFilter(); })' )
    && str_contains( $core_ui_source, '[data-hpc-filter-hidden="1"]{display:none!important}' )
    && str_contains( $core_ui_source, '.hpc-section-title{min-width:0;overflow-wrap:anywhere;white-space:normal}' ),
    'Bundled Core checklist search visibly hides nested nonmatches, refreshes after template changes, and wraps narrow titles'
);
expect_true(
    str_contains( $core_checklist_renderer_source, "'success_label' => 'Template Loaded'" )
    && str_contains( $core_checklist_assets_source, "option.value === currentTemplateId()" )
    && str_contains( $core_checklist_assets_source, "' selected — click Load Template'" )
    && str_contains( $core_checklist_assets_source, "dynamicSuccess(loadTemplateButton, 'Template Loaded')" ),
    'Bundled Core template picker distinguishes selection from a completed load and visibly confirms the button action'
);
expect_true(
    str_contains( $core_checklist_assets_source, 'setButtonBlocked(stepButton, rowInputMessages(stepRow, false));' )
    && str_contains( $core_checklist_assets_source, 'setButtonBlocked(runAllButton, []);' )
    && str_contains( $core_checklist_assets_source, "if (!validateRowInputs(stepRow, true))" )
    && ! str_contains( $core_checklist_assets_source, 'rowAndChildrenInputMessages' ),
    'Bundled Core keeps Quick Start runnable so its first subtask can provision missing required plugins'
);
expect_true(
    str_contains( $core_ui_source, '.hpc-host-rail{align-self:start' )
    && str_contains( $core_ui_source, 'padding:7px;position:static}' )
    && ! str_contains( $core_ui_source, 'position:sticky;top:42px' ),
    'Bundled Core sidebar remains in normal document flow instead of sticking to the viewport'
);

$footer_editor_source = source( "src/FrontendContent/legacy-footer-text-settings.php" );
expect_true(
    ! str_contains( $footer_editor_source, "wp_editor(" )
    && str_contains( $footer_editor_source, "<textarea" )
    && str_contains( $footer_editor_source, "wp.editor.initialize(editorId" )
    && str_contains( $footer_editor_source, "hexa-core-host-tab-before-load" ),
    "Footer Text uses the supported dynamic editor lifecycle for AJAX tabs"
);

$secret_store = new HWS\BaseTools\Security\SecretStore( 'hws_master_secret_key' );
expect_true( $secret_store->set( 'a-long-test-secret-value' ), 'master secret can be stored' );
expect_true( get_option( 'hws_master_secret_key' ) !== 'a-long-test-secret-value', 'master secret is not stored as plaintext' );
expect_true( $secret_store->get() === 'a-long-test-secret-value', 'encrypted master secret round-trips' );
expect_true( ! HWS\BaseTools\Security\RemoteActionPolicy::legacy_get_routes_allowed(), 'legacy remote GET actions default to disabled' );
$external_publishing_source = source( 'src/ExternalPublishing/ExternalPublishingModule.php' );
expect_true(
    str_contains( $external_publishing_source, "'/external-publishing/users/(?P<id>\\d+)/profile'" )
    && str_contains( $external_publishing_source, 'current_user_can( \'edit_user\', $user_id )' )
    && str_contains( $external_publishing_source, "array_flip( [ 'native', 'meta', 'fields', 'avatar' ] )" )
    && str_contains( $external_publishing_source, 'UserProfileBridge::register()' ),
    'External Publishing forwards signed author profile reads and writes to Core with edit_user checks'
);
expect_true(
    str_contains( $external_publishing_source, "hash_hmac( 'sha256'" )
    && str_contains( $external_publishing_source, "get_header( 'x-hexa-timestamp' )" )
    && str_contains( $external_publishing_source, "get_header( 'x-hexa-nonce' )" )
    && str_contains( $external_publishing_source, "get_header( 'x-hexa-content-sha256' )" )
    && str_contains( $external_publishing_source, 'hash_equals' ),
    'External Publishing authenticates timestamped, nonce-protected, body-bound HMAC requests'
);
expect_true(
    str_contains( $external_publishing_source, 'new SecretStore( self::SECRET_OPTION )' )
    && str_contains( $external_publishing_source, 'provision_credentials' )
    && ! str_contains( $external_publishing_source, "'Authorization' => 'Basic" )
    && ! str_contains( $external_publishing_source, 'wp_application_password' ),
    'External Publishing stores a dedicated rotatable secret and does not reuse WordPress passwords'
);
expect_true(
    str_contains( $external_publishing_source, "'/external-publishing/wp/v2/(?P<resource>" )
    && str_contains( $external_publishing_source, "'/external-publishing/media/upload'" )
    && str_contains( $external_publishing_source, 'proxy_resource_kind' )
    && str_contains( $external_publishing_source, 'MAX_UPLOAD_BYTES' ),
    'External Publishing provides an allowlisted signed WordPress proxy and body-bound media upload route'
);
expect_true(
    str_contains( $external_publishing_source, 'register_external_meta' )
    && str_contains( $external_publishing_source, 'post_meta_definitions' )
    && str_contains( $external_publishing_source, 'attachment_meta_definitions' )
    && str_contains( $external_publishing_source, 'cleanup_rest_faq_rows' ),
    'External Publishing registers only owned article metadata and removes stale FAQ repeater rows'
);
expect_true(
    str_contains( $external_publishing_source, 'cleanup_rest_faq_rows( \\WP_Post $post, \\WP_REST_Request $request, bool $creating )' )
    && str_contains( $external_publishing_source, "'users' => 'list_users'" )
    && str_contains( $external_publishing_source, "'media' => 'upload_files'" )
    && str_contains( $external_publishing_source, '\'taxonomy\' => \'POST\' === $method ? \'manage_categories\' : \'edit_posts\'' ),
    'External Publishing follows the WordPress post-insert callback contract and capability-gates each proxy resource'
);
expect_true(
    str_contains( $external_publishing_source, 'if ( \'users\' === $kind )' )
    && str_contains( $external_publishing_source, 'private function proxy_users( \\WP_REST_Request $request )' )
    && str_contains( $external_publishing_source, 'array_filter( get_users( $query )' )
    && str_contains( $external_publishing_source, "'login' => (string) \$user->user_login" )
    && str_contains( $external_publishing_source, "'search_columns'] = [ 'user_login', 'user_nicename', 'user_email', 'display_name' ]" )
    && ! str_contains( $external_publishing_source, "proxy( 'GET', '/wp/v2/users'" ),
    'External Publishing resolves complete login identities through the bounded author directory without a nested core users request'
);
expect_true(
    str_contains( $external_publishing_source, "'/external-publishing/authors'" )
    && str_contains( $external_publishing_source, "'callback' => [ \$this, 'list_authors' ]" )
    && str_contains( $external_publishing_source, "'permission_callback' => [ \$this, 'can_list_authors' ]" )
    && str_contains( $external_publishing_source, 'public function can_list_authors( \\WP_REST_Request $request )' )
    && str_contains( $external_publishing_source, "current_user_can( 'list_users' )" ),
    'External Publishing exposes author discovery on a dedicated signed route that avoids protected core users paths'
);
expect_true(
    HWS\BaseTools\FeatureCatalog\FeatureValueResolver::text( static fn() => static fn() => '<b>Lazy feature details</b>' ) === '<b>Lazy feature details</b>',
    'nested lazy feature metadata resolves to text without Closure conversion'
);
expect_true(
    '' === HWS\BaseTools\FeatureCatalog\FeatureValueResolver::text( static fn() => new stdClass() ),
    'non-scalar feature metadata resolves safely to an empty string'
);
$website_types_source = file_get_contents( $root . '/src/SiteProfile/legacy-website-types.php' );
$site_profile_source = file_get_contents( $root . '/src/SiteProfile/legacy-site-profile.php' );
$legacy_snippets_source = file_get_contents( $root . '/src/FeatureCatalog/legacy-snippets.php' );
expect_true(
    str_contains( $website_types_source, "FeatureValueResolver::text( \$snippet['info'] ?? '' )" ),
    'Website Types resolves nested lazy snippet metadata before escaping it'
);
expect_true(
    str_contains( $site_profile_source, "get_option( HWS_SITE_TYPE_OPTION, '' )" )
    && str_contains( $site_profile_source, "'podcast_website'   => 'Podcast Website'" )
    && str_contains( $site_profile_source, "?? 'Not selected'" ),
    'new websites stay unclassified while Podcast Website and existing saved classifications remain valid'
);
expect_true(
    str_contains( $legacy_snippets_source, "FeatureValueResolver::text( \$snippet['info'] ?? '' )" ),
    'Legacy Snippets resolves nested lazy snippet metadata before escaping it'
);
expect_true(
    ! preg_match( "/'info'\s*=>\s*display_(?:acf|cpt)_structure\s*\(/", source( 'src/LegacyCompatibility/legacy-runtime.php' ) ),
    'ACF and CPT feature metadata stays deferred until dashboard helpers load'
);

$runtime_options = source( 'src/PluginRuntime/RuntimeOptions.php' );
expect_true( str_contains( $runtime_options, "'hws_update_urls_enabled'       => 'no'" ), 'public update URLs seed disabled' );
expect_true( str_contains( $runtime_options, "'hws_login_urls_enabled'        => 'no'" ), 'public login-control URLs seed disabled' );

$login_mask_source = source( 'src/Security/legacy-login-mask.php' );
$masked_login_dashboard_source = source( 'src/Security/legacy-masked-login.php' );
$masked_login_tab_source = source( 'settings-dashboard-masked-login.php' );
$login_logo_source = source( 'src/FrontendContent/legacy-login-logo.php' );
expect_true(
    ! str_contains( $login_mask_source, 'add_options_page' )
    && str_contains( $login_mask_source, 'register_legacy_redirect_page' )
    && str_contains( $login_mask_source, 'remove_submenu_page' )
    && str_contains( $login_mask_source, 'redirect_legacy_settings_page' )
    && str_contains( $login_mask_source, "'hws-login-masking'" ),
    'Masked Login has no visible standalone page and preserves a hidden redirect route into HWS'
);
expect_true(
    str_contains( $masked_login_tab_source, "require_once __DIR__ . '/snippet-login-mask.php';" )
    && str_contains( $masked_login_dashboard_source, 'hws-ml-settings-form' )
    && str_contains( $masked_login_dashboard_source, 'hws-ml-setting-slug' )
    && str_contains( $masked_login_dashboard_source, 'hws-ml-slug-preview' )
    && str_contains( $masked_login_dashboard_source, 'Login masking is active. Current login URL:' ),
    'Masked Login dashboard loads its implementation, embeds its configuration, and reports status clearly'
);
expect_true(
    str_contains( $masked_login_dashboard_source, 'CoreUi::collapsible' )
    && str_contains( $masked_login_dashboard_source, "'title' => 'Activity Log'" )
    && str_contains( $masked_login_dashboard_source, "'open' => false" )
    && ! str_contains( $masked_login_dashboard_source, '<h3>🔐 Masked Login</h3>' ),
    'Masked Login uses Core sections, keeps its log collapsed, and removes the legacy emoji hero'
);
expect_true(
    str_contains( $login_mask_source, 'self::prepare_enabled_login_branding();' )
    && strpos( $login_mask_source, 'self::prepare_enabled_login_branding();' ) < strpos( $login_mask_source, "require_once ABSPATH . 'wp-login.php';" )
    && str_contains( $login_mask_source, "get_option( 'enable_wp_admin_logo', false )" ),
    'masked login initializes enabled login branding before rendering WordPress login'
);
expect_true(
    str_contains( $login_logo_source, "has_action( 'login_enqueue_scripts', \$render_callback )" )
    && str_contains( $login_logo_source, "has_filter( 'login_headerurl', \$link_callback )" ),
    'custom login branding registers its hooks idempotently'
);
expect_true(
    str_contains( $login_mask_source, 'self::is_wp_toolkit_login_token_request( $o )' )
    && str_contains( $login_mask_source, "empty( \$options['compat_wptoolkit'] )" )
    && str_contains( $login_mask_source, "preg_match( '/\\A[a-f0-9]{64}\\z/i', \$token )" ),
    'masked login permits only a well-formed WP Toolkit token to reach its validator'
);

$force_handler = source( 'src/PluginPolicy/legacy-plugin-checks.php' );
$force_offset = strpos( $force_handler, 'function hws_ct_force_update_check' );
$force_source = false === $force_offset ? '' : substr( $force_handler, $force_offset, 700 );
expect_true( str_contains( $force_source, "AjaxGuard::require_access( 'update_plugins'," ), 'force update AJAX checks capability' );
expect_true( str_contains( $force_source, "\\hws_base_tools\\HWS_AJAX_NONCE, 'nonce'" ) && str_contains( $force_source, 'nonce_source: AjaxGuard::CORE_NONCE' ), 'force update AJAX verifies nonce' );

$generic_facade_source = source( 'src/LegacyCompatibility/legacy-generic-functions.php' );
$generic_cache_source  = source( 'src/LegacyCompatibility/GenericLibrary/CacheDiagnostics.php' );
$generic_litespeed_reader_source = source( 'src/LegacyCompatibility/GenericLibrary/LiteSpeedConfigurationReader.php' );
expect_true(
    ! str_contains( $generic_facade_source . $generic_cache_source, 'eval(' )
    && 6 === substr_count( $generic_facade_source, "require_once __DIR__ . '/GenericLibrary/" )
    && ! str_contains( $generic_facade_source, 'function ' ),
    'generic utilities use a thin, explicit compatibility facade with no eval-based aliasing'
);
expect_true(
    str_contains( $generic_cache_source, "str_starts_with( \$host, '/' )" )
    && str_contains( $generic_cache_source, "str_starts_with( \$host, 'unix://' )" )
    && str_contains( $generic_cache_source, '$port           = $is_unix_socket ? 0' ),
    'Redis status checks preserve port zero for Unix socket connections'
);
expect_true(
    str_contains( $generic_litespeed_reader_source, '\\LiteSpeed\\Conf::cls()' )
    && ! str_contains( $generic_cache_source . $generic_litespeed_reader_source, 'litespeed.conf.' ),
    'legacy cache diagnostics read effective values through the official LiteSpeed configuration API'
);
expect_true( ! file_exists( $root . '/register-acf-functionality.php' ), 'unsafe dead short-tag ACF file is removed' );
expect_true( ! file_exists( $root . '/src/AcfFields/LegacySmpUserFields.php' ), 'superseded User - Admin ACF registration is removed' );
expect_true( ! str_contains( source( 'src/AcfFields/AcfModule.php' ), 'hws_enable_legacy_smp_user_fields' ), 'deprecated user-field compatibility option cannot reactivate an old group' );

$profile_fields = source( 'src/AcfFields/user-profile-2025.php' );
$profile_migration = source( 'src/AcfFields/UserProfile2025Migration.php' );
$profile_gallery_details = source( 'src/AcfFields/UserProfileGalleryDetails.php' );
$brand_functions = source( 'src/BrandAssets/legacy-brand-functions.php' );
expect_true( str_contains( $profile_fields, "'title' => 'User Profile Fields (2025)'" ), 'canonical 2025 user profile group has an explicit title' );
expect_true( str_contains( $profile_fields, "'name' => 'wellfound'" ), 'canonical profile URLs retain Wellfound separately from The Org' );
expect_true(
    str_contains( $profile_fields, "'key' => 'field_hws_user_profile_2025_wikidata'" )
    && str_contains( $profile_fields, "'name' => 'wikidata'" )
    && str_contains( $profile_fields, "'type' => 'url'" ),
    'canonical profile URLs include a dedicated Wikidata URL field'
);
expect_true(
    1 === preg_match(
        "/'key' => 'field_684348705db23'.*?'label' => 'Threads URL'.*?'name' => 'threads'.*?'type' => 'url'.*?'placeholder' => 'https:\\/\\/www\\.threads\\.net\\/@username'/s",
        $profile_fields
    ),
    'canonical 2025 profile URLs include the existing Threads field as a validated URL'
);
expect_true( str_contains( $profile_fields, "'name'              => 'what_best_describe_you'" ), 'canonical 2025 fields retain publication profile classification' );
expect_true( str_contains( $profile_fields, "'name'              => 'team_member'" ), 'canonical 2025 fields retain the team-member compatibility flag' );
expect_true( str_contains( $profile_migration, "'wellfound'  => [ 'well_found_url', 'wellfound_url' ]" ), 'legacy Wellfound values map to the canonical Wellfound field' );
expect_true( str_contains( $profile_migration, "'wikidata'   => [ 'wikidata_url', 'profiles_wikidata' ]" ), 'legacy Wikidata values map to the canonical Wikidata field' );
expect_true( str_contains( $profile_migration, "'threads'    => [ 'threads_url' ]" ), 'legacy Threads values map to the canonical Threads URL field' );
expect_true( str_contains( $profile_migration, "'group_590d64c31db0a'" ), 'deprecated Profile group is covered by canonical migration' );
expect_true( str_contains( $profile_migration, "'group_6419bc02b6e93'" ), 'deprecated Author group is covered by canonical migration' );
expect_true( str_contains( $profile_migration, "'group_65a8b18d98147'" ), 'superseded User - Admin group is covered by canonical migration' );
expect_true( str_contains( $profile_migration, 'FieldGroups::remove' ), 'deprecated local user-profile groups are suppressed after canonical activation' );
expect_true( ! str_contains( $profile_fields, "'key' => 'group_590d64c31db0a'" ), 'deprecated Profile field definition is removed from HWS' );
expect_true( ! file_exists( $root . '/src/AcfFields/legacy-migrations.php' ), 'unsafe legacy profile migration UI is removed' );
expect_true( ! file_exists( $root . '/delete-snippet-acf-migration-structures.php' ), 'legacy profile migration loader is removed' );
expect_true(
    str_contains( $profile_gallery_details, "FIELD_KEY = 'field_hws_user_profile_2025_photos'" )
    && str_contains( $profile_gallery_details, 'AcfGalleryDetailsModule' )
    && str_contains( $profile_gallery_details, "'preview_pixels'     => 112" )
    && str_contains( $profile_gallery_details, "'allow_remove'       => true" )
    && str_contains( $profile_gallery_details, "'live_refresh'       => true" )
    && ! str_contains( $profile_gallery_details, 'add_action(' )
    && ! str_contains( $profile_gallery_details, 'update_field(' )
    && str_contains( source( 'src/PluginRuntime/CoreIntegration.php' ), 'UserProfileGalleryDetails::module()' ),
    'HWS configures its Photos field through the generic live Core ACF gallery module'
);
expect_true(
    str_contains( $profile_fields, '[hws_profile_photos]' )
    && str_contains( $brand_functions, "add_shortcode( 'hws_profile_photos'" )
    && str_contains( $brand_functions, "case 'photos':" )
    && str_contains( $brand_functions, "Field::get( 'field_hws_user_profile_2025_photos', \$user_key, false )" )
    && str_contains( $brand_functions, 'function hws_render_founder_photos_shortcode' )
    && str_contains( $brand_functions, 'function hws_profile_photos_shortcode' )
    && str_contains( $brand_functions, "'hws-founder-gallery'" ),
    'dedicated profile photos shortcode renders the canonical HWS user-profile gallery without founder-tag collisions'
);

$plugin_policy_source = source( 'src/PluginPolicy/legacy-plugin-checks.php' );
expect_true(
    str_contains( $plugin_policy_source, "'jet-engine/jet-engine.php'" )
    && str_contains( $plugin_policy_source, "'name'   => 'JetEngine'" ),
    'JetEngine is explicitly listed as a red-flag plugin'
);

$root_implementation_files = [];
foreach ( glob( $root . '/*.php' ) ?: [] as $root_php_file ) {
    $filename = basename( $root_php_file );
    if ( in_array( $filename, [ 'hws-base-tools.php', 'initialization.php' ], true ) ) {
        continue;
    }

    $contents = (string) file_get_contents( $root_php_file );
    if ( substr_count( $contents, "\n" ) >= 8 || ! str_contains( $contents, '/src/' ) ) {
        $root_implementation_files[] = $filename;
    }
}
expect_true( [] === $root_implementation_files, 'root PHP compatibility files stay thin and delegate to src' );

$flat_smp_files = [];
foreach ( glob( $root . '/smp-core/*.php' ) ?: [] as $smp_php_file ) {
    $contents = (string) file_get_contents( $smp_php_file );
    $delegates_to_src = str_contains( $contents, '/src/AcfFields/LegacySmp/' )
        || str_contains( $contents, 'register_user_custom_fields_2025' );
    if ( substr_count( $contents, "\n" ) >= 8 || ! $delegates_to_src ) {
        $flat_smp_files[] = basename( $smp_php_file );
    }
}
expect_true( [] === $flat_smp_files, 'legacy SMP file paths are thin ACF-domain compatibility shims' );

$unnamespaced_source_files = [];
$source_iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS )
);
foreach ( $source_iterator as $source_file ) {
    if ( ! $source_file->isFile() || 'php' !== strtolower( $source_file->getExtension() ) ) {
        continue;
    }

    $relative = substr( $source_file->getPathname(), strlen( $root ) + 1 );
    // Global read-API files (hws_site_identity(), hws_publication_founders(), hws_team_members()) are global by design.
    if ( 'src/LegacyCompatibility/legacy-helper.php' === $relative || str_ends_with( $relative, '-functions.php' ) ) {
        continue;
    }

    $contents = (string) file_get_contents( $source_file->getPathname() );
    if ( ! preg_match( '/\bnamespace\s+[A-Za-z_\\\\][A-Za-z0-9_\\\\]*\s*;/', $contents ) ) {
        $unnamespaced_source_files[] = $relative;
    }
}
expect_true( [] === $unnamespaced_source_files, 'all src PHP files except the intentional global fallback declare a namespace' );
expect_true(
    source( 'HEXA_PLUGIN_CORE_LIBRARY.md' ) === source( 'lib/hexa-wordpress-plugin-core/HEXA_PLUGIN_CORE_LIBRARY.md' ),
    'host Core library guide matches the vendored Core guide'
);
expect_true( is_readable( $root . '/docs/architecture.md' ), 'architecture contract is present' );
expect_true(
    str_contains( source( 'src/LegacyCompatibility/legacy-runtime.php' ), 'PublicDraftPreviewFeature::definition()' )
        && str_contains( source( 'src/FrontendContent/legacy-base-features.php' ), "function enable_public_draft_preview(): void {\n    PublicDraftPreviewFeature::activate();" )
        && str_contains( source( 'src/Editorial/PublicDraftPreviewFeature.php' ), "add_filter( 'posts_results', [ self::class, 'filter_posts_results' ], 10, 2 );" )
        && ! str_contains( source( 'src/Editorial/PublicDraftPreviewFeature.php' ), 'Hexa\\PluginCore\\DraftPreview' ),
    'public draft links are a default-off Base Tools feature, not a Core module'
);
expect_true(
    str_contains( source( 'src/LegacyCompatibility/legacy-runtime.php' ), 'BackupPluginBlocker::definition()' )
        && str_contains( source( 'src/FrontendContent/legacy-base-features.php' ), "function enable_backup_plugin_blocker(): void {\n    BackupPluginBlocker::activate();" )
        && str_contains( source( 'src/Maintenance/BackupPluginBlocker.php' ), "add_filter( 'upgrader_source_selection', [ self::class, 'block_install' ], 1, 4 );" ),
    'backup plugin blocker is a default-off Base Tools feature'
);
expect_true(
    ! str_contains( source( 'src/Maintenance/legacy-log-cleaner.php' ), "dirname( __FILE__ ) . '/hws-base-tools.php'" ),
    'relocated log cleaner uses the canonical plugin root'
);
expect_true(
    str_contains( source( 'src/AdminDashboard/LegacyEventBridge.php' ), 'namespace HWS\\BaseTools\\AdminDashboard;' ),
    'dashboard bridge uses the canonical AdminDashboard namespace'
);

/** The synthetic site of the AI checks has one plugin. */
function get_plugins(): array {
    return [ 'gravityforms/gravityforms.php' => [ 'Name' => 'Gravity Forms' ] ];
}

require_once $root . '/tests/AiPolicyTest.php';
\HWS\BaseTools\Tests\AiPolicyTest::run( $root );

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
);

foreach ( $iterator as $file ) {
    if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) || str_contains( $file->getPathname(), '/.git/' ) ) {
        continue;
    }

    $command = escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $file->getPathname() ) . ' 2>&1';
    exec( $command, $output, $exit_code );
    expect_true( 0 === $exit_code, 'PHP lint: ' . substr( $file->getPathname(), strlen( $root ) + 1 ) );
    $output = [];
}

// These checks need WordPress's own files, which are there when the plugin sits in a site. They change nothing on that site.
$wordpress = dirname( $root, 3 );
if ( is_file( $wordpress . '/wp-includes/version.php' ) ) {
    $account_output = [];
    $account_exit = 0;
    exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $root . '/tests/ai-accounts.php' ) . ' ' . escapeshellarg( $wordpress ) . ' 2>&1', $account_output, $account_exit );
    echo implode( "\n", $account_output ) . "\n";
    expect_true( 0 === $account_exit, 'AI accounts and app keys through WordPress code' );
} else {
    echo "SKIP AI accounts and app keys: run tests/ai-accounts.php with a WordPress folder.\n";
}

$scroll_output = [];
$scroll_exit = 0;
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $root . '/tests/scroll-to-top-unit.php' ) . ' 2>&1', $scroll_output, $scroll_exit );
echo implode( "\n", $scroll_output ) . "\n";
expect_true( 0 === $scroll_exit, 'Scroll to top defaults and shortcode runtime' );

echo "\n{$passes} checks passed; " . count( $failures ) . " failed.\n";

if ( $failures ) {
    exit( 1 );
}
