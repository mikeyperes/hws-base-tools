<?php

namespace HWS\BaseTools\FrontendContent;

defined( 'ABSPATH' ) || exit;

/** Render static card photos and preserve the opted-in hero and byline avatar delivery paths. */
final class CardImageDelivery {
    private const QUERY = 'hws_card_image';
    private const AVATAR_MAX_WIDTH = 768;
    private const HERO_MAX_WIDTH = 2560;
    private const PLACEHOLDER = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/%3E';

    /** Register the Elementor filter and the retained measured hero route. */
    public function register(): void {
        add_filter( 'wp_img_tag_add_srcset_and_sizes_attr', [ $this, 'automatic_srcset' ], 110, 2 );
        add_action( 'template_redirect', [ $this, 'deliver' ], 0 );
        add_filter( 'elementor/widget/render_content', [ $this, 'render' ], 110, 2 );
    }

    /** Leave responsive candidate selection for marked heroes to their existing observer. */
    public function automatic_srcset( $add, string $image ): bool {
        return str_contains( $image, 'data-hws-hero-endpoint=' ) ? false : (bool) $add;
    }

    /** Apply the rendition policy appropriate to the widget being rendered. */
    public function render( string $html, $widget ): string {
        if ( is_admin() || ! is_object( $widget ) || ! method_exists( $widget, 'get_name' )
            || ! class_exists( '\\WP_HTML_Tag_Processor' ) ) {
            return $html;
        }
        $name = $widget->get_name();
        $settings = (array) $widget->get_settings_for_display();
        if ( preg_match( '/(?:^|\s)hws-fi-hero(?:\s|$)/', (string) ( $settings['_css_classes'] ?? '' ) ) ) {
            return $this->hero( $html );
        }
        if ( 'post-info' === $name ) {
            return $this->avatars( $html, (array) $widget->get_settings_for_display() );
        }
        if ( ! CardImageRenditions::is_list( $name ) ) {
            return $html;
        }
        return $this->cards( $html, $widget, $settings );
    }

