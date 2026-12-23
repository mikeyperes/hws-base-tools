<?php
/** Run the page catalog with old and new settings without loading or writing a site's database. */
use HWS\BaseTools\Pages\PageTypes;

if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) {
    exit;
}
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
require ABSPATH . 'src/Pages/PageTypes.php';

/** Supply isolated fixtures for these two read-only settings. */
function get_option( string $key, $default = false ) {
    return $GLOBALS['catalog_options'][ $key ] ?? $default;
}

foreach ( [ [ null, 0 ], [ 0, 0 ], [ 0, 42 ], [ 1, 42 ], [ 1, 0 ] ] as [ $enabled, $assigned ] ) {
    $catalog_options = [ 'hws_site_page_assignment_knowledge_base' => $assigned ];
    if ( null !== $enabled ) {
        $catalog_options['hws_content_type_settings'] = [ 'knowledge-base' => [ 'enabled' => $enabled ] ];
    }
    $before = $catalog_options;
    $definition = PageTypes::definitions()['knowledge_base'];
    $is_page = ! $enabled || $assigned > 0;
    $expected = [
        'title' => 'Knowledge Base', 'slug' => 'knowledge-base',
        'slugs' => $is_page ? [ 'blog', 'resources' ] : [],
        'kind' => $is_page ? 'page' : 'layout',
        'content_source' => $is_page ? 'WordPress posts' : 'HWS Base Tools knowledge-base archive',
        'optional' => true, 'enabled_by_default' => false, 'design' => 'custom',
        'parent' => '', 'conditions' => [ 'person' ],
    ];
    foreach ( $expected as $key => $value ) {
        if ( $definition[ $key ] !== $value ) {
            throw new RuntimeException( 'Unexpected Knowledge Base catalog field ' . $key );
        }
    }
    if ( isset( PageTypes::pages()['knowledge_base'] ) !== $is_page || $catalog_options !== $before ) {
        throw new RuntimeException( 'Page adapter or saved assignment changed.' );
    }
    printf( "PASS switch=%s assignment=%d kind=%s aliases=%s\n", $enabled ?? 'unset', $assigned, $definition['kind'], implode( ',', $definition['slugs'] ) );
}
