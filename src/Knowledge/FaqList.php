<?php
/** Render only the FAQ answers requested by the page author. */
namespace HWS\BaseTools\Knowledge;

use Hexa\PluginCore\FaqSets\FaqSetManager;
use HWS\BaseTools\ContentTypes\Faq\FaqFields;

/** The visible questions and FAQPage markup use the same ordered, sanitized rows. */
final class FaqList {
    /** Select a category by slug or all published FAQs for the existing FAQs page. */
    public static function render( $attributes = [] ): string {
        if ( ! KnowledgeSettings::on( 'faq_public' ) || ! is_post_type_viewable( 'faq' ) ) {
            return '';
        }
        $atts = shortcode_atts( [ 'category' => '' ], (array) $attributes, 'hws_faq_list' );
        $args = [
            'post_type' => 'faq', 'post_status' => 'publish', 'has_password' => false,
            'posts_per_page' => -1, 'suppress_filters' => false,
        ];
        if ( '' !== $atts['category'] ) {
            $slug = sanitize_title( $atts['category'] );
            if ( '' === $slug ) {
                return '';
            }
            $args['tax_query'] = [ [ 'taxonomy' => 'faq_category', 'field' => 'slug', 'terms' => [ $slug ] ] ];
        }
        $rows = [];
        foreach ( get_posts( $args ) as $post ) {
            $rows[] = [ 'question' => $post->post_title, 'answer' => $post->post_content, 'order' => FaqFields::order( $post ) ];
        }
        usort( $rows, static fn( $a, $b ) => $a['order'] <=> $b['order'] );
        $manager = new FaqSetManager();
        $html = $manager->renderItems( $rows, [ 'wrapper_class' => 'hws-faq-directory' ] );
        if ( '' !== $html && KnowledgeSettings::on( 'faq_schema' ) && ! is_admin() && ! is_feed() ) {
            $html .= $manager->renderSchemaScript( $rows );
        }
        return $html;
    }
}
