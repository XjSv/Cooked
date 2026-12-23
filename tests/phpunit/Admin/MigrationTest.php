<?php

/**
 * The cached list of Cooked Classic recipes.
 */
class MigrationTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_transients']     = [];
        $GLOBALS['_cooked_test_posts'][42]      = (object) [
            'ID'           => 42,
            'post_type'    => 'cp_recipe',
            'post_title'   => 'Recipe 42',
            'post_excerpt' => '',
            'post_author'  => 1,
            'post_status'  => 'publish',
            'post_name'    => 'recipe-42',
            'post_content' => '',
        ];
    }

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_on_query'], $GLOBALS['_cooked_test_transients'], $GLOBALS['_cooked_test_query_posts'], $GLOBALS['_cooked_test_posts'][42] );
        parent::tearDown();
    }

    public function malformed_lists() {
        return [
            'a string'               => [ 'broken' ],
            'a number'               => [ 5 ],
            'an object'              => [ new stdClass() ],
            'a list with other data' => [ [ 42, 'broken' ] ],
            'a list of lists'        => [ [ [ 42 ] ] ],
        ];
    }

    /**
     * @dataProvider malformed_lists
     */
    public function test_a_malformed_list_is_built_again( $stored ) {
        $GLOBALS['_cooked_test_transients']['cooked_classic_recipes'] = $stored;
        $GLOBALS['_cooked_test_query_posts']                          = [ 42 ];

        $this->assertSame( [ 42 ], Cooked_Migration::pending_classic_recipes() );
        $this->assertSame( [ 42 ], get_transient( 'cooked_classic_recipes' ) );
    }

    public function test_no_classic_recipes_is_remembered_for_an_hour() {
        $GLOBALS['_cooked_test_query_posts'] = [];

        $this->assertSame( 'complete', Cooked_Migration::get_cooked_classic_recipes() );
        $this->assertSame( HOUR_IN_SECONDS, $GLOBALS['_cooked_test_transient_expirations']['cooked_classic_recipes'] );
    }

    public function test_an_import_clears_the_list() {
        new Cooked_Migration();
        $GLOBALS['_cooked_test_transients']['cooked_classic_recipes'] = 'complete';
        $GLOBALS['_cooked_test_query_posts']                          = [ 42 ];

        do_action( 'import_end' );

        $this->assertSame( [ 42 ], Cooked_Migration::pending_classic_recipes() );
    }

    public function test_recipes_are_not_read_before_init() {
        $GLOBALS['_cooked_test_is_admin']    = true;
        $GLOBALS['_cooked_test_query_posts'] = [ 42 ];
        $actions                             = $GLOBALS['_cooked_test_actions'] ?? [];
        $GLOBALS['_cooked_test_actions']     = [];

        try {
            new Cooked_Migration();

            do_action( 'plugins_loaded' );
            $this->assertFalse( get_transient( 'cooked_classic_recipes' ) );

            do_action( 'init' );
            $this->assertSame( [ 42 ], get_transient( 'cooked_classic_recipes' ) );
        } finally {
            $GLOBALS['_cooked_test_actions'] = $actions;
            unset( $GLOBALS['_cooked_test_is_admin'] );
        }
    }

    public function test_a_list_stored_during_the_query_is_kept() {
        $GLOBALS['_cooked_test_query_posts'] = [ 42 ];
        $GLOBALS['_cooked_test_on_query']    = function () {
            set_transient( 'cooked_classic_recipes', 'complete', HOUR_IN_SECONDS );
        };

        $this->assertSame( [], Cooked_Migration::pending_classic_recipes() );
        $this->assertSame( 'complete', get_transient( 'cooked_classic_recipes' ) );
    }

    public function test_the_end_of_an_import_replaces_a_list_stored_during_its_query() {
        new Cooked_Migration();
        $GLOBALS['_cooked_test_query_posts'] = [ 42 ];
        $GLOBALS['_cooked_test_on_query']    = function () {
            set_transient( 'cooked_classic_recipes', 'complete', HOUR_IN_SECONDS );
        };

        do_action( 'import_end' );

        $this->assertSame( [ 42 ], get_transient( 'cooked_classic_recipes' ) );
    }
}
