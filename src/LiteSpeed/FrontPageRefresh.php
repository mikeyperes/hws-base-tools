<?php

namespace HWS\BaseTools\LiteSpeed;

use WP_Post;

/** Refreshes the public cache of opted-in Elementor front pages. */
final class FrontPageRefresh {
    public const POST_TYPES_OPTION = 'hws_litespeed_front_page_refresh_post_types';
    public const EVENT = 'hws_litespeed_front_page_refresh';
    public const RESULT_OPTION = 'hws_litespeed_front_page_refresh_result';

    /** Registers save and refresh hooks for opted-in front pages. */
    public static function register(): void {
        add_action( 'wp_after_insert_post', [ self::class, 'post_saved' ], 20, 4 );
        add_action( self::EVENT, [ self::class, 'refresh' ], 10, 2 );
    }

    /** Queues a refresh when a saved post can change the front page. */
    public static function post_saved( int $post_id, WP_Post $post, bool $update, ?WP_Post $before ): void {
        $types = get_option( self::POST_TYPES_OPTION, [] );
        $front = (int) get_option( 'page_on_front' );
        if ( ! $types || ! $front || 'page' !== get_option( 'show_on_front' )
            || ( 'publish' !== $post->post_status && 'publish' !== $before?->post_status ) ) {
            return;
        }

        $nodes = json_decode( (string) get_post_meta( $front, '_elementor_data', true ), true );
        if ( ! is_array( $nodes ) ) {
            return;
        }
        $fixed = false;
        $dynamic = false;
        while ( $nodes ) {
            $node = array_pop( $nodes );
            if ( ! empty( $node['elements'] ) ) {
                array_push( $nodes, ...$node['elements'] );
            }
            if ( 'loop-grid' !== ( $node['widgetType'] ?? '' ) ) {
                continue;
            }
            $settings = $node['settings'] ?? [];
            $source = $settings['post_query_post_type'] ?? '';
            $ids = array_map( 'intval', (array) ( $settings['post_query_posts_ids'] ?? [] ) );
            $fixed = $fixed || ( 'by_id' === $source && in_array( $post_id, $ids, true ) );
            $dynamic = $dynamic || ( $source === $post->post_type && in_array( $source, (array) $types, true ) );
        }

        if ( ! $fixed && ! $dynamic && $post_id !== $front ) {
            return;
        }
        if ( $fixed ) {
            // A cached Loop Grid can be embedded as HTML in the Elementor document cache.
            delete_post_meta( $front, '_elementor_element_cache' );
        }

        $args = [ 1, true ];
        if ( ! wp_next_scheduled( self::EVENT, $args ) ) {
            wp_schedule_single_event( time(), self::EVENT, $args );
        }
        if ( wp_doing_cron() ) {
            // A scheduled publication is already in a background request, but
            // WordPress took its list of due events before this job was queued.
            add_action( 'shutdown', [ self::class, 'run_after_scheduled_publish' ], PHP_INT_MAX - 1 );
            return;
        }
        add_action( 'shutdown', [ self::class, 'start_background_job' ], PHP_INT_MAX );
    }

    /** Runs the queued refresh before the scheduled publication request ends. */
    public static function run_after_scheduled_publish(): void {
        $args = [ 1, true ];
        $scheduled = wp_get_scheduled_event( self::EVENT, $args );
        if ( $scheduled && true === wp_unschedule_event( $scheduled->timestamp, self::EVENT, $args ) ) {
            self::refresh( ...$args );
        }
    }

    /** Starts WordPress cron so the queued refresh can run in the background. */
    public static function start_background_job(): void {
        spawn_cron();
    }

    /** Queues the purge and defers warming until LiteSpeed processes it. */
    public static function refresh( int $attempt, bool $purge ): void {
        if ( ! get_option( self::POST_TYPES_OPTION ) || ! class_exists( '\\LiteSpeed\\Core' ) ) {
            return;
        }

        $url = home_url( '/' );
        if ( $purge ) {
            LiteSpeedPurge::url_quietly( $url );
        }

        // LiteSpeed consumes its cron purge queue on shutdown. Wait for that
        // handler before requesting the replacement public cache entries.
        add_action( 'shutdown', static function () use ( $attempt, $purge, $url ): void {
            self::warm( $attempt, $purge, $url );
        }, PHP_INT_MAX );
    }

    /** Warms and verifies the public cache variants after the purge. */
    private static function warm( int $attempt, bool $purge, string $url ): void {
        $result = [
            'started_at' => gmdate( DATE_ATOM ),
            'url' => $url,
            'attempt' => $attempt,
            'purged' => false,
            'requests' => [],
        ];
        if ( $purge ) {
            $result['purged'] = \LiteSpeed\Core::kick_purge_queue();
        }
        $ready = ! $purge || $result['purged'];

        if ( $ready ) {
            $agents = [ 'desktop' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36' ];
            if ( get_option( 'litespeed.conf.cache-mobile' ) ) {
                $agents['mobile'] = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0.0.0 Mobile Safari/537.36';
            }
            foreach ( $agents as $variant => $agent ) {
                $requests = [];
                for ( $check = 0; $check < 3; ++$check ) {
                    $started = microtime( true );
                    $response = wp_safe_remote_get( $url, [
                        'timeout' => 20,
                        'redirection' => 0,
                        'user-agent' => $agent,
                    ] );
                    $status = (int) wp_remote_retrieve_response_code( $response );
                    $cache = strtolower( (string) wp_remote_retrieve_header( $response, 'x-litespeed-cache' ) );
                    $requests[] = [
                        'status' => $status,
                        'litespeed' => $cache,
                        'seconds' => round( microtime( true ) - $started, 3 ),
                    ];
                    if ( 200 !== $status || ( 'hit' === $cache && $check > 0 ) ) {
                        break;
                    }
                }
                $result['requests'][ $variant ] = $requests;
                $ready = $ready && 200 === $status && 'hit' === $cache;
            }
        }

        $result['finished_at'] = gmdate( DATE_ATOM );
        $result['ready'] = $ready;
        update_option( self::RESULT_OPTION, $result, false );
        if ( ! $ready && $attempt < 3 ) {
            wp_schedule_single_event( time() + 30, self::EVENT, [ $attempt + 1, $purge && ! $result['purged'] ] );
        }
    }
}
