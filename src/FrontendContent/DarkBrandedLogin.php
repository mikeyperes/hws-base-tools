<?php

namespace HWS\BaseTools\FrontendContent;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\LoginScreens\LoginStyles;
use Hexa\PluginCore\LoginScreens\LoginTheme;
use Hexa\PluginCore\LoginScreens\WpLoginScreen;
use Hexa\PluginCore\WpAdminComponents\ColorControl;

defined( 'ABSPATH' ) || exit;

/** "Dark branded login": dresses the WordPress login screen (and the masked login) in Hexa WP Core's dark sign-in card. Off by default. */
final class DarkBrandedLogin implements ModuleInterface {
    public const FEATURE_OPTION = 'hws_base_tools_dark_login_enabled';
    /** Saved brand fields, edited here and stored by Core so plugin sign-in pages share them. */
    public const FIELDS = [ 'logo' => 'Logo URL', 'accent' => 'Accent color', 'background' => 'Page background' ];

    /** Add the login-screen hooks while the switch is on; plugins_loaded runs before the masked login serves wp-login.php. */
    public function register(): void {
        if ( self::enabled() ) {
            ( new WpLoginScreen( LoginTheme::saved() ) )->register();
        }
    }

    /** Whether the switch is on for this site. */
    public static function enabled(): bool {
        return filter_var( get_option( self::FEATURE_OPTION, false ), FILTER_VALIDATE_BOOLEAN );
    }

    /** Store the brand through Core and return what was saved. */
    public static function save_settings( array $input ): array {
        return LoginTheme::save( array_intersect_key( $input, self::FIELDS ) )->to_array();
    }

    /** The Features tab card for this switch. */
    public static function definition(): array {
        return [
            'id' => self::FEATURE_OPTION, 'name' => 'Dark branded login', 'default' => false,
            'description' => 'Shows the WordPress login screen (including the masked login address) as one dark, centered card with the site logo, an accent color and a page background. Off by default.',
            'info' => 'Covers sign-in, wrong-password errors, "logged out" and the lost and reset password screens. The same logo and colors brand plugin sign-in pages built on Hexa WP Core.',
            'function' => '', 'scope_admin_only' => false,
            'code_example' => 'No shortcode needed. Configure it in HWS Base Tools → Features.',
        ];
    }

    /** Settings: logo URL, accent and background, with a real sample drawn by the same stylesheet. */
    public static function render_settings(): void {
        $theme = LoginTheme::saved();
        $saved = $theme->to_array();
        echo '<div data-feature-settings="' . esc_attr( self::FEATURE_OPTION ) . '" style="display:grid;gap:14px">';
        echo '<div><label><strong style="display:block">' . esc_html( self::FIELDS['logo'] ) . '</strong>'
            . '<input type="url" class="regular-text" data-hws-setting-field="logo" value="' . esc_attr( $saved['logo'] ) . '" placeholder="' . esc_attr( (string) get_site_icon_url( 256 ) ) . '"></label>'
            . '<p class="description">Empty uses the Site Icon. A light logo reads best on the dark card.</p></div>';
        foreach ( [ 'accent' => LoginTheme::DEFAULT_ACCENT, 'background' => LoginTheme::DEFAULT_BACKGROUND ] as $key => $default ) {
            echo '<div><strong style="display:block">' . esc_html( self::FIELDS[ $key ] ) . '</strong>' . ColorControl::render( [
                'key' => 'hws_setting_' . $key, 'label' => self::FIELDS[ $key ], 'value' => $saved[ $key ], 'default' => $default,
            ] ) . '</div>';
        }
        echo '<div><strong style="display:block;margin-bottom:8px">Sample</strong>' . self::sample( $theme ) . '</div>';
        echo '<button type="button" class="button button-primary hws-feature-save-settings" data-feature-id="' . esc_attr( self::FEATURE_OPTION ) . '">Save Settings</button><span class="hws-feature-setting-status" aria-live="polite"></span></div>';
    }

    /** A static sample of the login card, drawn with the login screen's own stylesheet on its own background. */
    private static function sample( LoginTheme $theme ): string {
        // The screen stylesheet is scoped to body.login; the sample reuses it by carrying the same classes on a wrapper.
        $css = str_replace( 'body.login.hx-login-screen', '.hws-dark-login-sample.login.hx-login-screen', LoginStyles::screen() );
        return '<style>' . $css . '.hws-dark-login-sample.login.hx-login-screen{min-height:0;padding:40px 16px 72px;border-radius:8px}</style>'
            . '<div class="hws-dark-login-sample login hx-login-screen" style="' . esc_attr( $theme->variables() ) . '"><div id="login">'
            . '<h1 class="wp-login-logo"><a href="#" tabindex="-1">' . esc_html( (string) get_bloginfo( 'name' ) ) . '</a></h1>'
            . '<div class="hx-login-head"><h2 class="hx-login-title">Sign in</h2><p class="hx-login-sub">' . esc_html( sprintf( 'Welcome back to %s', get_bloginfo( 'name' ) ) ) . '</p></div>'
            . '<div id="login_error" class="notice notice-error"><p>Sample error: the password you entered is incorrect.</p></div>'
            . '<form onsubmit="return false"><p><label>Username or Email Address</label><input type="text" value="host@example.com" readonly></p>'
            . '<p><label>Password</label><input type="password" value="password" readonly></p>'
            . '<p class="forgetmenot"><input type="checkbox" checked disabled><label>Remember Me</label></p>'
            . '<p class="submit"><input type="submit" value="Log In" disabled></p></form>'
            . '<p id="nav"><a href="#" tabindex="-1">Lost your password?</a></p>'
            . '<p id="backtoblog"><a href="#" tabindex="-1">' . esc_html( sprintf( 'Back to %s', get_bloginfo( 'name' ) ) ) . '</a></p></div></div>';
    }
}
