<?php

use PHPUnit\Framework\TestCase;

class EnqueuesTest extends TestCase {

    private $enqueues;

    protected function setUp(): void {
        $this->enqueues = new Cooked_Enqueues();
    }

    protected function tearDown(): void {
        update_option( 'cooked_settings', [] );
        unset( $GLOBALS['_cooked_test_is_singular'], $GLOBALS['_cooked_test_queried_object_id'] );
        unset( $GLOBALS['_cooked_test_options']['show_on_front'], $GLOBALS['_cooked_test_options']['page_on_front'] );
        unset( $GLOBALS['_cooked_test_filters']['cooked_dark_mode_auto_scope'] );
        unset( $GLOBALS['_cooked_test_registered_styles']['cooked-colors'], $GLOBALS['_cooked_test_inline_styles'] );
    }

    public function test_a_list_outside_a_post_or_page_has_no_page_url() {
        $GLOBALS['_cooked_test_queried_object_id'] = 12;

        $this->assertSame( '', Cooked_Enqueues::list_page_url() );
    }

    public function test_a_list_on_a_page_reloads_from_that_page() {
        $GLOBALS['_cooked_test_is_singular']       = true;
        $GLOBALS['_cooked_test_queried_object_id'] = 12;

        $this->assertSame( 'http://example.com/recipe/12/', Cooked_Enqueues::list_page_url() );
    }

    public function test_a_list_on_the_static_front_page_keeps_the_page_id() {
        $GLOBALS['_cooked_test_is_singular']              = true;
        $GLOBALS['_cooked_test_queried_object_id']        = 12;
        $GLOBALS['_cooked_test_options']['show_on_front'] = 'page';
        $GLOBALS['_cooked_test_options']['page_on_front'] = '12';

        $this->assertSame( 'http://example.com/?page_id=12', Cooked_Enqueues::list_page_url() );
    }

    public function test_colors_css_uses_the_accessible_main_colors() {
        $css = Cooked_Enqueues::get_colors_css(
            [
                'main_color'       => '#16a780',
                'main_color_hover' => '#1b9371',
            ]
        );

        $this->assertStringContainsString( '--cooked-main-color:#128666', $css );
        $this->assertStringContainsString( '--cooked-main-color-hover:#16765a', $css );
        $this->assertStringContainsString( '--cooked-main-color-ring:#16a780', $css );
    }

    public function test_the_accent_colors_follow_the_main_color() {
        $css = Cooked_Enqueues::get_colors_css(
            [
                'main_color'       => '#ff0000',
                'main_color_hover' => '#cc0000',
            ]
        );

        $this->assertStringContainsString( '--cooked-color-accent:#ff0000;', $css );
        $this->assertStringContainsString( '--cooked-color-accent-fill:' . Cooked_Functions::accessible_color( '#ff0000' ) . ';', $css );
        $this->assertStringContainsString( '--cooked-color-accent-strong:' . Cooked_Functions::accessible_color( '#ff0000', 5.6 ) . ';', $css );
        $this->assertStringContainsString( '--cooked-color-accent-hover:' . Cooked_Functions::accessible_color( '#cc0000', 5.5 ) . ';', $css );
        $this->assertStringContainsString( '--cooked-color-accent-active:' . Cooked_Functions::accessible_color( '#cc0000', 7 ) . ';', $css );
        $this->assertStringContainsString( '--cooked-color-accent-soft:color-mix(in srgb, #ff0000 12%, #fff);', $css );
    }

    /**
     * @dataProvider main_colors
     */
    public function test_strong_accent_text_is_readable_on_the_soft_accent( $main_color ) {
        $css = Cooked_Enqueues::get_colors_css( [ 'main_color' => $main_color ] );
        preg_match( '/--cooked-color-accent-strong:(#[0-9a-f]{6});/', $css, $strong );
        preg_match( '/--cooked-color-accent-soft:color-mix\(in srgb, (#[0-9a-f]{6}) 12%, #fff\);/', $css, $soft );

        $tint = array_map(
            function ( $channel ) {
                return 0.12 * $channel + 0.88 * 255;
            },
            explode( ',', Cooked_Functions::hex2rgb( $soft[1] ) )
        );
        $text = explode( ',', Cooked_Functions::hex2rgb( $strong[1] ) );

        $this->assertGreaterThanOrEqual( 4.5, ( $this->luminance( $tint ) + 0.05 ) / ( $this->luminance( $text ) + 0.05 ) );
    }

    public function main_colors() {
        return [
            'default' => [ '#16a780' ],
            'red' => [ '#ff0000' ],
            'yellow' => [ '#ffff00' ],
            'blue' => [ '#0000ff' ],
            'magenta' => [ '#ff00ff' ],
            'navy' => [ '#1a237e' ],
            'light pink' => [ '#ffd1dc' ],
            'mid grey' => [ '#6b6b6b' ],
            'dark red' => [ '#e1001e' ],
            'white' => [ '#ffffff' ],
            'black' => [ '#000000' ],
        ];
    }

