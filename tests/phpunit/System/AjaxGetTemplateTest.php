<?php

/**
 * The template layout a recipe is customized from.
 */
class AjaxGetTemplateTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_json'] = [];
    }

    protected function tearDown(): void {
        $_POST = [];
        unset( $GLOBALS['_cooked_test_current_user_can'] );
        parent::tearDown();
    }

    private function get_template( $template ) {
        $_POST = [ 'template' => $template ];
        $ajax  = ( new ReflectionClass( 'Cooked_Ajax' ) )->newInstanceWithoutConstructor();
        try {
            $ajax->get_template();
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'wp_send_json_error', $e->getMessage() );
        }
        return end( $GLOBALS['_cooked_test_json'] );
    }

    public function test_it_sends_the_layout() {
        $this->assertSame(
            [ 'success' => true, 'data' => [ 'content' => wp_kses_post( Cooked_Recipes::default_content() ) ] ],
            $this->get_template( 'classic' )
        );
    }

    public function test_an_unknown_template_is_an_error() {
        $this->assertFalse( $this->get_template( 'gone' )['success'] );
        $this->assertFalse( $this->get_template( [ 'classic' ] )['success'] );
    }

    public function test_it_needs_a_user_who_can_edit_recipes() {
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };

        $this->assertFalse( $this->get_template( 'classic' )['success'] );
    }
}
