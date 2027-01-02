<?php
/**
 * Admin Enqueues
 *
 * @package     Cooked
 * @subpackage  Enqueues
 * @since       1.0.0
 */

namespace Cooked\Frontend;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cooked_Post_Types Class
 *
 * This class handles the post type creation.
 *
 * @since 1.0.0
 */
class Enqueues {

    /**
     * Registers the front-end asset hooks.
     */
    public function __construct() {
        add_action( 'wp_enqueue_scripts', [ &$this, 'enqueues' ], 10, 1 );
        add_action( 'wp_enqueue_scripts', [ &$this, 'css_colors' ], 11 );
        add_action( 'wp_enqueue_scripts', [ &$this, 'register_legacy_handles' ] );
        add_action( 'wp_footer', [ &$this, 'footer_enqueues' ] );

        // Runs before the template prints <html>, so the static dark-mode CSS can key off it.
        add_filter( 'language_attributes', [ &$this, 'dark_mode_language_attributes' ] );
    }

    /**
     * Loads Cooked's front-end styles and scripts.
     *
     * @return void
     */
    public function enqueues() {
        global $_cooked_settings;

        $browse_page_id      = \Cooked_Multilingual::get_browse_page_id();
        $browse_page         = $browse_page_id ? get_post( $browse_page_id ) : null;
        $browse_recipes_slug = ! empty( $browse_page ) ? $browse_page->post_name : '';

        // Get the full browse page URL (includes language prefix when using Polylang/WPML).
        $browse_page_url = $browse_page_id ? (string) get_permalink( $browse_page_id ) : get_site_url();

        $cooked_js_vars = [
            'ajax_url'                   => admin_url( 'admin-ajax.php' ),
            'blog_id'                    => get_current_blog_id(),
            /**
             * Filters how long the browser remembers ticked ingredients and steps, in hours since the last one.
             *
             * @since 2.0.0
             * @param int $hours Default 48.
             */
            'progress_hours'             => (float) apply_filters( 'cooked_progress_hours', 48 ),
            'timer_sound'                => apply_filters( 'cooked_timer_sound_mp3', COOKED_URL . 'assets/audio/ding.mp3' ),
            'permalink_structure'        => get_option( 'permalink_structure' ),
            'site_url'                   => get_site_url(),
            'browse_page'                => $browse_page_id,
            'browse_page_url'            => untrailingslashit( $browse_page_url ),
            'is_browse_page'             => $browse_page_id && get_queried_object_id() === $browse_page_id,
            'page_url'                   => self::list_page_url(),
            'front_page'                 => get_option( 'page_on_front' ),
            'browse_recipes_slug'        => $browse_recipes_slug,
            'recipe_category_slug'       => ! isset( $_cooked_settings['recipe_category_permalink'] ) ? 'recipe-category' : $_cooked_settings['recipe_category_permalink'],
            'recipe_cooking_method_slug' => ! isset( $_cooked_settings['recipe_cooking_method_permalink'] ) ? 'cooking-method' : $_cooked_settings['recipe_cooking_method_permalink'],
            'recipe_cuisine_slug'        => ! isset( $_cooked_settings['recipe_cuisine_permalink'] ) ? 'cuisine' : $_cooked_settings['recipe_cuisine_permalink'],
            'recipe_tags_slug'           => ! isset( $_cooked_settings['recipe_tag_permalink'] ) ? 'recipe-tag' : $_cooked_settings['recipe_tag_permalink'],
            'recipe_diet_slug'           => ! isset( $_cooked_settings['recipe_diet_permalink'] ) ? 'diet' : $_cooked_settings['recipe_diet_permalink'],
        ];

        $cooked_i18n_js_vars = [
            'i18n_timer'               => __( 'Timer', 'cooked' ),
            'i18n_timer_pause'         => __( 'Pause timer', 'cooked' ),
            'i18n_timer_play'          => __( 'Resume timer', 'cooked' ),
            'i18n_timer_reset'         => __( 'Restart timer', 'cooked' ),
            'i18n_timer_close'         => __( 'Close timer', 'cooked' ),
            'i18n_browse_loading'      => __( 'Loading recipes…', 'cooked' ),
            'i18n_browse_results_one'  => __( '1 recipe found.', 'cooked' ),
            /* translators: %s: number of recipes found. */
            'i18n_browse_results_many' => __( '%s recipes found.', 'cooked' ),
            'i18n_browse_no_results'   => __( 'No recipes found.', 'cooked' ),
        ];

        $min = COOKED_DEV ? '' : '.min';

        self::enqueue_styles();

        wp_register_style( 'cooked-tom-select', COOKED_URL . 'assets/vendor/tom-select/tom-select.default' . $min . '.css', [], '2.6.2' );
        wp_register_script( 'cooked-tom-select', COOKED_URL . 'assets/vendor/tom-select/tom-select.complete' . $min . '.js', [], '2.6.2', true );

        $load_tom_select = $browse_page_id && is_page( absint( $browse_page_id ) );

        if ( ! $load_tom_select && is_singular() ) {
            $queried_post = get_queried_object();

            if ( $queried_post instanceof \WP_Post ) {
                foreach ( [ 'browse', 'search' ] as $name ) {
                    $load_tom_select = $load_tom_select || has_shortcode( $queried_post->post_content, 'cooked-' . $name ) || has_block( 'cooked/' . $name, $queried_post );
                }
            }
        }

        if ( $load_tom_select ) {
            wp_enqueue_style( 'cooked-tom-select' );
            wp_enqueue_script( 'cooked-tom-select' );
        }

        wp_register_style( 'cooked-photoswipe', COOKED_URL . 'assets/vendor/photoswipe/photoswipe.css', [], '5.4.4' );
        wp_register_script( 'cooked-photoswipe', COOKED_URL . 'assets/vendor/photoswipe/photoswipe.umd.min.js', [], '5.4.4', true );
        wp_register_script( 'cooked-photoswipe-lightbox', COOKED_URL . 'assets/vendor/photoswipe/photoswipe-lightbox.umd.min.js', [ 'cooked-photoswipe' ], '5.4.4', true );
        wp_register_script( 'cooked-gallery', COOKED_URL . 'assets/js/cooked-gallery.js', [ 'cooked-photoswipe-lightbox' ], COOKED_VERSION, true );
        wp_register_script( 'cooked-timer', COOKED_URL . 'assets/vendor/jquery-simple-timer/jquery.simple.timer' . $min . '.js', [ 'jquery' ], COOKED_VERSION, true ); // Modified copy of 0.0.5.
        wp_register_script( 'cooked-nosleep', COOKED_URL . 'assets/vendor/nosleep/NoSleep' . $min . '.js', [], '0.12.0', true );

        // Compatibility with the Bridge Theme.
        if ( ! defined( 'QODE_ROOT' ) ) {
            wp_register_script( 'cooked-appear', COOKED_URL . 'assets/vendor/jquery-appear/jquery.appear' . $min . '.js', [ 'jquery' ], '0.3.6', true );
        }

        wp_enqueue_script( 'wp-sanitize' );
        wp_register_script( 'cooked-functions', COOKED_URL . 'assets/js/cooked-functions' . $min . '.js', [ 'jquery', 'wp-sanitize' ], COOKED_VERSION, true );
        wp_localize_script( 'cooked-functions', 'cooked_functions_i18n_js_vars', $cooked_i18n_js_vars );
        wp_add_inline_script( 'cooked-functions', 'const cooked_functions_js_vars = ' . wp_json_encode( $cooked_js_vars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

    /**
     * Registers the 1.x front-end handles as aliases of their replacements, so assets that
     * list them as a dependency still load. They do not provide the old libraries' APIs.
     *
     * @since 2.0.0
     * @deprecated 2.0.0 Depend on cooked-essentials, cooked-photoswipe or cooked-gallery instead.
     * @return void
     */
    public function register_legacy_handles() {
        wp_register_style( 'cooked-icons', false, [ 'cooked-essentials' ], COOKED_VERSION );
        wp_register_style( 'cooked-fotorama', false, [ 'cooked-photoswipe' ], COOKED_VERSION );
        wp_register_script( 'cooked-fotorama', false, [ 'cooked-gallery' ], COOKED_VERSION, true );
    }

    /**
     * Loads the static colour stylesheet and prints the configured colours as CSS variables.
     *
     * @return void
     */
    public function css_colors() {
        if ( \Cooked_Recipes::is_print_request() ) {
            return;
        }

        self::enqueue_colors();
    }

    /**
     * Loads the recipe styles, on the front end and in the block editor.
     *
     * @since 2.0.0
     * @return void
     */
    public static function enqueue_styles() {
        wp_enqueue_style( 'cooked-essentials', COOKED_URL . 'assets/css/essentials.min.css', [], COOKED_VERSION );
        wp_enqueue_style( 'cooked-styling', COOKED_URL . 'assets/css/style.min.css', [ 'cooked-essentials' ], COOKED_VERSION );
    }

    /**
     * Loads the colour stylesheet with the configured colours, on the front end and in the block editor.
     *
     * @since 2.0.0
     * @return void
     */
    public static function enqueue_colors() {
        self::enqueue_colors_style( 'cooked-colors', COOKED_DIR . 'assets/css/colors.min.css', COOKED_URL . 'assets/css/colors.min.css', [ 'cooked-styling' ], COOKED_VERSION );

        $settings = \Cooked_Settings::get();
        wp_add_inline_style( 'cooked-colors', self::get_colors_css( $settings ) );

        // Basil's Base Text Size is the site owner's choice, so Cooked follows it, also below 16px.
        if ( defined( 'BX_THEME_SLUG' ) && 'basil' === BX_THEME_SLUG ) {
            wp_add_inline_style( 'cooked-colors', ':root{--cooked-unit:1rem;}' );
        }
    }

    /**
     * Links a colour stylesheet, or prints it inline when the site has its own dark theme selector.
     *
     * @since 2.0.0
     * @param string   $handle  Style handle.
     * @param string   $file    Path to the stylesheet.
     * @param string   $url     URL of the stylesheet.
     * @param string[] $deps    Handles it depends on.
     * @param string   $version Version.
     * @return void
     */
    public static function enqueue_colors_style( $handle, $file, $url, $deps, $version ) {
        $css = self::custom_dark_theme_css( $file );

        if ( '' === $css ) {
            wp_enqueue_style( $handle, $url, $deps, $version );
            return;
        }

        wp_register_style( $handle, false, $deps, $version );
        wp_enqueue_style( $handle );
        wp_add_inline_style( $handle, $css );
    }

    /**
     * A colour stylesheet that uses the site's own dark theme selector, or '' when the file can be
     * used as it is.
     *
     * @param string $file Path to the stylesheet.
     * @return string
     */
    private static function custom_dark_theme_css( $file ) {
        $settings = \Cooked_Settings::get();

        if ( 'auto' !== \Cooked_Settings::normalize_dark_mode( isset( $settings['dark_mode'] ) ? $settings['dark_mode'] : 'off' ) ) {
            return '';
        }

        /**
         * Filters the CSS selector that matches while the theme is dark, for Dark Mode "Auto".
         *
         * @since 1.16.0
         * @param string $scope A selector for <html>, <body> or a wrapper, such as '.is-dark-theme'.
         *                      Empty turns dark mode off.
         */
        $scope = apply_filters( 'cooked_dark_mode_auto_scope', '[data-theme="dark"]' );
        $scope = is_string( $scope ) ? trim( $scope ) : '';

        if ( '[data-theme="dark"]' === $scope || false !== strpbrk( $scope, '{}<' ) ) {
            return '';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
        $css = is_readable( $file ) ? (string) file_get_contents( $file ) : '';

        // An empty :is() matches nothing.
        return str_replace( '[data-theme=dark]', ':is(' . $scope . ')', $css );
    }

    /**
     * The configured colours as CSS custom properties.
     *
     * @param array<string, mixed> $settings Cooked settings.
     * @return string
     */
    public static function get_colors_css( $settings ) {
        $main_color       = isset( $settings['main_color'] ) && is_string( $settings['main_color'] ) ? sanitize_hex_color( $settings['main_color'] ) : '';
        $main_color_hover = isset( $settings['main_color_hover'] ) && is_string( $settings['main_color_hover'] ) ? sanitize_hex_color( $settings['main_color_hover'] ) : '';

        if ( ! $main_color ) {
            $main_color = '#16a780';
        }

        if ( ! $main_color_hover ) {
            $main_color_hover = '#1b9371';
        }

        $accessible_color       = \Cooked_Functions::accessible_color( $main_color );
        $accessible_color_hover = \Cooked_Functions::accessible_color( $main_color_hover, 5.5 );

        $colors = [
            '--cooked-main-color'          => $accessible_color,
            '--cooked-main-color-hover'    => $accessible_color_hover,
            '--cooked-main-color-ring'     => $main_color,
            '--cooked-color-accent'        => $main_color,
            // 5.6 on white leaves 4.5 on the soft tint.
            '--cooked-color-accent-strong' => \Cooked_Functions::accessible_color( $main_color, 5.6 ),
            '--cooked-color-accent-fill'   => $accessible_color,
            '--cooked-color-accent-hover'  => $accessible_color_hover,
            '--cooked-color-accent-active' => \Cooked_Functions::accessible_color( $main_color_hover, 7 ),
            '--cooked-color-accent-soft'   => 'color-mix(in srgb, ' . $main_color . ' 12%, #fff)',
        ];

        $css = ':root{';
        foreach ( $colors as $name => $value ) {
            $css .= $name . ':' . esc_html( $value ) . ';';
        }

        return $css . '}';
    }

    /**
     * Formerly added the responsive inline styles. They are now in the static stylesheet.
     *
     * @deprecated 2.0.0
     * @return void
     */
    public function css_responsive() {
        _deprecated_function( 'Cooked_Enqueues::css_responsive', '2.0.0' );
    }

    /**
     * Renders a PHP stylesheet and returns it compressed.
     *
     * @deprecated 2.0.0 Cooked's styles are static CSS.
     * @param string|false $file Path to the PHP stylesheet.
     * @return string|null
     */
    public static function get_dynamic_css( $file = false ) {
        _deprecated_function( 'Cooked_Enqueues::get_dynamic_css', '2.0.0' );

        if ( ! $file || ! file_exists( $file ) ) {
            return null;
        }

        ob_start();
        include $file;

        return self::strip_css_whitespace( (string) ob_get_clean() );
    }

    /**
     * Removes line breaks, tabs and double spaces from CSS.
     *
     * @deprecated 2.0.0
     * @param string $css CSS.
     * @return string
     */
    public static function compress_css( $css ) {
        _deprecated_function( 'Cooked_Enqueues::compress_css', '2.0.0' );

        return self::strip_css_whitespace( $css );
    }

    /**
     * The URL that reloads a recipe list on the current post or page, or '' elsewhere.
     *
     * @return string
     */
    public static function list_page_url() {
        if ( ! is_singular() ) {
            return '';
        }

        $id = get_queried_object_id();

        // A static front page needs its ID: with other query vars, the home URL shows the posts instead.
        if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $id ) {
            return add_query_arg( [ 'page_id' => $id ], home_url( '/' ) );
        }

        return (string) get_permalink( $id );
    }

    /**
     * The 1.x CSS compression, shared by the deprecated helpers.
     *
     * @param string $css CSS.
     * @return string
     */
    private static function strip_css_whitespace( $css ) {
        return str_replace( [ "\r\n", "\r", "\n", "\t", '  ' ], '', $css );
    }

    /**
     * Marks <html> for the static dark-mode rules.
     *
     * @param string $output The language attributes.
     * @return string
     */
    public function dark_mode_language_attributes( $output ) {
        if ( false !== strpos( $output, 'data-cooked-dark-mode' ) ) {
            return $output;
        }

        $settings = \Cooked_Settings::get();
        $mode     = \Cooked_Settings::normalize_dark_mode( isset( $settings['dark_mode'] ) ? $settings['dark_mode'] : 'off' );

        if ( 'enabled' === $mode ) {
            return $output . ' data-cooked-dark-mode="enabled"';
        }

        if ( 'auto' === $mode ) {
            return $output . ' data-cooked-dark-mode="auto"';
        }

        return $output;
    }

    /**
     * Prints the Cook Mode markup in the footer when a recipe needs it.
     *
     * @return void
     */
    public function footer_enqueues() {
        wp_enqueue_script( 'cooked-functions' );
    }
}
