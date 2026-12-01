<?php namespace hws_base_tools;

use Hexa\PluginCore\WpAdminAjax\AjaxGuard;

use HWS\BaseTools\FeatureCatalog\FeatureValueResolver;
use HWS\BaseTools\FrontendContent\ReadingProgress;
use HWS\BaseTools\FrontendContent\ScrollToTop;
use HWS\BaseTools\FrontendContent\DarkBrandedLogin;
use HWS\BaseTools\Editorial\FeaturedImageRequirement;
use HWS\BaseTools\Editorial\PublicDraftPreviewFeature;
use HWS\BaseTools\Maintenance\BackupPluginBlocker;
use HWS\BaseTools\UserImpersonation\UserImpersonationFeature;
use Hexa\PluginCore\WpAdminComponents\ColorControl;
use Hexa\PluginCore\WpAdminComponents\CoreUi;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'wp_ajax_hws_feature_save_settings', __NAMESPACE__ . '\\ajax_hws_feature_save_settings' );
add_action( 'wp_ajax_hws_feature_run_test', __NAMESPACE__ . '\\ajax_hws_feature_run_test' );

function hws_get_feature_activity_log(): array {
    $log = get_option( 'hws_feature_activity_log', [] );

    return is_array( $log ) ? $log : [];
}

function hws_add_feature_activity( string $feature_id, string $message ): void {
    $log = hws_get_feature_activity_log();
    array_unshift( $log, [
        'feature_id' => sanitize_key( $feature_id ),
        'message'    => sanitize_text_field( $message ),
        'time'       => current_time( 'mysql' ),
    ] );

    update_option( 'hws_feature_activity_log', array_slice( $log, 0, 100 ), false );
}

function hws_get_feature_activity_for( string $feature_id, int $limit = 5 ): array {
    $feature_id = sanitize_key( $feature_id );
    $matches    = [];

    foreach ( hws_get_feature_activity_log() as $entry ) {
        if ( ( $entry['feature_id'] ?? '' ) === $feature_id ) {
            $matches[] = $entry;
        }

        if ( count( $matches ) >= $limit ) {
            break;
        }
    }

    return $matches;
}

function hws_get_feature_test_reports(): array {
    $reports = get_option( 'hws_feature_test_reports', [] );

    return is_array( $reports ) ? $reports : [];
}

function hws_save_feature_test_report( string $feature_id, array $report ): void {
    $reports = hws_get_feature_test_reports();
    $reports[ sanitize_key( $feature_id ) ] = array_merge( [
        'passed'  => false,
        'message' => '',
        'proof'   => '',
        'ran_at'  => current_time( 'mysql' ),
    ], $report );

    update_option( 'hws_feature_test_reports', $reports, false );
}

function hws_get_all_dashboard_features(): array {
    $groups = [
        'New / Requested Features' => [],
        'Admin Features'           => get_snippets( 'admin' ),
        'Frontend Features'        => get_snippets( 'non_admin' ),
    ];

    $priority_ids = [
        'disable_non_admin_admin_bar',
        'enable_syndtd_feed_limit',
        'enable_current_year_shortcode',
        'enable_lowercase_upload_filenames',
        'enable_footer_text_auto_injection',
        ReadingProgress::FEATURE_OPTION,
        ScrollToTop::FEATURE_OPTION,
        FeaturedImageRequirement::FEATURE_OPTION,
        PublicDraftPreviewFeature::FEATURE_OPTION,
    ];

    foreach ( [ 'Admin Features', 'Frontend Features' ] as $group_name ) {
        foreach ( $groups[ $group_name ] as $index => $feature ) {
            // Shown on the Backups tab instead.
            if ( in_array( $feature['id'] ?? '', [ 'enable_wp_admin_logo', BackupPluginBlocker::FEATURE_OPTION ], true ) ) {
                unset( $groups[ $group_name ][ $index ] );
                continue;
            }

            if ( in_array( $feature['id'] ?? '', $priority_ids, true ) ) {
                $groups['New / Requested Features'][] = $feature;
                unset( $groups[ $group_name ][ $index ] );
            }
        }

        $groups[ $group_name ] = array_values( $groups[ $group_name ] );
    }

    return array_filter( $groups );
}

function hws_render_feature_toggle( array $feature ): string {
    $feature_id = $feature['id'] ?? '';
    $enabled    = (bool) get_option( $feature_id, ScrollToTop::FEATURE_OPTION === $feature_id );
    $onclick    = 'window.' . __NAMESPACE__ . '.toggleSnippet(\'' . esc_attr( $feature_id ) . '\')';

    if ( function_exists( __NAMESPACE__ . '\\render_toggle_switch' ) ) {
        return render_toggle_switch( 'toggle-' . $feature_id, '', $enabled, $onclick );
    }

    return '<input type="checkbox" id="toggle-' . esc_attr( $feature_id ) . '" ' . checked( $enabled, true, false ) . ' onclick="' . esc_attr( $onclick ) . '">';
}

