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
        unset( $GLOBALS['_cooked_test_on_query'], $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['_cooked_test_query_posts'], $GLOBALS['_cooked_test_post_meta'][71], $GLOBALS['_cooked_test_post_meta'][72], $GLOBALS['_cooked_test_post_meta'][73], $GLOBALS['_cooked_test_post_meta'][75] );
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

    private function apply_to_all( $after_id, $content = 'New' ) {
        $_POST = [ 'default_content' => $content, 'after_id' => (string) $after_id ];
        ( new ReflectionClass( 'Cooked_Ajax' ) )->newInstanceWithoutConstructor()->save_default_bulk();
        return end( $GLOBALS['_cooked_test_json'] )['data'];
    }

    public function test_apply_to_all_continues_after_the_last_recipe_id() {
        $GLOBALS['_cooked_test_query_posts'] = [ 71, 75 ];
        foreach ( [ 71, 75 ] as $id ) {
            $GLOBALS['_cooked_test_post_meta'][ $id ]['_recipe_settings'] = [ 'content' => 'Old' ];
        }

        $answer = $this->apply_to_all( 70 );

        $this->assertSame( [ 'updated' => 2, 'failed' => 0, 'skipped' => 0, 'processed' => 2, 'last_id' => 75, 'has_more' => false ], $answer );
        $this->assertArrayNotHasKey( 'offset', $GLOBALS['_cooked_test_last_query'] );
        $this->assertSame( 'New', get_post_meta( 75, '_recipe_settings', true )['content'] );
    }

    public function test_apply_to_all_counts_recipes_that_could_not_be_saved() {
        $GLOBALS['_cooked_test_query_posts']            = [ 71, 72, 73 ];
        $GLOBALS['_cooked_test_post_meta'][71]          = [ '_recipe_settings' => [ 'content' => 'Old' ] ];
        $GLOBALS['_cooked_test_post_meta'][72]          = [ '_recipe_settings' => [ 'content' => 'New' ] ];
        $GLOBALS['_cooked_test_post_meta'][73]          = [ '_recipe_settings' => 'broken' ];
        $GLOBALS['_cooked_test_update_post_meta_fails'] = true;

        try {
            $answer = $this->apply_to_all( 0 );
        } finally {
            unset( $GLOBALS['_cooked_test_update_post_meta_fails'] );
        }

        $this->assertSame( [ 1, 1, 1, 3 ], [ $answer['updated'], $answer['failed'], $answer['skipped'], $answer['processed'] ] );
    }

    public function test_apply_to_all_leaves_other_queries_alone() {
        $where = [];
        $GLOBALS['_cooked_test_on_query'] = function ( $query ) use ( &$where ) {
            unset( $GLOBALS['_cooked_test_on_query'] );
            $where = [ apply_filters( 'posts_where', '', $query ), apply_filters( 'posts_where', '', new WP_Query( [ 'post_type' => 'post' ] ) ) ];
        };

        $this->apply_to_all( 70 );

        $this->assertStringContainsString( 'ID > ', $where[0] );
        $this->assertSame( '', $where[1] );
    }

    public function test_apply_to_all_removes_its_filter_when_the_query_throws() {
        $GLOBALS['_cooked_test_on_query'] = function () {
            throw new LogicException( 'Another plugin failed.' );
        };

        try {
            $this->apply_to_all( 70 );
            $this->fail( 'The error is passed on.' );
        } catch ( LogicException $e ) {
            $this->assertSame( [], array_filter( $GLOBALS['_cooked_test_filters']['posts_where'] ?? [] ) );
        } finally {
            unset( $GLOBALS['_cooked_test_filters']['posts_where'] );
        }
    }

    public function test_apply_to_all_counts_recipes_without_settings() {
        $GLOBALS['_cooked_test_query_posts']   = [ 71, 72 ];
        $GLOBALS['_cooked_test_post_meta'][71] = [ '_recipe_settings' => [ 'content' => 'Old' ] ];

        $answer = $this->apply_to_all( 0 );

        $this->assertSame( [ 1, 0, 1, 2 ], [ $answer['updated'], $answer['failed'], $answer['skipped'], $answer['processed'] ] );
        $this->assertArrayNotHasKey( 72, $GLOBALS['_cooked_test_post_meta'], 'A Cooked Classic recipe still needs migrating.' );
    }
}