    private function luminance( $rgb ) {
        $linear = array_map(
            function ( $channel ) {
                $channel = $channel / 255;
                return $channel <= 0.03928 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
            },
            $rgb
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    public function test_the_modified_timer_script_uses_the_plugin_version() {
        $GLOBALS['_cooked_test_registered_scripts'] = [];

        $this->enqueues->enqueues();

        $this->assertSame( COOKED_VERSION, $GLOBALS['_cooked_test_registered_scripts']['cooked-timer']['ver'] );
    }

    public function test_colors_css_rejects_malformed_values() {
        $css = Cooked_Enqueues::get_colors_css(
            [
                'main_color'       => 'red;}body{display:none',
                'main_color_hover' => '',
            ]
        );

        $this->assertStringNotContainsString( 'display:none', $css );
        $this->assertStringContainsString( '--cooked-main-color:#128666', $css );
        $this->assertStringContainsString( '--cooked-main-color-hover:#16765a', $css );
    }

    public function test_language_attributes_mark_forced_and_auto_dark_modes() {
        update_option( 'cooked_settings', [ 'dark_mode' => 'enabled' ] );
        $this->assertStringContainsString(
            'data-cooked-dark-mode="enabled"',
            $this->enqueues->dark_mode_language_attributes( 'lang="en-US"' )
        );

        update_option( 'cooked_settings', [ 'dark_mode' => 'auto' ] );
        $this->assertStringContainsString(
            'data-cooked-dark-mode="auto"',
            $this->enqueues->dark_mode_language_attributes( 'lang="en-US"' )
        );

        update_option( 'cooked_settings', [ 'dark_mode' => 'off' ] );
        $this->assertSame( 'lang="en-US"', $this->enqueues->dark_mode_language_attributes( 'lang="en-US"' ) );
    }

    private function printed_colors_css( $dark_mode, $scope = null ) {
        update_option( 'cooked_settings', [ 'dark_mode' => $dark_mode ] );

        if ( null !== $scope ) {
            add_filter(
                'cooked_dark_mode_auto_scope',
                function () use ( $scope ) {
                    return $scope;
                }
            );
        }

        $this->enqueues->css_colors();

        return $GLOBALS['_cooked_test_inline_styles']['cooked-colors'];
    }

    /**
     * @dataProvider scopes_that_keep_the_file
     */
    public function test_the_color_stylesheet_stays_a_file( $dark_mode, $scope ) {
        $printed = $this->printed_colors_css( $dark_mode, $scope );

        $this->assertCount( 1, $printed );
        $this->assertStringStartsWith( ':root{', $printed[0] );
        $this->assertArrayNotHasKey( 'cooked-colors', $GLOBALS['_cooked_test_registered_styles'] ?? [] );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_sizes_follow_the_base_text_size_of_basil() {
        define( 'BX_THEME_SLUG', 'basil' );

        $this->assertContains( ':root{--cooked-unit:1rem;}', $this->printed_colors_css( 'off' ) );
    }

    public function scopes_that_keep_the_file() {
        return [
            'no filter'           => [ 'auto', null ],
            'default scope'       => [ 'auto', '[data-theme="dark"]' ],
            'Dark Mode off'       => [ 'off', '.is-dark-theme' ],
            'Dark Mode on'        => [ 'enabled', '.is-dark-theme' ],
            'a rule in the scope' => [ 'auto', '.dark{}body' ],
            'a tag in the scope'  => [ 'auto', '</style><script>' ],
        ];
    }

    /**
     * @dataProvider custom_scopes
     */
    public function test_a_custom_dark_theme_selector_is_used_in_the_color_stylesheet( $scope, $expected ) {
        $printed = $this->printed_colors_css( 'auto', $scope );

        $this->assertCount( 2, $printed );
        $this->assertFalse( $GLOBALS['_cooked_test_registered_styles']['cooked-colors']['src'] );
        $this->assertStringContainsString( 'html[data-cooked-dark-mode=auto]' . $expected . '{', $printed[0] );
        $this->assertStringContainsString( 'html[data-cooked-dark-mode=auto] ' . $expected . ' .cooked-fsm{', $printed[0] );
        $this->assertStringNotContainsString( 'data-theme', $printed[0] );
        $this->assertStringStartsWith( ':root{', $printed[1] );
    }

    public function custom_scopes() {
        return [
            'class'        => [ '.is-dark-theme', ':is(.is-dark-theme)' ],
            'list'         => [ 'html.dark, body.night', ':is(html.dark, body.night)' ],
            'empty string' => [ '', ':is()' ],
            'false'        => [ false, ':is()' ],
        ];
    }
}
