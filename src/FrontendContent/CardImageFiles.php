<?php

namespace HWS\BaseTools\FrontendContent;

defined( 'ABSPATH' ) || exit;

/** Generate and read the two WebP copies that back a WordPress attachment's card srcset. */
final class CardImageFiles {
    public const SIZES = [
        'hws-card-small' => 400,
        'hws-card' => 570,
    ];

    /** Leave these two sizes to our WebP writer so all other WordPress sizes keep their existing formats. */
    public static function skip_default_formats( array $sizes ): array {
        return array_diff_key( $sizes, self::SIZES );
    }

    /**
     * Add only the card entries to the metadata WordPress is already writing.
     *
     * Summary: write bounded WebP files alongside the existing attachment.
     * Issue: card photos previously depended on a PHP redirect even for a local attachment.
     * Solution: generate named, reusable files at upload or backfill and store their true dimensions.
     */
    public static function generate( array $metadata, int $attachment_id ): array {
        $source = get_attached_file( $attachment_id );
        if ( ! $source || ! is_readable( $source ) || empty( $metadata['width'] ) || empty( $metadata['file'] ) ) {
            return $metadata;
        }

        $widths = [];
        $fingerprint = substr( hash( 'sha256', filemtime( $source ) . ':' . filesize( $source ) ), 0, 8 );
        $stem = dirname( $source ) . '/' . pathinfo( $source, PATHINFO_FILENAME ) . '-hws-card-' . $fingerprint;
        foreach ( self::SIZES as $name => $limit ) {
            $width = min( $limit, (int) $metadata['width'] );
            if ( isset( $widths[ $width ] ) ) {
                continue;
            }
            $widths[ $width ] = true;
            $path = $stem . '-' . $width . '.webp';
            $size = is_file( $path ) ? wp_getimagesize( $path ) : false;
            if ( ! $size ) {
                $editor = wp_get_image_editor( $source );
                if ( is_wp_error( $editor ) ) {
                    continue;
                }
                if ( $editor->get_size()['width'] > $width && is_wp_error( $editor->resize( $width, null, false ) ) ) {
                    continue;
                }
                $saved = self::save_webp( $editor, $path );
                if ( is_wp_error( $saved ) ) {
                    continue;
                }
                $size = [ $saved['width'], $saved['height'] ];
            }
            $metadata['sizes'][ $name ] = [
                'file' => wp_basename( $path ),
                'width' => (int) $size[0],
                'height' => (int) $size[1],
                'mime-type' => 'image/webp',
                'filesize' => filesize( $path ),
            ];
        }
        return $metadata;
    }

    /** Return the exact static files in attachment metadata, discarding stale or oversized copies. */
    public static function candidates( int $attachment_id ): array {
        if ( ! $attachment_id ) {
            return [];
        }
        $metadata = wp_get_attachment_metadata( $attachment_id );
        if ( empty( $metadata['file'] ) || empty( $metadata['width'] ) ) {
            return [];
        }
        $uploads = wp_get_upload_dir();
        $folder = dirname( $metadata['file'] );
        $relative = '.' === $folder ? '' : trailingslashit( $folder );
        $files = [];
        foreach ( self::SIZES as $name => $limit ) {
            $size = $metadata['sizes'][ $name ] ?? [];
            $width = (int) ( $size['width'] ?? 0 );
            $file = $size['file'] ?? '';
            if ( $width !== min( $limit, (int) $metadata['width'] ) || 'image/webp' !== ( $size['mime-type'] ?? '' )
                || ! $file || ! is_file( trailingslashit( $uploads['basedir'] ) . $relative . $file ) ) {
                continue;
            }
            $files[ $width ] = trailingslashit( $uploads['baseurl'] ) . $relative . rawurlencode( $file );
        }
        return $files;
    }

    /** Publish only a complete image so parallel page renders never see a partial WebP. */
    public static function save_webp( \WP_Image_Editor $editor, string $path ) {
        $temporary = $path . '.' . wp_generate_uuid4() . '.webp';
        $saved = $editor->save( $temporary, 'image/webp' );
        if ( is_wp_error( $saved ) ) {
            return $saved;
        }
        if ( ! rename( $saved['path'], $path ) ) {
            wp_delete_file( $saved['path'] );
            return new \WP_Error( 'hws_card_save', 'Image rendition could not be saved.' );
        }
        return $saved;
    }
}