    /**
     * Summary: write the actual WebP file addresses into each loop photo.
     * Issue: cards were blank while JavaScript waited on signed WordPress redirects.
     * Solution: use a bounded srcset in the widget HTML so native image loading starts with the page.
     */
    private function cards( string $html, $widget, array $settings ): string {
        $profile = CardImageRenditions::is_profile_grid( $settings );
        $sizes = CardImageRenditions::widget_sizes( $widget, $settings, $profile );
        $tags = new \WP_HTML_Tag_Processor( $html );
        while ( $tags->next_tag( 'IMG' ) ) {
            if ( $tags->get_attribute( 'data-hws-hero-endpoint' ) || $tags->has_class( 'elementor-avatar' ) ) {
                continue;
            }
            $class = (string) $tags->get_attribute( 'class' );
            if ( ! preg_match( '/(?:^|\s)(?:attachment|size)-(?:thumbnail|medium|medium_large|hws-card(?:-small)?)(?:\s|$)/', $class ) ) {
                continue;
            }

            $id = preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $match ) ? (int) $match[1] : 0;
            $source = (string) ( $tags->get_attribute( 'data-src' ) ?: $tags->get_attribute( 'data-lazy-src' ) ?: $tags->get_attribute( 'src' ) );
            $candidates = $this->card_candidates( $id, $source, $profile );
            if ( ! $candidates ) {
                continue;
            }

            $srcset = [];
            foreach ( $candidates as $width => $url ) {
                $srcset[] = $url . ' ' . $width . 'w';
            }
            $tags->set_attribute( 'src', reset( $candidates ) );
            $tags->set_attribute( 'srcset', implode( ', ', $srcset ) );
            $tags->set_attribute( 'sizes', $sizes );
            foreach ( [ 'data-hws-card-endpoint', 'data-src', 'data-srcset', 'data-sizes', 'data-lazy-src', 'data-lazy-srcset', 'data-lazy-sizes' ] as $attribute ) {
                $tags->remove_attribute( $attribute );
            }
            // Leave native loading intact and opt out of optimizers that substitute another placeholder.
            $tags->set_attribute( 'data-no-lazy', '1' );
            $tags->add_class( 'skip-lazy' );
        }
        return $tags->get_updated_html();
    }

    /** Prefer attachment WebPs; use the source-keyed static cache for external and unbackfilled photos. */
    private function card_candidates( int $id, string $source, bool $profile ): array {
        $widths = $profile ? [ CardImageRenditions::PROFILE_WIDTH ] : array_values( CardImageFiles::SIZES );
        $candidates = $profile ? [] : CardImageFiles::candidates( $id );
        if ( count( $candidates ) === count( $widths ) || ( $candidates && max( array_keys( $candidates ) ) < min( $widths ) ) ) {
            return $candidates;
        }
        $original = $id ? wp_get_original_image_url( $id ) : false;
        if ( $original && $this->local_file( $original ) ) {
            $source = $original;
        }
        if ( ! $this->local_file( $source ) && ! $this->valid_source( $source ) ) {
            return $candidates;
        }
        foreach ( $widths as $width ) {
            if ( isset( $candidates[ $width ] ) ) {
                continue;
            }
            $url = $this->rendition( $source, $width, true );
            $path = ! is_wp_error( $url ) ? $this->local_file( $url ) : '';
            $dimensions = $path ? wp_getimagesize( $path ) : false;
            if ( $dimensions && $dimensions[0] <= $width ) {
                $candidates[ (int) $dimensions[0] ] ??= $url;
                if ( $dimensions[0] < $width ) {
                    break; // The source is already smaller than this target.
                }
            }
        }
        ksort( $candidates, SORT_NUMERIC );
        return $candidates;
    }

    /** Hero widgets opt into measured delivery without changing card limits. */
    private function hero( string $html ): string {
        $tags = new \WP_HTML_Tag_Processor( $html );
        $changed = false;
        while ( $tags->next_tag( 'IMG' ) ) {
            $source = (string) ( $tags->get_attribute( 'data-src' ) ?: $tags->get_attribute( 'src' ) );
            if ( preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', (string) $tags->get_attribute( 'class' ), $match ) ) {
                $original = wp_get_original_image_url( (int) $match[1] );
                if ( is_string( $original ) && $this->valid_source( $original ) ) {
                    $source = $original;
                }
            }
            if ( ! $this->valid_source( $source ) ) {
                continue;
            }
            $cap = self::HERO_MAX_WIDTH;
            $local = $this->local_file( $source );
            if ( ! $local ) {
                // Resolve external dimensions through the same signed-source safe fetch/cache.
                $cached = $this->rendition( $source, self::HERO_MAX_WIDTH );
                if ( is_wp_error( $cached ) ) {
                    continue;
                }
                $local = $this->local_file( $cached );
            }
            $dimensions = $local ? wp_getimagesize( $local ) : false;
            if ( $dimensions ) {
                $cap = min( $cap, (int) $dimensions[0] );
            }
            $tags->set_attribute( 'data-hws-hero-endpoint', $this->hero_endpoint( $source ) );
            $tags->set_attribute( 'data-hws-hero-max', (string) $cap );
            $tags->set_attribute( 'src', self::PLACEHOLDER );
            foreach ( [ 'srcset', 'sizes', 'data-src', 'data-srcset', 'data-sizes', 'data-lazy-src', 'data-lazy-srcset', 'data-lazy-sizes' ] as $attribute ) {
                $tags->remove_attribute( $attribute );
            }
            $tags->set_attribute( 'data-no-lazy', '1' );
            $tags->add_class( 'skip-lazy' );
            $changed = true;
        }
        if ( $changed || str_contains( $html, 'data-hws-hero-endpoint' ) ) {
            wp_enqueue_script( 'hws-card-image-delivery', plugins_url( 'assets/frontend/card-image-sizer.js', HWS_BASE_TOOLS_CANONICAL_PLUGIN_FILE ), [], \HWS\BaseTools\PluginRuntime\PluginMetadata::VERSION, true );
        }
        return $tags->get_updated_html();
    }

    /** Serve byline avatars through their existing box-specific file cache. */
    private function avatars( string $html, array $settings ): string {
        $widths = [];
        foreach ( (array) ( $settings['icon_list'] ?? [] ) as $item ) {
            if ( 'author' === ( $item['type'] ?? '' ) && 'yes' === ( $item['show_avatar'] ?? '' ) ) {
                $size = $item['avatar_size'] ?? [];
                if ( 'px' === ( $size['unit'] ?? 'px' ) && is_numeric( $size['size'] ?? null ) ) {
                    $widths[] = max( 1, (int) $size['size'] );
                }
            }
        }
        if ( ! $widths ) {
            return $html;
        }
        $pixels = min( self::AVATAR_MAX_WIDTH, min( $widths ) * 2 );
        $tags = new \WP_HTML_Tag_Processor( $html );
        while ( $tags->next_tag( 'IMG' ) ) {
            if ( ! $tags->has_class( 'elementor-avatar' ) ) {
                continue;
            }
            $source = (string) $tags->get_attribute( 'src' );
            if ( ! $this->valid_source( $source ) ) {
                continue;
            }
            if ( preg_match( '~(^|\.)gravatar\.com$~i', (string) wp_parse_url( $source, PHP_URL_HOST ) ) ) {
                $source = add_query_arg( 's', $pixels, $source );
            }
            $url = $this->rendition( $source, $pixels );
            if ( is_wp_error( $url ) ) {
                continue;
            }
            $tags->set_attribute( 'src', $url );
            $tags->set_attribute( 'data-hws-avatar-pixels', (string) $pixels );
            foreach ( [ 'srcset', 'data-srcset', 'data-src', 'data-lazy-src' ] as $attribute ) {
                $tags->remove_attribute( $attribute );
            }
        }
        return $tags->get_updated_html();
    }

    /** Sign the existing opted-in hero route with its fixed width limit. */
    private function hero_endpoint( string $source ): string {
        $encoded = rtrim( strtr( base64_encode( $source ), '+/', '-_' ), '=' );
        return add_query_arg( [
            self::QUERY => $encoded,
            'sig' => hash_hmac( 'sha256', $encoded . ':' . self::HERO_MAX_WIDTH, wp_salt( 'auth' ) ),
            'cap' => self::HERO_MAX_WIDTH,
        ], home_url( '/' ) );
    }

    /** Deliver only signed hero renditions; the previous card route is no longer accepted. */
    public function deliver(): void {
        if ( ! isset( $_GET[ self::QUERY ] ) ) {
            return;
        }
        $encoded = is_string( $_GET[ self::QUERY ] ) ? wp_unslash( $_GET[ self::QUERY ] ) : '';
        $signature = isset( $_GET['sig'] ) && is_string( $_GET['sig'] ) ? wp_unslash( $_GET['sig'] ) : '';
        $cap = isset( $_GET['cap'] ) && is_scalar( $_GET['cap'] ) ? (int) $_GET['cap'] : 0;
        $payload = $encoded . ':' . self::HERO_MAX_WIDTH;
        $source = base64_decode( strtr( $encoded, '-_', '+/' ), true );
        if ( self::HERO_MAX_WIDTH !== $cap || ! $source || ! hash_equals( hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) ), $signature ) || ! $this->valid_source( $source ) ) {
            status_header( 400 );
            exit;
        }
        // Round down, never up: even a 2x screen must stay at or below twice the slot.
        $width = min( self::HERO_MAX_WIDTH, max( 8, (int) ( $_GET['hws_w'] ?? 0 ) ) );
        $width -= $width % 8;
        $url = $this->rendition( $source, $width );
        if ( is_wp_error( $url ) ) {
            status_header( 502 );
            exit;
        }
        wp_safe_redirect( $url, 302, 'HWS Card Images' );
        exit;
    }

    /** Use WordPress's URL policy for external sources and their redirects. */
    private function valid_source( string $url ): bool {
        return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), [ 'http', 'https' ], true )
            && (bool) wp_http_validate_url( $url );
    }

    /** Only resolve files below this site's uploads directory. */
    private function local_file( string $url ): string {
        $uploads = wp_upload_dir();
        $base = trailingslashit( $uploads['baseurl'] );
        if ( ! str_starts_with( $url, $base ) ) {
            return '';
        }
        $relative = rawurldecode( (string) wp_parse_url( substr( $url, strlen( $base ) ), PHP_URL_PATH ) );
        $path = realpath( trailingslashit( $uploads['basedir'] ) . $relative );
        $root = realpath( $uploads['basedir'] );
        return $path && $root && str_starts_with( $path, trailingslashit( $root ) ) && is_file( $path ) ? $path : '';
    }

    /** A source-keyed image cache, not an attachment/post migration or an open proxy. */
    private function rendition( string $source, int $width, bool $card = false ) {
        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) ) {
            return new \WP_Error( 'hws_card_uploads', 'Image cache is unavailable.' );
        }
        $local = $this->local_file( $source );
        $key = hash( 'sha256', $source . ( $local ? ':' . filemtime( $local ) : '' ) );
        $relative = ( $card ? 'hws-loop-images/' : 'hws-card-renditions/' ) . substr( $key, 0, 32 );
        $directory = trailingslashit( $uploads['basedir'] ) . $relative;
        $file = $directory . '/image-' . $width . '.webp';
        $url = trailingslashit( $uploads['baseurl'] ) . $relative . '/image-' . $width . '.webp';
        if ( is_file( $file ) ) {
            return $url;
        }
        if ( ! wp_mkdir_p( $directory ) ) {
            return new \WP_Error( 'hws_card_cache', 'Image cache cannot be created.' );
        }
        if ( ! $card ) {
            return $this->build_rendition( $source, $local, $directory, $file, $url, $width );
        }

        // Serialize first builds of a source so both widths share one downloaded copy.
        $lock = fopen( $directory . '/.build.lock', 'c' );
        if ( ! $lock ) {
            return new \WP_Error( 'hws_card_lock', 'Image cache could not be locked.' );
        }
        try {
            if ( ! flock( $lock, LOCK_EX ) ) {
                return new \WP_Error( 'hws_card_lock', 'Image cache could not be locked.' );
            }
            clearstatcache( true, $file );
            return is_file( $file ) ? $url : $this->build_rendition( $source, $local, $directory, $file, $url, $width );
        } finally {
            fclose( $lock );
        }
    }

    /** Fetch an external source once and save a proportional WebP without upscaling. */
    private function build_rendition( string $source, string $local, string $directory, string $file, string $url, int $width ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $original = $local ?: $directory . '/source';
        if ( ! $local && ! is_file( $original ) ) {
            $temporary = wp_tempnam( 'hws-card-image' );
            $response = wp_safe_remote_get( $source, [ 'timeout' => 20, 'redirection' => 3, 'stream' => true, 'filename' => $temporary, 'limit_response_size' => 20 * MB_IN_BYTES ] );
            if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! wp_get_image_mime( $temporary ) ) {
                wp_delete_file( $temporary );
                return new \WP_Error( 'hws_card_source', 'Source photo could not be read.' );
            }
            if ( ! rename( $temporary, $original ) ) {
                wp_delete_file( $temporary );
                return new \WP_Error( 'hws_card_source_cache', 'Source photo could not be cached.' );
            }
        }
        $editor = wp_get_image_editor( $original );
        if ( is_wp_error( $editor ) ) {
            return $editor;
        }
        $dimensions = $editor->get_size();
        if ( $dimensions['width'] > $width ) {
            $resized = $editor->resize( $width, null, false );
            if ( is_wp_error( $resized ) ) {
                return $resized;
            }
        }
        $saved = CardImageFiles::save_webp( $editor, $file );
        return is_wp_error( $saved ) ? $saved : $url;
    }
}