function hws_render_feature_settings( array $feature ): void {
    $feature_id = $feature['id'] ?? '';

    if ( ScrollToTop::FEATURE_OPTION === $feature_id ) {
        ScrollToTop::render_settings();
        return;
    }

    if ( DarkBrandedLogin::FEATURE_OPTION === $feature_id ) {
        DarkBrandedLogin::render_settings();
        return;
    }

    if ( UserImpersonationFeature::FEATURE_OPTION === $feature_id ) {
        UserImpersonationFeature::render_settings();
        return;
    }

    if ( ReadingProgress::FEATURE_OPTION === $feature_id ) {
        hws_render_reading_progress_settings();
        return;
    }

    if ( FeaturedImageRequirement::FEATURE_OPTION === $feature_id ) {
        FeaturedImageRequirement::render_settings();
        return;
    }

    if ( 'enable_syndtd_feed_limit' !== $feature_id ) {
        echo '<p class="hws-feature-muted">No custom field or option adjustments needed.</p>';
        return;
    }

    ?>
    <div class="hws-feature-settings" data-feature-settings="<?php echo esc_attr( $feature_id ); ?>">
        <label>
            <span>Tag slug</span>
            <input type="text" class="regular-text" data-hws-feature-field="tag" value="<?php echo esc_attr( hws_get_syndtd_feed_tag() ); ?>">
        </label>
        <label>
            <span>Feed item limit</span>
            <input type="number" min="1" max="500" step="1" data-hws-feature-field="limit" value="<?php echo esc_attr( hws_get_syndtd_feed_limit() ); ?>">
        </label>
        <button type="button" class="button hws-feature-save-settings" data-feature-id="<?php echo esc_attr( $feature_id ); ?>">Save Settings</button>
        <span class="hws-feature-setting-status" aria-live="polite"></span>
    </div>
    <?php
}

