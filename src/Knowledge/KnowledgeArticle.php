<?php
/** Category addresses, trails and structured data for public reference articles. */
namespace HWS\BaseTools\Knowledge;

use Hexa\PluginCore\Fields\Field;
use Hexa\PluginCore\SchemaTools\{SchemaIds,SchemaNodes,SchemaSources};
use HWS\BaseTools\Breadcrumbs\{BreadcrumbSettings,BreadcrumbTrail};

/** Preserve the native flat route while adding the selected category to public links. */
final class KnowledgeArticle {
    /** Use the saved post type slug, including sites with a customized archive. */
    public static function routes(): void {
        $type = get_post_type_object( 'knowledge-base' );
        if ( empty( $type->rewrite['slug'] ) ) {
            return;
        }
        $base = preg_quote( trim( $type->rewrite['slug'], '/' ), '#' );
        add_rewrite_rule( '^' . $base . '/(?!page/|feed/|embed/)([^/]+)/(?!feed/?$|embed/?$|trackback/?$|[0-9]+/?$)([^/]+)/?$', 'index.php?post_type=knowledge-base&name=$matches[2]&hws_kb_category=$matches[1]', 'top' );
        add_filter( 'query_vars', [ self::class, 'query_vars' ] );
        add_filter( 'post_type_link', [ self::class, 'link' ], 10, 2 );
        add_action( 'template_redirect', [ self::class, 'canonical' ], 5 );
    }

    /** Keep the requested category available for canonical validation. */
    public static function query_vars( array $vars ): array {
        $vars[] = 'hws_kb_category';
        return $vars;
    }

    /** Stable term order prevents a rename from silently changing the chosen term. */
    public static function categories( int $id ): array {
        $terms = get_the_terms( $id, 'knowledge_category' );
        if ( ! is_array( $terms ) ) {
            return [];
        }
        usort( $terms, static fn( $a, $b ) => $a->term_id <=> $b->term_id );
        return $terms;
    }

    /** Unassigned, sample and plain permalinks keep WordPress's native address. */
    public static function link( string $url, \WP_Post $post ): string {
        if ( 'knowledge-base' !== $post->post_type || 'publish' !== $post->post_status ||
            ! $post->post_name || str_contains( $url, '?' ) || ! str_ends_with( rtrim( $url, '/' ), '/' . $post->post_name ) ) {
            return $url;
        }
        $term = self::categories( $post->ID )[0] ?? null;
        if ( ! $term || in_array( $term->slug, [ 'page', 'feed', 'embed' ], true ) ||
            in_array( $post->post_name, [ 'feed', 'embed', 'trackback' ], true ) || ctype_digit( $post->post_name ) ) {
            return $url;
        }
        $base = substr( rtrim( $url, '/' ), 0, -strlen( $post->post_name ) );
        return user_trailingslashit( $base . $term->slug . '/' . $post->post_name, 'single' );
    }

    /** Wrong or obsolete category paths redirect to the one correct document. */
    public static function canonical(): void {
        $slug = get_query_var( 'hws_kb_category' );
        if ( $slug && is_singular( 'knowledge-base' ) ) {
            $term = self::categories( get_queried_object_id() )[0] ?? null;
            if ( ! $term || $term->slug !== sanitize_title( $slug ) ) {
                wp_safe_redirect( get_permalink( get_queried_object_id() ), 301 );
                exit;
            }
        }
    }

    /** Share one trail between the existing breadcrumb band and an unstyled article. */
    public static function trail( \WP_Post $post ): array {
        $archive = get_post_type_archive_link( 'knowledge-base' );
        $items = [
            [ 'label' => __( 'Home', 'hws-base-tools' ), 'url' => home_url( '/' ) ],
            [ 'label' => get_post_type_object( 'knowledge-base' )->labels->name, 'url' => $archive ],
        ];
        $term = self::categories( $post->ID )[0] ?? null;
        if ( $term ) {
            $items[] = [ 'label' => $term->name, 'url' => KnowledgeSettings::on( 'index' ) ? $archive . '#knowledge-' . $term->term_id : '' ];
        }
        $items[] = [ 'label' => get_the_title( $post ), 'url' => '' ];
        return $items;
    }

    /** Avoid duplicating the existing global breadcrumb band or touching nested loops. */
    public static function prepend( string $content ): string {
        if ( ! is_singular( 'knowledge-base' ) || ! in_the_loop() || ! is_main_query() || is_feed() ||
            get_the_ID() !== get_queried_object_id() || post_password_required() ||
            ( BreadcrumbSettings::enabled() && BreadcrumbTrail::should_render( BreadcrumbSettings::all() ) ) ) {
            return $content;
        }
        return BreadcrumbTrail::items_markup( self::trail( get_post() ) ) . $content;
    }

    /** Match the publication article ID so Core merges contributions into one graph. */
    public static function schema(): array {
        if ( ! is_singular( 'knowledge-base' ) ) {
            return [];
        }
        $post = get_queried_object();
        if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
            return [];
        }
        $url = get_permalink( $post );
        return [ SchemaNodes::article( [
            '@id' => SchemaIds::article( $url ), 'headline' => get_the_title( $post ), 'url' => $url,
            'description' => Field::get( 'hws_knowledge_base_summary', $post->ID ) ?: SchemaSources::post_description( $post ),
            'datePublished' => get_the_date( DATE_W3C, $post ), 'dateModified' => get_the_modified_date( DATE_W3C, $post ),
            'author' => [ '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $post->post_author ) ],
            'articleSection' => wp_list_pluck( self::categories( $post->ID ), 'name' ),
            'image' => get_the_post_thumbnail_url( $post, 'full' ) ?: null,
        ] ) ];
    }
}
