<?php
/** Knowledge Base definition and compatibility with the original publication settings. */
namespace HWS\BaseTools\ContentTypes\KnowledgeBase;

use HWS\BaseTools\Knowledge\KnowledgeSettings;

/** Retain the original addresses and public state without rewriting any article. */
final class KnowledgeBaseContentType {
    public const KEY = 'knowledge-base';

    /** Adopt only the active legacy provider's settings and never overwrite a Base Tools selection. */
    public static function inherit(): void {
        $settings = (array) get_option( 'hws_content_type_settings', [] );
        if ( isset( $settings[ self::KEY ] ) ) {
            return;
        }
        $legacy = get_option( 'smpi_content_type_settings', [] )[ self::KEY ] ?? null;
        if ( ! is_array( $legacy ) || ! class_exists( \smp_publication_integration\Content\PublicationContentTypes::class ) ) {
            return;
        }
        // Summary: Keep existing enabled archives public across either upgrade order.
        // Issue: New defaults would hide active articles or expose an intentionally disabled archive.
        // Solution: Copy only the saved type row and its deliberate public state once, leaving old data intact.
        // Test: knowledge-ownership.php
        $settings[ self::KEY ] = $legacy;
        if ( ! empty( $legacy['enabled'] ) && ! array_key_exists( 'public', KnowledgeSettings::all() ) ) {
            update_option( KnowledgeSettings::OPTION, [ 'public' => true ] + KnowledgeSettings::all(), false );
        }
        update_option( 'hws_content_type_settings', $settings, false );
    }

    /** Define an editor-only type until visitors are explicitly allowed to see it. */
    public static function definition(): array {
        $public = KnowledgeSettings::on( 'public' );
        return [
            'id' => self::KEY, 'owner' => 'HWS Base Tools', 'enabled_default' => false,
            'description' => 'Reference articles with optional public archives and category links.',
            'post_type' => [
                'key' => self::KEY, 'singular' => 'Knowledge Base Article', 'plural' => 'Knowledge Base',
                'rewrite_slug' => self::KEY,
                'args' => [
                    'public' => $public, 'publicly_queryable' => $public, 'show_ui' => true,
                    'show_in_menu' => true, 'show_in_nav_menus' => $public, 'show_in_admin_bar' => true,
                    'show_in_rest' => $public, 'menu_position' => 24, 'menu_icon' => 'dashicons-welcome-learn-more',
                    'capability_type' => 'post', 'hierarchical' => false, 'supports' => KnowledgeBaseFields::supports(),
                    'taxonomies' => $public ? [ 'category', 'post_tag' ] : [],
                    'has_archive' => $public, 'rewrite' => $public ? [ 'with_front' => false ] : false,
                    'query_var' => $public, 'delete_with_user' => false,
                ],
            ],
            'taxonomies' => [ [
                'key' => 'knowledge_category', 'singular' => 'Knowledge category', 'plural' => 'Knowledge categories',
                'enabled_default' => true,
                'args' => [ 'hierarchical' => true, 'show_ui' => true, 'show_in_rest' => $public, 'public' => false, 'rewrite' => false ],
            ] ],
            'field_groups' => [ [
                'id' => 'knowledge-base-fields', 'label' => 'Knowledge Base fields',
                'group_key' => 'group_hws_knowledge_base', 'definition' => [ KnowledgeBaseFields::class, 'group' ],
                'fields' => [ 'Article summary' ],
            ] ],
        ];
    }
}
