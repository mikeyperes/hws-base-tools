<?php
/** Public features and source selections for the Content Types tab. */
namespace HWS\BaseTools\Knowledge;

use Hexa\PluginCore\WpAdminComponents\CoreUi;
use HWS\BaseTools\PluginRuntime\PluginMetadata;

/** Keep the editor switches independent from visitor output. */
final class KnowledgeSettings {
    public const OPTION = 'hws_base_tools_knowledge';
    private const FLAGS = [
        'public' => 'Publish Knowledge Base articles and the archive',
        'categories' => 'Include the knowledge category in article links',
        'index' => 'List articles by category on the Knowledge Base archive',
        'breadcrumbs' => 'Show the category in Knowledge Base breadcrumbs',
        'article_schema' => 'Add Article structured data',
        'faq_public' => 'Publish individual FAQ answers and enable [hws_faq_list]',
        'faq_schema' => 'Add FAQPage structured data to visible FAQ lists',
    ];

    /** Read one site at a time, including when WordPress switches blogs. */
    public static function all(): array {
        return (array) get_option( self::OPTION, [] );
    }

    /** Missing switches are intentionally off. */
    public static function on( string $key ): bool {
        return ! empty( self::all()[ $key ] );
    }

    /** Show independent, unstyled feature controls below Core's content type settings. */
    public static function render(): void {
        $body = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        $body .= '<input type="hidden" name="action" value="' . self::OPTION . '">';
        $body .= wp_nonce_field( self::OPTION, '_wpnonce', false, false );
        $body .= '<p>Enable the editors above first. Public article options require the public Knowledge Base. FAQ lists use [hws_faq_list category="slug"]. All output uses your theme.</p>';
        foreach ( self::FLAGS as $key => $label ) {
            $body .= '<p>' . CoreUi::toggle( 'knowledge[' . $key . ']', self::on( $key ), $label ) . '</p>';
        }
        foreach ( [ 'page' => 'Selected page IDs', 'post' => 'Selected post IDs' ] as $key => $label ) {
            $value = implode( ', ', (array) ( self::all()[ $key ] ?? [] ) );
            $body .= '<p><label>' . esc_html( $label ) . ' (comma separated)<br><input class="large-text" name="knowledge[' . $key . ']" value="' . esc_attr( $value ) . '"></label></p>';
        }
        $body .= '<p>Only published, unprotected items are available to other plugins. Leave an ID list empty to share none.</p>';
        $body .= get_submit_button( 'Save knowledge options' ) . '</form>';
        echo CoreUi::card( [ 'title' => 'Knowledge Base and FAQs', 'body_html' => $body ] );
    }

    /** Only a site administrator may change public visibility or the source allowlist. */
    public static function save(): void {
        if ( ! current_user_can( PluginMetadata::ADMIN_CAPABILITY ) ) {
            wp_die( 'Access denied.', '', [ 'response' => 403 ] );
        }
        check_admin_referer( self::OPTION );
        $input = (array) wp_unslash( $_POST['knowledge'] ?? [] );
        $settings = [];
        foreach ( self::FLAGS as $key => $label ) {
            $settings[ $key ] = '1' === ( $input[ $key ] ?? '' );
        }
        foreach ( [ 'page', 'post' ] as $type ) {
            $ids = wp_parse_id_list( is_string( $input[ $type ] ?? null ) ? $input[ $type ] : '' );
            $settings[ $type ] = array_values( array_filter( $ids, static fn( $id ) => $id && get_post_type( $id ) === $type ) );
        }
        update_option( self::OPTION, $settings, false );
        wp_safe_redirect( admin_url( 'options-general.php?page=' . PluginMetadata::ADMIN_PAGE_SLUG . '&tab=custom-post-types' ) );
        exit;
    }

    /** Supply Core with the public collections plus individual opted-in pages and posts. */
    public static function sources( array $sources ): array {
        if ( self::on( 'public' ) ) {
            $sources['knowledge-base'] = true;
        }
        if ( self::on( 'faq_public' ) ) {
            $sources['faq'] = true;
        }
        foreach ( [ 'page', 'post' ] as $type ) {
            $sources[ $type ] = array_merge( (array) ( $sources[ $type ] ?? [] ), (array) ( self::all()[ $type ] ?? [] ) );
        }
        return $sources;
    }
}
