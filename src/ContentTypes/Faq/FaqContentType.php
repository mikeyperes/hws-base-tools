<?php
/** Central FAQ editor definition. */
namespace HWS\BaseTools\ContentTypes\Faq;

use HWS\BaseTools\Knowledge\KnowledgeSettings;

/** Keep FAQ answers private to the editor until their display is enabled. */
final class FaqContentType {
    public const KEY = 'faq';

    /** Avoid competing with the existing FAQs page for its address. */
    public static function definition(): array {
        $public = KnowledgeSettings::on( 'faq_public' );
        return [
            'id' => self::KEY, 'owner' => 'HWS Base Tools', 'enabled_default' => false,
            'description' => 'Use the title for the question and editor for the answer. Assign a category and display order.',
            'post_type' => [
                'key' => self::KEY, 'singular' => 'FAQ', 'plural' => 'FAQs', 'rewrite_slug' => 'faqs',
                'args' => [
                    'public' => $public, 'publicly_queryable' => $public, 'show_ui' => true, 'show_in_menu' => true,
                    'show_in_rest' => $public, 'query_var' => $public, 'rewrite' => $public ? [ 'with_front' => false ] : false, 'has_archive' => false,
                    'supports' => [ 'title', 'editor', 'revisions' ], 'menu_icon' => 'dashicons-editor-help',
                ],
            ],
            'taxonomies' => [ [
                'key' => 'faq_category', 'singular' => 'FAQ category', 'plural' => 'FAQ categories',
                'enabled_default' => true,
                'args' => [ 'hierarchical' => true, 'public' => false, 'show_ui' => true, 'show_in_rest' => $public, 'rewrite' => false ],
            ] ],
            'field_groups' => [ [
                'id' => 'faq-fields', 'label' => 'FAQ fields', 'group_key' => 'group_hws_faq',
                'definition' => [ FaqFields::class, 'group' ], 'fields' => [ 'Display order' ],
            ] ],
        ];
    }
}
