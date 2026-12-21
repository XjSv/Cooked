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
}
