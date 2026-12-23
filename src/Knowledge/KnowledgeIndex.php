<?php
/** Opt-in category index for archives and pages using the index shortcode. */
namespace HWS\BaseTools\Knowledge;

/** Keep the site's normal archive template intact until an editor requests this layout. */
final class KnowledgeIndex {
    /** Use the theme header and footer only on the first normal archive request. */
    public static function archive(): void {
        if ( ! is_post_type_archive( 'knowledge-base' ) || is_feed() || is_paged() || is_search() || is_embed() || is_404() ) {
            return;
        }
        get_header();
        echo '<main class="hws-knowledge-index"><h1>' . esc_html( post_type_archive_title( '', false ) ) . '</h1>';
        echo self::render();
        echo '</main>';
        get_footer();
        exit;
    }

    /** Group published, unprotected documents in batches, including uncategorized articles. */
    public static function render(): string {
        if ( ! KnowledgeSettings::on( 'index' ) || ! KnowledgeSettings::on( 'public' ) || ! is_post_type_viewable( 'knowledge-base' ) ) {
            return '';
        }
        $groups = [];
        $page = 1;
        do {
            $posts = get_posts( [
                'post_type' => 'knowledge-base', 'post_status' => 'publish', 'has_password' => false,
                'posts_per_page' => 100, 'paged' => $page++, 'orderby' => [ 'title' => 'ASC', 'ID' => 'ASC' ],
                'suppress_filters' => false,
            ] );
            foreach ( $posts as $post ) {
                $terms = KnowledgeArticle::categories( $post->ID ) ?: [ (object) [ 'term_id' => 0, 'name' => __( 'Other articles', 'hws-base-tools' ) ] ];
                foreach ( $terms as $term ) {
                    $groups[ $term->term_id ]['name'] = $term->name;
                    $groups[ $term->term_id ]['links'][] = '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
                }
            }
        } while ( count( $posts ) === 100 );
        uasort( $groups, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
        $html = '';
        foreach ( $groups as $id => $group ) {
            $html .= '<section id="knowledge-' . (int) $id . '"><h2>' . esc_html( $group['name'] ) . '</h2><ul>' . implode( '', $group['links'] ) . '</ul></section>';
        }
        return $html;
    }
}
