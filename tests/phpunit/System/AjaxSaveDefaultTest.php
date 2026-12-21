<?php

/**
 * "Save as Default" in the recipe editor.
 */
class AjaxSaveDefaultTest extends FilterTestCase {

    private $options_before;

    private $settings_before;

    protected function setUp(): void {
        parent::setUp();
        $this->options_before         = $GLOBALS['_cooked_test_options'];
        $this->settings_before        = $GLOBALS['_cooked_settings'] ?? null;
        $GLOBALS['_cooked_test_json'] = [];
    }

    protected function tearDown(): void {
        $GLOBALS['_cooked_test_options'] = $this->options_before;
        $GLOBALS['_cooked_settings']     = $this->settings_before;
        $_POST                           = [];
        unset( $GLOBALS['_cooked_test_current_user_can'] );
        parent::tearDown();
    }

    private function save_default( $post ) {
        $_POST = $post;
        $ajax  = ( new ReflectionClass( 'Cooked_Ajax' ) )->newInstanceWithoutConstructor();
        try {
            $ajax->save_default();
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'wp_send_json_error', $e->getMessage() );
        }
        return end( $GLOBALS['_cooked_test_json'] );
    }

    public function test_saving_keeps_settings_changed_since_the_request_started() {
        $GLOBALS['_cooked_settings']                        = [ 'main_color' => '#111111', 'default_content' => 'Old' ];
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [
            'main_color'      => '#222222',
            'pro_only_key'    => 'kept',
            'default_content' => 'Old',
        ];

        $answer = $this->save_default( [ 'default_content' => 'New' ] );
        $saved  = get_option( 'cooked_settings' );

        $this->assertTrue( $answer['success'] );
        $this->assertSame( 'New', $saved['default_content'] );
        $this->assertSame( '#222222', $saved['main_color'] );
        $this->assertSame( 'kept', $saved['pro_only_key'] );
        $this->assertSame( [ 'keep_spoons', 'round_converted', 'density_cups' ], $saved['unit_conversion'], 'A setting never saved keeps its default.' );
    }

    public function test_a_refused_save_answers_with_an_error_and_writes_nothing() {
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'default_content' => 'Old' ];
        $GLOBALS['_cooked_test_current_user_can']           = function () {
            return false;
        };

        $answer = $this->save_default( [ 'default_content' => 'New' ] );

        $this->assertFalse( $answer['success'] );
        $this->assertSame( [ 'default_content' => 'Old' ], get_option( 'cooked_settings' ) );
    }

    public function test_a_save_without_content_answers_with_an_error() {
        $GLOBALS['_cooked_test_options']['cooked_settings'] = [ 'default_content' => 'Old' ];

        $answer = $this->save_default( [] );

        $this->assertFalse( $answer['success'] );
        $this->assertSame( [ 'default_content' => 'Old' ], get_option( 'cooked_settings' ) );
    }

    private function load_default() {
        $ajax = ( new ReflectionClass( 'Cooked_Ajax' ) )->newInstanceWithoutConstructor();
        try {
            $ajax->load_default();
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'wp_send_json_error', $e->getMessage() );
        }
        return end( $GLOBALS['_cooked_test_json'] );
    }

    public function test_loading_sends_the_saved_template() {
        $GLOBALS['_cooked_settings'] = [ 'default_content' => '<p>Saved</p>' ];

        $this->assertSame( [ 'success' => true, 'data' => [ 'content' => '<p>Saved</p>' ] ], $this->load_default() );
    }

    public function test_loading_an_empty_template_sends_the_plugin_default() {
        $GLOBALS['_cooked_settings'] = [ 'default_content' => " \n" ];

        $answer = $this->load_default();

        $this->assertTrue( $answer['success'] );
        $this->assertSame( wp_kses_post( Cooked_Recipes::default_content() ), $answer['data']['content'] );
        $this->assertNotSame( '', trim( $answer['data']['content'] ) );
    }

    public function test_a_refused_load_answers_with_an_error() {
        $GLOBALS['_cooked_settings']              = [ 'default_content' => '<p>Saved</p>' ];
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };

        $this->assertFalse( $this->load_default()['success'] );
    }
}
