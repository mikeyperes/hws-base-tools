<?php

namespace HWS\BaseTools\FrontendContent;

use Hexa\PluginCore\CoreContracts\ModuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Responsive WordPress card photos, without changing a publication's layout.
 */
final class CardImageRenditions implements ModuleInterface {
    private const LIST_WIDGETS = [ 'loop-grid', 'loop-carousel', 'posts', 'archive-posts' ];
    private const PROFILE_SLOT = '45.5px';
    public const PROFILE_WIDTH = 72;

    /** @var array<int,array<string,float>> Per document: element ID => nearest boxed ancestor width (0 when none). */
    private static array $boxed = [];

    /** Register the card sizes, limit the WebP writer to those sizes, and attach frontend delivery. */
    public function register(): void {
        ( new CardImageDelivery() )->register();
        if ( did_action( 'after_setup_theme' ) ) {
            self::register_sizes();
        } else {
            add_action( 'after_setup_theme', [ self::class, 'register_sizes' ], 20 );
        }
        add_filter( 'image_size_names_choose', [ self::class, 'size_labels' ] );
        add_filter( 'intermediate_image_sizes_advanced', [ CardImageFiles::class, 'skip_default_formats' ] );
        add_filter( 'wp_generate_attachment_metadata', [ CardImageFiles::class, 'generate' ], 10, 2 );
    }

    /** Declare the two proportional card sizes to WordPress and Elementor. */
    public static function register_sizes(): void {
        foreach ( CardImageFiles::SIZES as $name => $width ) {
            add_image_size( $name, $width, 0, false );
        }
    }

    /** Keep existing hws-card selections usable and label both available sizes. */
    public static function size_labels( array $sizes ): array {
        foreach ( CardImageFiles::SIZES as $name => $width ) {
            $sizes[ $name ] = sprintf( __( 'Card (%dpx)', 'hws-base-tools' ), $width );
        }
        return $sizes;
    }

    /** Transform list widget HTML, including content from Elementor's loop item cache. */
    public static function is_list( string $name ): bool {
        return in_array( $name, self::LIST_WIDGETS, true );
    }

    /** Recognize the existing compact profile grid whose image box is fixed independently of its columns. */
    public static function is_profile_grid( array $settings ): bool {
        return (bool) preg_match( '/(?:^|\s)rr-profile-grid(?:\s|$)/', (string) ( $settings['_css_classes'] ?? '' ) );
    }

    /**
     * Declare the CSS slot before the browser selects a file.
     *
     * Summary: take the slot from Elementor geometry, including the existing publication grid CSS contract.
     * Issue: the previous column estimate omitted the story grid's responsive shell padding.
     * Solution: use the grid's declared shell width and gutters for its class, and keep the existing
     * filter for sites whose custom CSS supplies different geometry.
     */
    public static function widget_sizes( $widget, array $settings, bool $profile ): string {
        if ( $profile ) {
            $sizes = self::PROFILE_SLOT;
        } elseif ( preg_match( '/(?:^|\s)rr-category-grid(?:\s|$)/', (string) ( $settings['_css_classes'] ?? '' ) ) ) {
            // Match the existing 1200px shell, 24px column gap and 32/24/16px side padding.
            $sizes = '(max-width: 767px) calc(100vw - 32px), '
                . '(max-width: 1024px) calc((100vw - 72px) / 2), '
                . 'min(384px, calc((100vw - 112px) / 3))';
        } else {
            $sizes = self::sizes( $settings, self::boxed_width( $widget ) );
        }
        return (string) apply_filters( 'hws_base_tools_card_image_sizes', $sizes, $widget );
    }

