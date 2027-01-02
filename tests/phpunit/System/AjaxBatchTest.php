<?php

/**
 * Cooked Classic migration and WP Delicious / WP Recipe Maker import batches.
 */
class AjaxBatchTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_json']       = [];
        $GLOBALS['_cooked_test_transients'] = [];
    }

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['_cooked_test_insert_post_fails'], $GLOBALS['_cooked_test_do_shortcode'], $GLOBALS['_cooked_test_transients'], $GLOBALS['recipe_settings'] );
        parent::tearDown();
    }

    private function add_posts( $ids, $type ) {
        foreach ( $ids as $id ) {
            $GLOBALS['_cooked_test_posts'][ $id ] = (object) [
                'ID'           => $id,
                'post_type'    => $type,
                'post_title'   => 'Recipe ' . $id,
                'post_excerpt' => '',
                'post_author'  => 1,
                'post_status'  => 'publish',
                'post_name'    => 'recipe-' . $id,
                'post_content' => '',
            ];
        }
    }

    private function run_batch( $method, $ids, $post = [] ) {
        $_POST = array_merge( [ 'recipe_ids' => json_encode( $ids ) ], $post );
        $ajax  = ( new ReflectionClass( 'Cooked_Ajax' ) )->newInstanceWithoutConstructor();
        $ajax->$method();
        return end( $GLOBALS['_cooked_test_json'] );
    }

    private function deny_edit_of( $denied ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability, ...$args ) use ( $denied ) {
            return 'edit_post' !== $capability || $denied !== $args[0];
        };
    }

    public function test_migration_counts_skipped_recipes_and_stays_incomplete() {
        $this->add_posts( [ 41, 42 ], 'cp_recipe' );
        $this->deny_edit_of( 42 );
        $GLOBALS['_cooked_test_query_posts'] = [ 42 ];

        $result = $this->run_batch( 'migrate_recipes', [ 41, 42 ] );

        $this->assertSame( [ 'remaining' => [], 'done' => 1, 'failed' => 1 ], $result );
        $this->assertSame( [ 42 ], get_transient( 'cooked_classic_recipes' ) );
        $this->assertSame( COOKED_VERSION, get_post_meta( 41, '_recipe_settings', true )['cooked_version'] );
    }

    public function test_migration_returns_remaining_ids_then_completes() {
        $ids = range( 41, 52 );
        $this->add_posts( $ids, 'cp_recipe' );

        $result = $this->run_batch( 'migrate_recipes', $ids );
        $this->assertSame( [ 'remaining' => [ 51, 52 ], 'done' => 10, 'failed' => 0 ], $result );
        $this->assertFalse( get_transient( 'cooked_classic_recipes' ) );

        $result = $this->run_batch( 'migrate_recipes', $result['remaining'] );
        $this->assertSame( [ 'remaining' => [], 'done' => 2, 'failed' => 0 ], $result );
        $this->assertSame( 'complete', get_transient( 'cooked_classic_recipes' ) );
    }

    public function test_migration_continues_after_a_recipe_throws() {
        $this->add_posts( [ 41, 42 ], 'cp_recipe' );
        $GLOBALS['_cooked_test_do_shortcode'] = function ( $content ) {
            if ( 41 === $GLOBALS['recipe_settings']['id'] ) {
                throw new TypeError( 'Malformed recipe' );
            }
            return $content;
        };

        $result = $this->run_batch( 'migrate_recipes', [ 41, 42 ] );

        $this->assertSame( 1, $result['done'] );
        $this->assertSame( 1, $result['failed'] );
        $this->assertEmpty( get_post_meta( 41, '_recipe_settings', true ) );
    }

    public function test_migration_renders_the_recipes_own_ingredients() {
        $this->add_posts( [ 41 ], 'cp_recipe' );
        $GLOBALS['recipe_settings']           = [ 'id' => 99 ];
        $GLOBALS['_cooked_test_do_shortcode'] = function () {
            return 'recipe ' . $GLOBALS['recipe_settings']['id'];
        };

        $this->run_batch( 'migrate_recipes', [ 41 ] );

        $this->assertSame( 'recipe 41', $GLOBALS['_cooked_test_updated_posts'][0]['post_content'] );
        $this->assertSame( [ 'id' => 99 ], $GLOBALS['recipe_settings'] );
    }

    public function test_migration_does_not_run_shortcodes_in_recipe_text() {
        $this->add_posts( [ 41 ], 'cp_recipe' );
        add_filter(
            'cooked_single_recipe_settings',
            function ( $settings ) {
                $settings['excerpt'] = 'Tasty [poc]';
                return $settings;
            }
        );
        $GLOBALS['shortcode_tags']            = [ 'poc' => '__return_empty_string' ];
        $GLOBALS['_cooked_test_do_shortcode'] = function () {
            return $GLOBALS['recipe_settings']['excerpt'];
        };

        try {
            $this->run_batch( 'migrate_recipes', [ 41 ] );
        } finally {
            unset( $GLOBALS['shortcode_tags'], $GLOBALS['_cooked_test_filters']['cooked_single_recipe_settings'] );
        }

        $this->assertSame( 'Tasty ', $GLOBALS['_cooked_test_updated_posts'][0]['post_content'] );
    }

    public function import_types() {
        return [
            'WP Delicious'    => [ 'delicious_recipes', 'recipe', 'cooked_delicious_recipes_imported' ],
            'WP Recipe Maker' => [ 'wp_recipe_maker', 'wprm_recipe', 'cooked_wp_recipe_maker_imported' ],
        ];
    }

    /**
     * @dataProvider import_types
     */
    public function test_clean_import_is_recorded( $import_type, $post_type, $option ) {
        $this->add_posts( [ 61, 62 ], $post_type );

        $result = $this->run_batch( 'import_recipes', [ 61, 62 ], [ 'import_type' => $import_type ] );

        $this->assertSame( [ 'remaining' => [], 'done' => 2, 'failed' => 0, 'warnings' => [] ], $result );
        $this->assertTrue( get_option( $option ) );
    }

    /**
     * @dataProvider import_types
     */
    public function test_failed_import_is_counted_and_not_recorded( $import_type, $post_type, $option ) {
        $this->add_posts( [ 61, 62 ], $post_type );
        $GLOBALS['_cooked_test_insert_post_fails'] = true;

        $result = $this->run_batch( 'import_recipes', [ 61, 62 ], [ 'import_type' => $import_type ] );

        $this->assertSame( 2, $result['failed'] );
        $this->assertFalse( get_option( $option ) );
    }

    public function test_failures_in_earlier_batches_keep_the_import_unrecorded() {
        $this->add_posts( [ 61 ], 'recipe' );

        $result = $this->run_batch( 'import_recipes', [ 61 ], [ 'import_type' => 'delicious_recipes', 'failed' => '3' ] );

        $this->assertSame( 0, $result['failed'] );
        $this->assertFalse( get_option( 'cooked_delicious_recipes_imported' ) );
    }

    public function test_a_migration_batch_with_more_to_come_does_not_end_the_run() {
        $this->add_posts( [ 41 ], 'cp_recipe' );

        $result = $this->run_batch( 'migrate_recipes', [ 41 ], [ 'more' => '1' ] );
        $this->assertSame( [ 'remaining' => [], 'done' => 1, 'failed' => 0 ], $result );
        $this->assertFalse( get_transient( 'cooked_classic_recipes' ) );

        $this->run_batch( 'migrate_recipes', [ 41 ], [ 'more' => '0' ] );
        $this->assertSame( 'complete', get_transient( 'cooked_classic_recipes' ) );
    }

    public function test_an_import_is_recorded_only_with_its_last_batch() {
        $this->add_posts( [ 61 ], 'recipe' );

        $this->run_batch( 'import_recipes', [ 61 ], [ 'import_type' => 'delicious_recipes', 'more' => '1' ] );
        $this->assertFalse( get_option( 'cooked_delicious_recipes_imported' ) );

        $this->run_batch( 'import_recipes', [ 61 ], [ 'import_type' => 'delicious_recipes', 'more' => '0' ] );
        $this->assertTrue( get_option( 'cooked_delicious_recipes_imported' ) );
    }

    /**
     * @dataProvider import_types
     */
    public function test_an_import_reports_ingredients_with_a_range_as_amount( $import_type, $post_type ) {
        $this->add_posts( [ 61, 62 ], $post_type );
        $GLOBALS['_cooked_test_post_meta'][62] = [
            'delicious_recipes_metadata' => serialize( [ 'recipeIngredients' => [ [ 'ingredients' => [ [ 'quantity' => '2-3', 'unit' => 'cups', 'ingredient' => 'flour' ], [ 'quantity' => '1', 'ingredient' => 'egg' ] ] ] ] ] ),
            'wprm_ingredients'           => serialize( [ [ 'name' => 'Dough', 'ingredients' => [ [ 'amount' => '2-3', 'unit' => 'cups', 'name' => 'flour' ], [ 'amount' => '1', 'name' => 'egg' ] ] ] ] ),
        ];

        try {
            $result = $this->run_batch( 'import_recipes', [ 61, 62 ], [ 'import_type' => $import_type ] );
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][62] );
        }

        $this->assertSame( 2, $result['done'] );
        $this->assertSame( [ 'Recipe 62: 2-3 flour' ], $result['warnings'] );
    }
}
