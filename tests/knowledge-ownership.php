<?php
/** CLI rolling-upgrade test. Pipe the pre-upgrade provider's PHP from Git when testing a mixed pair. */
use Hexa\PluginCore\ContentTypes\{ContentTypeRegistry,ContentTypeRegistrar};
use HWS\BaseTools\ContentTypes\KnowledgeBase\KnowledgeBaseContentType;
use smp_publication_integration\Content\PublicationContentTypes;

if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) {
    exit;
}
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
$mode = $argv[1] ?? 'both-new';
$enabled = 'off' !== ( $argv[2] ?? '' );
$slug = $argv[3] ?? 'knowledge-base';
$options = [ 'smpi_content_type_settings' => [ 'knowledge-base' => [
    'enabled' => (int) $enabled, 'rewrite_slug' => $slug, 'singular' => 'Guide', 'plural' => 'Guides',
] ] ];
$registered = $hooks = $counts = [];

/** Read the isolated site's saved options. */
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
/** Record migration writes only in this test process. */
function update_option( $name, $value, $autoload = false ) { $GLOBALS['options'][ $name ] = $value; return true; }
/** Capture hooks in their actual WordPress priority order. */
function add_action( $tag, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $tag ][ $priority ][] = $callback; }
/** Keep the registry's taxonomy checks isolated. */
function taxonomy_exists( $type ) { return true; }
/** Query the current registration. */
function post_type_exists( $type ) { return isset( $GLOBALS['registered'][ $type ] ); }
/** Count every attempted registration, including overwrites. */
function register_post_type( $type, $args ) {
    $GLOBALS['counts'][ $type ] = 1 + ( $GLOBALS['counts'][ $type ] ?? 0 );
    $GLOBALS['registered'][ $type ] = $args;
}
/** A test failure must stop a release even with PHP assertions disabled. */
function verify_knowledge( $condition, $message ) {
    if ( ! $condition ) { throw new RuntimeException( $message ); }
}

$core = ABSPATH . 'lib/hexa-wordpress-plugin-core';
require $core . '/bootstrap.php';
hexa_plugin_core_register_package( 'ownership-test', $core );
HexaPluginCorePackageRegistry::resolve();
require ABSPATH . 'src/PluginRuntime/Autoloader.php';
HWS\BaseTools\PluginRuntime\Autoloader::register( ABSPATH . 'src' );
$hooks = [];
if ( 'old-smp' === $mode ) {
    // PHP installations can disable stream includes. Read the previous release's test fixture instead.
    require $argv[4];
} else {
    require dirname( ABSPATH ) . '/smp-publication-integration/src/Content/PublicationContentTypes.php';
}
$publication = PublicationContentTypes::content_types();
$base = new ContentTypeRegistry( [ 'option_name' => 'hws_content_type_settings' ] );
if ( 'old-base' === $mode ) {
    $previous = stream_get_contents( STDIN );
    verify_knowledge( str_contains( $previous, 'class SharedContentTypes' ) && ! str_contains( $previous, 'knowledge-base' ), 'Unexpected old Base Tools owner' );
} else {
    KnowledgeBaseContentType::inherit();
    $base->claim( KnowledgeBaseContentType::definition() );
}
add_action( 'init', [ new ContentTypeRegistrar( $base ), 'register_post_types' ], 0 );
add_action( 'init', [ new ContentTypeRegistrar( $publication ), 'register_post_types' ], 6 );
ksort( $hooks['init'] );
foreach ( $hooks['init'] as $callbacks ) {
    foreach ( $callbacks as $callback ) { $callback(); }
}
$count = $counts['knowledge-base'] ?? 0;
verify_knowledge( $count === (int) $enabled, 'Incorrect registration count' );
verify_knowledge( $publication->definition( 'resources' ) !== null, 'Resources lost' );
if ( $enabled ) {
    $args = $registered['knowledge-base'];
    verify_knowledge( $args['public'] && $args['has_archive'] && $args['rewrite']['slug'] === $slug, 'Archive or slug changed' );
    verify_knowledge( $args['labels']['name'] === 'Guides' && in_array( 'custom-fields', $args['supports'], true ), 'Labels or custom fields changed' );
}
printf( "PASS %s enabled=%d registrations=%d slug=%s resources=retained\n", $mode, $enabled, $count, $slug );