    /**
     * Use the widget's real columns, gaps and active Elementor breakpoints.
     * The viewport is a conservative upper bound for the enclosing grid.
     * A boxed ancestor supplies a maximum; a full-width grid has no guessed cap.
     *
     * @param array<string,mixed> $settings
     */
    public static function sizes( array $settings, float $boxed_width = 0 ): string {
        $breakpoints = [];
        if ( class_exists( '\\Elementor\\Plugin' ) ) {
            foreach ( \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints() as $device => $point ) {
                $breakpoints[] = [ 'device' => $device, 'width' => (int) $point->get_value(), 'direction' => $point->get_direction() ];
            }
        } else {
            $breakpoints = [
                [ 'device' => 'tablet', 'width' => 1024, 'direction' => 'max' ],
                [ 'device' => 'mobile', 'width' => 767, 'direction' => 'max' ],
            ];
        }
        $columns_key = isset( $settings['slides_to_show'] ) ? 'slides_to_show' : 'columns';
        $columns = max( 1, (int) ( $settings[ $columns_key ] ?? 3 ) );
        $gap = self::gap( $settings['column_gap'] ?? $settings['space_between'] ?? [], 0 );
        $desktop = self::slot( $columns, $gap, $boxed_width );
        $parts = [];
        $max_points = array_filter( $breakpoints, static fn( array $p ): bool => 'max' === $p['direction'] );
        usort( $max_points, static fn( array $a, array $b ): int => $b['width'] <=> $a['width'] );
        foreach ( $max_points as $point ) {
            $suffix = '_' . $point['device'];
            if ( '' !== (string) ( $settings[ $columns_key . $suffix ] ?? '' ) ) {
                $columns = max( 1, (int) $settings[ $columns_key . $suffix ] );
            }
            $gap = self::gap( $settings[ 'column_gap' . $suffix ] ?? $settings[ 'space_between' . $suffix ] ?? [], $gap );
            $parts[] = [ 'width' => $point['width'], 'value' => '(max-width: ' . $point['width'] . 'px) ' . self::slot( $columns, $gap, $boxed_width ) ];
        }
        usort( $parts, static fn( array $a, array $b ): int => $a['width'] <=> $b['width'] );
        // Elementor's optional widescreen breakpoint is a minimum-width rule.
        foreach ( $breakpoints as $point ) {
            if ( 'min' !== $point['direction'] ) {
                continue;
            }
            $suffix = '_' . $point['device'];
            $wide_columns = max( 1, (int) ( ( $settings[ $columns_key . $suffix ] ?? '' ) ?: ( $settings[ $columns_key ] ?? 3 ) ) );
            $wide_gap = self::gap( $settings[ 'column_gap' . $suffix ] ?? [], self::gap( $settings['column_gap'] ?? [], 0 ) );
            $parts[] = [ 'value' => '(min-width: ' . $point['width'] . 'px) ' . self::slot( $wide_columns, $wide_gap, $boxed_width ) ];
        }
        return implode( ', ', array_column( $parts, 'value' ) ) . ( $parts ? ', ' : '' ) . $desktop;
    }

    /** Read an Elementor pixel gap and keep the inherited gap for other units. */
    private static function gap( $value, float $fallback ): float {
        return is_array( $value ) && 'px' === ( $value['unit'] ?? 'px' ) && is_numeric( $value['size'] ?? null )
            ? max( 0, (float) $value['size'] ) : $fallback;
    }

    /** Express a column's available width after its share of the gaps. */
    private static function slot( int $columns, float $gap, float $boxed_width ): string {
        $spacing = $gap * ( $columns - 1 );
        $viewport = 'calc((100vw - ' . $spacing . 'px) / ' . $columns . ')';
        return $boxed_width > $spacing
            ? 'min(' . $viewport . ', ' . round( ( $boxed_width - $spacing ) / $columns, 2 ) . 'px)'
            : $viewport;
    }

    /**
     * The nearest enclosing boxed container's width, or 0 for a full-width grid.
     * Elementor widgets carry no parent link and cached pages render list widgets after their containers,
     * so the width is read from the current document's saved element tree.
     *
     * @param object $widget
     */
    private static function boxed_width( $widget ): float {
        if ( ! method_exists( $widget, 'get_id' ) || ! class_exists( '\\Elementor\\Plugin' ) ) {
            return 0;
        }
        $document = \Elementor\Plugin::$instance->documents->get_current();
        if ( ! $document ) {
            return 0;
        }
        $id = (int) $document->get_main_id();
        if ( ! isset( self::$boxed[ $id ] ) ) {
            self::$boxed[ $id ] = [];
            self::map_boxed( (array) $document->get_elements_data(), 0, self::$boxed[ $id ] );
        }
        return self::$boxed[ $id ][ (string) $widget->get_id() ] ?? 0;
    }

    /**
     * Carry each boxed width through its descendants for lookup by widget ID.
     *
     * @param array<int,array<string,mixed>> $elements
     * @param array<string,float> $map
     */
    private static function map_boxed( array $elements, float $width, array &$map ): void {
        foreach ( $elements as $element ) {
            $own = $width;
            $settings = (array) ( $element['settings'] ?? [] );
            if ( 'container' === ( $element['elType'] ?? '' ) && 'boxed' === ( $settings['content_width'] ?? ( empty( $element['isInner'] ) ? 'boxed' : 'full' ) ) ) {
                $size = $settings['boxed_width'] ?? [];
                if ( ! is_numeric( $size['size'] ?? null ) ) {
                    $size = \Elementor\Plugin::$instance->kits_manager->get_active_kit()->get_settings( 'container_width' );
                }
                if ( 'px' === ( $size['unit'] ?? 'px' ) && is_numeric( $size['size'] ?? null ) ) {
                    $own = max( 0, (float) $size['size'] );
                }
            }
            $map[ (string) ( $element['id'] ?? '' ) ] = $own;
            self::map_boxed( (array) ( $element['elements'] ?? [] ), $own, $map );
        }
    }
}