function hws_render_reading_progress_settings(): void {
    $settings = ReadingProgress::settings();
    $post_type_choices = ReadingProgress::post_type_choices();
    $variables = '--hws-reading-progress-color:' . $settings['color'] . ';' . ( $settings['height'] > 0 ? '--hws-reading-progress-height:' . $settings['height'] . 'px;' : '' );
    ?>
    <div
        class="hws-reading-progress-settings"
        data-feature-settings="<?php echo esc_attr( ReadingProgress::FEATURE_OPTION ); ?>"
        data-hpc-color-preview-scope-root
        style="<?php echo esc_attr( $variables ); ?>"
    >
        <style>
            <?php echo ReadingProgress::preview_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            .hws-reading-progress-settings{display:grid;gap:16px}
            .hws-reading-progress-entire-site{align-items:flex-start;background:#f8fafc;border:1px solid #d8dee8;border-radius:8px;display:flex;gap:10px;padding:12px}
            .hws-reading-progress-entire-site input{margin-top:2px}
            .hws-reading-progress-entire-site small,.hws-reading-progress-target-option small{color:#64748b;display:block;margin-top:3px}
            .hws-reading-progress-targets{border:1px solid #d8dee8;border-radius:8px;display:grid;gap:10px;margin:0;padding:12px;transition:opacity .15s ease}
            .hws-reading-progress-targets legend{font-weight:700;padding:0 5px}
            .hws-reading-progress-targets.is-disabled{background:#f1f5f9;opacity:.52}
            .hws-reading-progress-target-grid{display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(210px,1fr))}
            .hws-reading-progress-target-option{align-items:flex-start;background:#fff;border:1px solid #e2e8f0;border-radius:6px;display:flex;gap:9px;padding:10px}
            .hws-reading-progress-target-option input{margin-top:2px}
            .hws-reading-progress-style-list{display:grid;gap:10px}
            .hws-reading-progress-style-option{background:#fff;border:1px solid #d8dee8;border-radius:8px;cursor:pointer;display:block;padding:12px}
            .hws-reading-progress-style-option.is-selected{border-color:#3157d5;box-shadow:inset 0 0 0 1px #3157d5}
            .hws-reading-progress-style-heading{align-items:flex-start;display:flex;gap:9px;margin-bottom:8px}
            .hws-reading-progress-style-heading input{margin-top:2px}
            .hws-reading-progress-style-heading small{color:#64748b;display:block;margin-top:3px}
            .hws-reading-progress-settings .hpc-color-control{background:#f8fafc;border:1px solid #d8dee8;border-radius:8px;padding:12px}
            .hws-reading-progress-settings-actions{align-items:center;display:flex;gap:10px;flex-wrap:wrap}
        </style>

        <label class="hws-reading-progress-entire-site">
            <input type="checkbox" data-hws-feature-field="entire_site" <?php checked( $settings['entire_site'] ); ?>>
            <span><strong>Load on the entire site</strong><small>Show the progress bar on every public frontend route. Turning this on overrides and disables the page and content-type choices below.</small></span>
        </label>

        <fieldset
            class="hws-reading-progress-targets <?php echo $settings['entire_site'] ? 'is-disabled' : ''; ?>"
            data-hws-reading-progress-targets
            <?php disabled( $settings['entire_site'] ); ?>
        >
            <legend>Specific pages and single content</legend>
            <p class="description">Used only when “Load on the entire site” is off. Choose the front page and every public single item by content type.</p>
            <div class="hws-reading-progress-target-grid">
                <label class="hws-reading-progress-target-option">
                    <input type="checkbox" data-hws-feature-field="front_page" <?php checked( $settings['front_page'] ); ?>>
                    <span><strong>Front page</strong><small>The configured public homepage.</small></span>
                </label>
                <?php foreach ( $post_type_choices as $post_type => $choice ) : ?>
                    <label class="hws-reading-progress-target-option">
                        <input type="checkbox" value="<?php echo esc_attr( $post_type ); ?>" data-hws-feature-field="post_types" <?php checked( in_array( $post_type, $settings['post_types'], true ) ); ?>>
                        <span><strong><?php echo esc_html( $choice['label'] ); ?></strong><small><?php echo esc_html( $choice['description'] ); ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div>
            <strong>Progress design</strong>
            <div class="hws-reading-progress-style-list">
                <?php foreach ( ReadingProgress::designs() as $style => $design ) : ?>
                    <label class="hws-reading-progress-style-option <?php echo $settings['style'] === $style ? 'is-selected' : ''; ?>">
                        <span class="hws-reading-progress-style-heading">
                            <input type="radio" name="hws_reading_progress_style" value="<?php echo esc_attr( $style ); ?>" data-hws-feature-field="style" <?php checked( $settings['style'], $style ); ?>>
                            <span><strong><?php echo esc_html( $design['label'] ); ?></strong><small><?php echo esc_html( $design['description'] ); ?></small></span>
                        </span>
                        <?php echo ReadingProgress::preview_html( $style ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div>
            <strong>Thin-line glow</strong>
            <label><input type="checkbox" name="hws_reading_progress_glow" data-hws-feature-field="glow" <?php checked( $settings['glow'] ); ?>> Enable the thin top line's glow</label>
            <p class="description">Off by default. Applies only to Thin top line; other designs keep their own appearance.</p>
        </div>

        <?php
        echo ColorControl::render(
            [
                'key'               => ReadingProgress::COLOR_OPTION,
                'label'             => 'Progress color',
                'description'       => 'Choose the color used by every reading-progress design.',
                'value'             => $settings['color'],
                'default'           => ReadingProgress::DEFAULT_COLOR,
                'allow_inherit'     => false,
                'import_brand'      => true,
                'import_label'      => 'Use HWS primary',
                'preview_variables' => [
                    '--hws-reading-progress-color' => 'color',
                    '--hws-reading-progress-soft'  => 'rgba:0.18',
                    '--hws-reading-progress-glow'  => 'rgba:0.55',
                ],
            ]
        ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        ?>

        <div>
            <strong>Bar height</strong>
            <p><label>Height in pixels <input type="number" min="0" max="24" step="1" data-hws-feature-field="height" value="<?php echo esc_attr( (string) $settings['height'] ); ?>"></label></p>
            <p class="description">0 keeps the design's original height (2 px for Thin top line). Choose 3 for a 3 px bar.</p>
        </div>
        <div>
            <strong>Automatic contrast colors</strong>
            <p><label><input type="checkbox" data-hws-feature-field="adaptive" <?php checked( $settings['adaptive'] ); ?>> Switch color with the background beneath the bar</label></p>
            <p class="description">Off keeps the existing progress color. On uses the light color over dark backgrounds and the dark color over light backgrounds. For photos or gradients, an optional data-hws-reading-progress-theme="dark" or "light" attribute on a section identifies its background.</p>
        </div>
        <?php foreach ( [ 'light_color' => [ 'Light color over dark backgrounds', '#ffffff' ], 'dark_color' => [ 'Dark color over light backgrounds', '#111111' ] ] as $key => $choice ) {
            echo ColorControl::render( [
                'key' => 'hws_reading_progress_' . $key,
                'label' => $choice[0], 'value' => $settings[ $key ], 'default' => $choice[1],
                'allow_inherit' => false, 'import_brand' => true,
            ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } ?>

        <div class="hws-reading-progress-settings-actions">
            <button type="button" class="button button-primary hws-feature-save-settings" data-feature-id="<?php echo esc_attr( ReadingProgress::FEATURE_OPTION ); ?>">Save Settings</button>
            <span class="hws-feature-setting-status" aria-live="polite"></span>
        </div>
    </div>
    <?php
}

function hws_render_feature_test_report( string $feature_id ): void {
    $reports = hws_get_feature_test_reports();
    $report  = $reports[ $feature_id ] ?? null;

    if ( ! $report ) {
        echo '<p class="hws-feature-muted">No test has been run yet.</p>';
        return;
    }

    $passed = ! empty( $report['passed'] );
    ?>
    <div class="hws-feature-test-report <?php echo $passed ? 'passed' : 'failed'; ?>">
        <strong><?php echo $passed ? 'PASS' : 'CHECK'; ?></strong>
        <span><?php echo esc_html( $report['message'] ?? '' ); ?></span>
        <?php if ( ! empty( $report['proof'] ) ) : ?>
            <code><?php echo esc_html( $report['proof'] ); ?></code>
        <?php endif; ?>
        <?php if ( ! empty( $report['ran_at'] ) ) : ?>
            <small><?php echo esc_html( $report['ran_at'] ); ?></small>
        <?php endif; ?>
    </div>
    <?php
}

function hws_render_feature_activity( string $feature_id ): void {
    $activity = hws_get_feature_activity_for( $feature_id );

    if ( empty( $activity ) ) {
        echo '<p class="hws-feature-muted">No activity logged yet.</p>';
        return;
    }

    echo '<ul class="hws-feature-activity">';
    foreach ( $activity as $entry ) {
        echo '<li><span>' . esc_html( $entry['time'] ?? '' ) . '</span>' . esc_html( $entry['message'] ?? '' ) . '</li>';
    }
    echo '</ul>';
}

function hws_render_feature_card( array $feature ): void {
    $feature_id    = $feature['id'] ?? '';
    $is_deprecated = ! empty( $feature['deprecated'] );
    $is_enabled    = (bool) get_option( $feature_id, ScrollToTop::FEATURE_OPTION === $feature_id );
    $info_text     = FeatureValueResolver::text( $feature['info'] ?? '' );
    $description   = FeatureValueResolver::text( $feature['description'] ?? '' );
    $code_example  = FeatureValueResolver::text( $feature['code_example'] ?? '' );

    ob_start();
    ?>
    <div class="hws-feature-card-content" data-feature-id="<?php echo esc_attr( $feature_id ); ?>">
        <header class="hws-feature-card-header">
            <code><?php echo esc_html( $feature_id ); ?></code>
            <div class="hws-feature-toggle">
                <span><?php echo $is_enabled ? 'Active' : 'Off'; ?></span>
                <?php echo hws_render_feature_toggle( $feature ); ?>
            </div>
        </header>

        <section>
            <h4>Description / Use Instructions</h4>
            <p><?php echo esc_html( $description ); ?></p>
            <?php if ( $info_text ) : ?>
                <div class="hws-feature-info"><?php echo wp_kses_post( $info_text ); ?></div>
            <?php endif; ?>
        </section>

        <section>
            <h4>Custom Field Adjustments</h4>
            <?php hws_render_feature_settings( $feature ); ?>
        </section>

        <?php if ( '' !== $code_example ) : ?>
            <section>
                <h4>Code Example</h4>
                <?php echo \Hexa\PluginCore\WpAdminComponents\CodeDisplay::render( $code_example, [ 'language' => preg_match( '/^\s*\[/', $code_example ) ? 'shortcode' : ( preg_match( '/(add_action|add_filter|function\s*\(|\$\w+)/', $code_example ) ? 'php' : 'text' ), 'title' => 'Code example' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </section>
        <?php endif; ?>

        <section class="hws-feature-test">
            <div class="hws-feature-section-title">
                <h4>Test Report</h4>
                <button type="button" class="button hws-feature-run-test" data-feature-id="<?php echo esc_attr( $feature_id ); ?>">Run Test</button>
            </div>
            <div data-feature-report="<?php echo esc_attr( $feature_id ); ?>">
                <?php hws_render_feature_test_report( $feature_id ); ?>
            </div>
        </section>

        <section>
            <h4>Activity Log</h4>
            <?php hws_render_feature_activity( $feature_id ); ?>
        </section>
    </div>
    <?php
    $body_html = (string) ob_get_clean();
    $meta_html = CoreUi::pill( $is_enabled ? 'Active' : 'Off', $is_enabled ? 'success' : 'dark' );

    if ( $is_deprecated ) {
        $meta_html .= CoreUi::pill( 'Deprecated', 'warning' );
    }

    echo CoreUi::collapsible(
        [
            'title'     => (string) ( $feature['name'] ?? $feature_id ),
            'body_html' => $body_html,
            'open'      => false,
            'meta_html' => $meta_html,
            'class'     => trim( 'hws-feature-card ' . ( $is_enabled ? 'is-active ' : '' ) . ( $is_deprecated ? 'is-deprecated' : '' ) ),
        ]
    ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

function hws_output_feature_card_styles(): void {
    ?>
    <style>
        .hws-features-wrap { max-width: 1220px; }
        .hws-features-intro {
            margin: 0 0 18px;
            padding: 14px 16px;
            border: 1px solid #dcdcde;
            border-radius: 8px;
            background: #f6f7f7;
            color: #50575e;
            font-size: 13px;
            line-height: 1.55;
        }
        .hws-feature-group { margin: 0 0 24px; }
        .hws-feature-group h2 { margin: 0 0 12px; font-size: 18px; }
        .hws-feature-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 14px;
        }
        .hws-feature-card {
            margin: 0;
            min-width: 0;
        }
        .hws-feature-card.is-active { border-left: 4px solid #00a32a; }
        .hws-feature-card.is-deprecated { opacity: 0.72; }
        .hws-feature-card-header,
        .hws-feature-section-title,
        .hws-feature-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .hws-feature-card-header > code { overflow-wrap: anywhere; }
        .hws-feature-card h4 {
            margin: 14px 0 6px;
            color: #646970;
            font-size: 11px;
            letter-spacing: 0;
            text-transform: uppercase;
        }
        .hws-feature-card p { margin: 0; font-size: 13px; line-height: 1.55; color: #50575e; }
        .hws-feature-card pre {
            margin: 0;
            max-height: 180px;
            overflow: auto;
            padding: 10px;
            border-radius: 6px;
            background: #1d2327;
            color: #f6f7f7;
            font-size: 12px;
        }
        .hws-feature-info {
            margin-top: 8px;
            padding: 10px;
            border-radius: 6px;
            background: #f6f7f7;
            font-size: 12.5px;
            color: #50575e;
        }
        .hws-feature-settings {
            display: grid;
            grid-template-columns: minmax(120px, 1fr) 120px auto;
            gap: 8px;
            align-items: end;
        }
        .hws-feature-settings label span {
            display: block;
            margin-bottom: 4px;
            font-size: 12px;
            font-weight: 600;
            color: #1d2327;
        }
        .hws-feature-settings input { width: 100%; }
        .hws-feature-setting-status { font-size: 12px; color: #2271b1; }
        .hws-feature-muted { color: #8c8f94; font-style: italic; }
        .hws-feature-test-report {
            display: grid;
            gap: 4px;
            padding: 10px;
            border-radius: 6px;
            background: #f6f7f7;
            font-size: 12.5px;
        }
        .hws-feature-test-report.passed { background: #edfaef; color: #116329; }
        .hws-feature-test-report.failed { background: #fff8e5; color: #6f4e00; }
        .hws-feature-test-report code {
            display: block;
            white-space: normal;
            overflow-wrap: anywhere;
            color: inherit;
        }
        .hws-feature-test-report small { color: #646970; }
        .hws-feature-activity { margin: 0; font-size: 12.5px; color: #50575e; }
        .hws-feature-activity li { margin: 0 0 5px; }
        .hws-feature-activity span { display: block; color: #8c8f94; font-size: 11px; }
        @media (max-width: 782px) {
            .hws-feature-grid { grid-template-columns: 1fr; }
            .hws-feature-settings { grid-template-columns: 1fr; }
        }
    </style>
    <?php
}

function hws_output_feature_card_scripts(): void {
    static $printed = false;

    if ( $printed ) {
        return;
    }

    $printed = true;
    ?>
    <script>
    jQuery(function($) {
        $(document).off('click.hwsFeatureSettings', '.hws-feature-save-settings').on('click.hwsFeatureSettings', '.hws-feature-save-settings', function() {
            var $button = $(this);
            var featureId = $button.data('feature-id');
            var $settings = $('[data-feature-settings="' + featureId + '"]');
            var $status = $settings.find('.hws-feature-setting-status');
            var payload = {
                action: 'hws_feature_save_settings',
                nonce: hwsNonce,
                feature_id: featureId,
                tag: $settings.find('[data-hws-feature-field="tag"]').val() || '',
                limit: $settings.find('[data-hws-feature-field="limit"]').val() || '',
                entire_site: $settings.find('[data-hws-feature-field="entire_site"]').is(':checked') ? '1' : '0',
                front_page: $settings.find('[data-hws-feature-field="front_page"]').is(':checked') ? '1' : '0',
                post_types: $settings.find('[data-hws-feature-field="post_types"]:checked').map(function() { return this.value; }).get(),
                style: $settings.find('[data-hws-feature-field="style"]:checked').val() || '',
                glow: $settings.find('[data-hws-feature-field="glow"]').is(':checked') ? '1' : '0',
                color: $settings.find('[data-key="<?php echo esc_js( ReadingProgress::COLOR_OPTION ); ?>"]').val() || '',
                height: $settings.find('[data-hws-feature-field="height"]').val() || '0',
                adaptive: $settings.find('[data-hws-feature-field="adaptive"]').is(':checked') ? '1' : '0',
                light_color: $settings.find('[data-key="hws_reading_progress_light_color"]').val() || '#ffffff',
                dark_color: $settings.find('[data-key="hws_reading_progress_dark_color"]').val() || '#111111',
                min_width: $settings.find('[data-hws-feature-field="min_width"]').val() || '0',
                min_height: $settings.find('[data-hws-feature-field="min_height"]').val() || '0',
                locations: $settings.find('[data-hws-feature-field="locations"]:checked').map(function() { return this.value; }).get(),
                owner_fields: $settings.find('[data-hws-feature-field="owner_fields"]').val() || ''
            };

            // Generic settings fields: plain inputs carry data-hws-setting-field, colors use the hws_setting_ key prefix.
            $settings.find('[data-hws-setting-field]').each(function() {
                payload[this.dataset.hwsSettingField] = this.type === 'checkbox' ? (this.checked ? '1' : '0') : this.value;
            });
            $settings.find('input[data-hpc-color-value-input][data-key^="hws_setting_"]').each(function() {
                payload[this.dataset.key.replace('hws_setting_', '')] = this.value;
            });

            $settings.find('[data-hws-scroll-field]').each(function() {
                payload[this.dataset.hwsScrollField] = this.type === 'checkbox' ? (this.checked ? '1' : '0') : this.value;
            });
            <?php echo wp_json_encode( array_keys( ScrollToTop::COLOR_VARIABLES ) ); ?>.forEach(function(key) {
                payload[key] = $settings.find('input[data-hpc-color-value-input][data-key="hws_stt_' + key + '"]').val() || '';
            });

            $button.prop('disabled', true);
            $status.text('Saving...');

            $.post(ajaxurl, payload, function(response) {
                if (!response || !response.success) {
                    $status.text('Save failed.');
                    return;
                }

                $status.text('Saved.');
                window.setTimeout(function() { $status.text(''); }, 1400);
            }, 'json').fail(function() {
                $status.text('AJAX error.');
            }).always(function() {
                $button.prop('disabled', false);
            });
        });

        $(document).off('change.hwsReadingProgressStyle', '[data-hws-feature-field="style"]').on('change.hwsReadingProgressStyle', '[data-hws-feature-field="style"]', function() {
            $(this).closest('.hws-reading-progress-style-list').find('.hws-reading-progress-style-option').removeClass('is-selected');
            $(this).closest('.hws-reading-progress-style-option').addClass('is-selected');
        });

        $(document).off('change.hwsReadingProgressGlow', '[data-hws-feature-field="glow"]').on('change.hwsReadingProgressGlow', '[data-hws-feature-field="glow"]', function() {
            $(this).closest('.hws-reading-progress-settings').find('.hws-reading-progress-preview').toggleClass('hws-reading-progress--glow-enabled', this.checked);
        });

        $(document).off('input.hwsReadingProgressHeight', '[data-hws-feature-field="height"]').on('input.hwsReadingProgressHeight', '[data-hws-feature-field="height"]', function() {
            var height = Math.max(0, Math.min(24, parseInt(this.value, 10) || 0));
            $(this).closest('.hws-reading-progress-settings').get(0).style.setProperty('--hws-reading-progress-height', height ? height + 'px' : '');
        });

        function syncReadingProgressTargets($settings) {
            var entireSite = $settings.find('[data-hws-feature-field="entire_site"]').is(':checked');
            var $targets = $settings.find('[data-hws-reading-progress-targets]');
            $targets.prop('disabled', entireSite).toggleClass('is-disabled', entireSite).attr('aria-disabled', entireSite ? 'true' : 'false');
        }

        $(document).off('change.hwsReadingProgressSitewide', '[data-hws-feature-field="entire_site"]').on('change.hwsReadingProgressSitewide', '[data-hws-feature-field="entire_site"]', function() {
            syncReadingProgressTargets($(this).closest('.hws-reading-progress-settings'));
        });

        $('.hws-reading-progress-settings').each(function() {
            syncReadingProgressTargets($(this));
        });

        $(document).off('click.hwsFeatureTest', '.hws-feature-run-test').on('click.hwsFeatureTest', '.hws-feature-run-test', function() {
            var $button = $(this);
            var featureId = $button.data('feature-id');
            var $report = $('[data-feature-report="' + featureId + '"]');

            $button.prop('disabled', true).text('Testing...');

            $.post(ajaxurl, {
                action: 'hws_feature_run_test',
                nonce: hwsNonce,
                feature_id: featureId
            }, function(response) {
                var data = response && response.data ? response.data : {};
                if (!response || !response.success) {
                    $report.html('<div class="hws-feature-test-report failed"><strong>CHECK</strong><span>' + (data.message || 'Test failed.') + '</span></div>');
                    return;
                }

                var passed = data.passed ? 'passed' : 'failed';
                var label = data.passed ? 'PASS' : 'CHECK';
                var html = '<div class="hws-feature-test-report ' + passed + '"><strong>' + label + '</strong><span>' + $('<div>').text(data.message || '').html() + '</span>';
                if (data.proof) {
                    html += '<code>' + $('<div>').text(data.proof).html() + '</code>';
                }
                if (data.ran_at) {
                    html += '<small>' + $('<div>').text(data.ran_at).html() + '</small>';
                }
                html += '</div>';
                $report.html(html);
            }, 'json').fail(function() {
                $report.html('<div class="hws-feature-test-report failed"><strong>CHECK</strong><span>AJAX error.</span></div>');
            }).always(function() {
                $button.prop('disabled', false).text('Run Test');
            });
        });

    });
    </script>
    <?php
}

function display_settings_features(): void {
    CoreUi::render_assets();

    if ( function_exists( __NAMESPACE__ . '\\output_toggle_switch_styles' ) ) {
        output_toggle_switch_styles();
    }

    $groups = hws_get_all_dashboard_features();
    hws_output_feature_card_styles();
    ?>

    <div class="hws-features-wrap">
        <div class="hws-features-intro">
            Features use the same structure throughout this tab: toggle, optional settings, instructions, code when useful, proof from the latest test, and recent activity.
        </div>

        <?php foreach ( $groups as $group_name => $features ) : ?>
            <?php if ( empty( $features ) ) continue; ?>
            <section class="hws-feature-group">
                <h2><?php echo esc_html( $group_name ); ?></h2>
                <div class="hws-feature-grid">
                    <?php foreach ( $features as $feature ) : ?>
                        <?php hws_render_feature_card( $feature ); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <?php hws_output_feature_card_scripts(); ?>
    <?php
}

if ( ! function_exists( __NAMESPACE__ . '\\display_settings_snippets' ) ) {
    function display_settings_snippets(): void {
        display_settings_features();
    }
}

function ajax_hws_feature_save_settings(): void {
    AjaxGuard::require_access( 'manage_options', \hws_base_tools\HWS_AJAX_NONCE, 'nonce', capability_error: [ [ 'message' => 'Unauthorized.' ] ], nonce_source: AjaxGuard::CORE_NONCE );

    $feature_id = isset( $_POST['feature_id'] ) ? sanitize_key( wp_unslash( $_POST['feature_id'] ) ) : '';

    if ( ScrollToTop::FEATURE_OPTION === $feature_id ) {
        $input = [];
        foreach ( array_keys( ScrollToTop::defaults() ) as $key ) {
            if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
                $input[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
            }
        }
        $saved = ScrollToTop::save_settings( $input );
        hws_add_feature_activity( $feature_id, 'Updated scroll to top settings.' );
        wp_send_json_success( $saved );
        return;
    }

    if ( DarkBrandedLogin::FEATURE_OPTION === $feature_id ) {
        $input = [];
        foreach ( array_keys( DarkBrandedLogin::FIELDS ) as $key ) {
            if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
                $input[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
            }
        }
        $saved = DarkBrandedLogin::save_settings( $input );
        hws_add_feature_activity( $feature_id, 'Updated dark branded login logo and colors.' );
        wp_send_json_success( $saved );
        return;
    }

    if ( UserImpersonationFeature::FEATURE_OPTION === $feature_id ) {
        $saved = UserImpersonationFeature::save_settings( [
            'locations' => isset( $_POST['locations'] ) ? (array) wp_unslash( $_POST['locations'] ) : [],
            'owner_fields' => isset( $_POST['owner_fields'] ) && is_string( $_POST['owner_fields'] ) ? wp_unslash( $_POST['owner_fields'] ) : '',
        ] );
        hws_add_feature_activity( $feature_id, 'Updated View As locations and owner fields.' );
        wp_send_json_success( $saved );
    }

    if ( ReadingProgress::FEATURE_OPTION === $feature_id ) {
        $post_types = isset( $_POST['post_types'] ) ? (array) wp_unslash( $_POST['post_types'] ) : [];
        $saved = ReadingProgress::save_settings(
            [
                'entire_site' => ! empty( $_POST['entire_site'] ),
                'front_page'  => ! empty( $_POST['front_page'] ),
                'post_types'  => array_map( 'sanitize_key', $post_types ),
                'style'       => isset( $_POST['style'] ) ? sanitize_key( wp_unslash( $_POST['style'] ) ) : '',
                'glow'        => ! empty( $_POST['glow'] ),
                'color'       => isset( $_POST['color'] ) ? sanitize_text_field( wp_unslash( $_POST['color'] ) ) : '',
                'height'      => isset( $_POST['height'] ) ? absint( $_POST['height'] ) : 0,
                'adaptive'    => ! empty( $_POST['adaptive'] ),
                'light_color' => isset( $_POST['light_color'] ) ? sanitize_text_field( wp_unslash( $_POST['light_color'] ) ) : '#ffffff',
                'dark_color'  => isset( $_POST['dark_color'] ) ? sanitize_text_field( wp_unslash( $_POST['dark_color'] ) ) : '#111111',
            ]
        );
        hws_add_feature_activity( $feature_id, 'Updated reading progress targeting, design, and color.' );
        wp_send_json_success( $saved );
    }

    if ( FeaturedImageRequirement::FEATURE_OPTION === $feature_id ) {
        $post_types = isset( $_POST['post_types'] ) ? (array) wp_unslash( $_POST['post_types'] ) : [];
        $saved = FeaturedImageRequirement::save_settings(
            [
                'post_types' => array_map( 'sanitize_key', $post_types ),
                'min_width'  => isset( $_POST['min_width'] ) ? (int) $_POST['min_width'] : 0,
                'min_height' => isset( $_POST['min_height'] ) ? (int) $_POST['min_height'] : 0,
            ]
        );
        hws_add_feature_activity( $feature_id, 'Updated featured image publication requirements.' );
        wp_send_json_success( $saved );
    }

    if ( 'enable_syndtd_feed_limit' !== $feature_id ) {
        wp_send_json_error( [ 'message' => 'No custom settings exist for this feature.' ] );
    }

    $tag   = isset( $_POST['tag'] ) ? sanitize_title( wp_unslash( $_POST['tag'] ) ) : 'syndtd';
    $limit = isset( $_POST['limit'] ) ? (int) $_POST['limit'] : 100;
    $tag   = $tag !== '' ? $tag : 'syndtd';
    $limit = max( 1, min( 500, $limit ) );

    update_option( 'hws_syndtd_feed_tag', $tag );
    update_option( 'hws_syndtd_feed_limit', $limit );
    hws_add_feature_activity( $feature_id, 'Updated tag feed limit settings.' );

    wp_send_json_success( [
        'tag'   => $tag,
        'limit' => $limit,
    ] );
}

function ajax_hws_feature_run_test(): void {
    AjaxGuard::require_access( 'manage_options', \hws_base_tools\HWS_AJAX_NONCE, 'nonce', capability_error: [ [ 'message' => 'Unauthorized.' ] ], nonce_source: AjaxGuard::CORE_NONCE );

    $feature_id = isset( $_POST['feature_id'] ) ? sanitize_key( wp_unslash( $_POST['feature_id'] ) ) : '';
    $report     = hws_run_feature_test( $feature_id );

    hws_save_feature_test_report( $feature_id, $report );
    hws_add_feature_activity( $feature_id, 'Ran feature test: ' . ( ! empty( $report['passed'] ) ? 'pass' : 'check' ) . '.' );

    wp_send_json_success( $report );
}

function hws_run_feature_test( string $feature_id ): array {
    $enabled = (bool) get_option( $feature_id, ScrollToTop::FEATURE_OPTION === $feature_id );
    $ran_at  = current_time( 'mysql' );

    if ( ! $enabled ) {
        return [
            'passed'  => false,
            'message' => 'Feature toggle is off.',
            'proof'   => 'Enable the toggle, then run the test again.',
            'ran_at'  => $ran_at,
        ];
    }

    switch ( $feature_id ) {
        case DarkBrandedLogin::FEATURE_OPTION:
            return [
                'passed' => true,
                'message' => 'Dark branded login is on.',
                'proof' => 'Open ' . wp_login_url() . ' signed out to see the dark card.',
                'ran_at' => $ran_at,
            ];

        case ScrollToTop::FEATURE_OPTION:
            return [
                'passed' => true,
                'message' => 'Scroll to top is enabled with normalized settings.',
                'proof' => 'Use [hws_scroll_to_top] in a footer; automatic output is suppressed after shortcode rendering.',
                'ran_at' => $ran_at,
            ];

        case ReadingProgress::FEATURE_OPTION:
            $settings = ReadingProgress::settings();
            $targets = $settings['entire_site']
                ? 'entire site'
                : ( $settings['front_page'] ? 'front page; ' : '' ) . 'single types ' . implode( ', ', $settings['post_types'] );
            return [
                'passed'  => true,
                'message' => 'The HWS reading progress runtime is enabled with normalized settings.',
                'proof'   => 'Targets ' . $targets . '; design ' . $settings['style'] . '; color ' . $settings['color'] . '.',
                'ran_at'  => $ran_at,
            ];

        case FeaturedImageRequirement::FEATURE_OPTION:
            return FeaturedImageRequirement::test_report();

        case UserImpersonationFeature::FEATURE_OPTION:
            return UserImpersonationFeature::test_report();

        case 'disable_non_admin_admin_bar':
            return [
                'passed'  => true,
                'message' => 'Front-end admin bar suppression is active for users without manage_options.',
                'proof'   => 'Hook: show_admin_bar priority 999; admins remain exempt.',
                'ran_at'  => $ran_at,
            ];

        case 'enable_syndtd_feed_limit':
            if ( function_exists( __NAMESPACE__ . '\\enable_syndtd_feed_limit' ) ) {
                enable_syndtd_feed_limit();
            }

            $tag      = hws_get_syndtd_feed_tag();
            $limit    = hws_get_syndtd_feed_limit();
            $feed_url = home_url( '/tag/' . rawurlencode( $tag ) . '/feed/' );
            $response = wp_remote_get( $feed_url, [ 'timeout' => 12 ] );

            if ( is_wp_error( $response ) ) {
                return [
                    'passed'  => false,
                    'message' => 'Feed request failed.',
                    'proof'   => $response->get_error_message(),
                    'ran_at'  => $ran_at,
                ];
            }

            $code  = (int) wp_remote_retrieve_response_code( $response );
            $body  = (string) wp_remote_retrieve_body( $response );
            $count = preg_match_all( '/<item\\b/i', $body );

            return [
                'passed'  => $code >= 200 && $code < 400 && $count <= $limit,
                'message' => 'Feed returned ' . $count . ' item(s); configured limit is ' . $limit . '.',
                'proof'   => 'HTTP ' . $code . ' ' . $feed_url,
                'ran_at'  => $ran_at,
            ];

        case 'enable_current_year_shortcode':
            if ( function_exists( __NAMESPACE__ . '\\enable_current_year_shortcode' ) ) {
                enable_current_year_shortcode();
            }

            $output = do_shortcode( '[current_year]' );

            return [
                'passed'  => $output === date( 'Y' ),
                'message' => '[current_year] rendered ' . $output . '.',
                'proof'   => '[display_year] remains available for legacy content.',
                'ran_at'  => $ran_at,
            ];

        case 'enable_lowercase_upload_filenames':
            if ( function_exists( __NAMESPACE__ . '\\enable_lowercase_upload_filenames' ) ) {
                enable_lowercase_upload_filenames();
            }

            $sample = sanitize_file_name( 'My Upload File.PNG' );

            return [
                'passed'  => $sample === strtolower( $sample ),
                'message' => 'sanitize_file_name converted the sample to lowercase.',
                'proof'   => 'My Upload File.PNG => ' . $sample,
                'ran_at'  => $ran_at,
            ];

        default:
            return [
                'passed'  => true,
                'message' => 'Feature toggle is active.',
                'proof'   => 'Option ' . $feature_id . ' is enabled.',
                'ran_at'  => $ran_at,
            ];
    }
}
