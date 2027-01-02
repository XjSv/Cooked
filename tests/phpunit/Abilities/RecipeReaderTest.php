<?php

use Cooked\Abilities\RecipeReader;
use Cooked\Abilities\ShoppingList;

class RecipeReaderTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_query']                      = new WP_Query();
        $GLOBALS['_cooked_test_logged_in']        = true;
        $GLOBALS['_cooked_test_current_user_can'] = [ $this, 'visitor_can' ];
        $GLOBALS['_cooked_settings']              = [
            'recipe_info_display_options' => [ 'author', 'excerpt', 'timing_total' ],
        ];
        $this->recipe( 701, [ [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'all-purpose flour' ] ] );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_query'], $GLOBALS['recipe_settings'] );
        parent::tearDown();
    }

    public static function visitor_can( $capability ) {
        return ! in_array( $capability, [ 'edit_post', 'read_post', 'edit_others_posts' ], true );
    }

    private function recipe( $id, $ingredients, $settings = [], $post = [] ) {
        $GLOBALS['_cooked_test_posts'][ $id ] = (object) array_merge(
            [
                'ID'            => $id,
                'post_title'    => 'Recipe ' . $id,
                'post_name'     => 'recipe-' . $id,
                'post_type'     => 'cp_recipe',
                'post_status'   => 'publish',
                'post_author'   => 1,
                'post_date'     => '2024-01-15 10:00:00',
                'post_excerpt'  => '',
                'post_content'  => '',
                'post_password' => '',
            ],
            $post
        );
        $GLOBALS['_cooked_test_post_meta'][ $id ]['_recipe_settings'] = array_merge(
            [
                'cooked_version' => '2.0.0',
                'excerpt'        => 'A <b>good</b> [gallery]one',
                'notes'          => 'Hidden by the site',
                'nutrition'      => [ 'servings' => '4', 'calories' => '120' ],
                'ingredients'    => $ingredients,
                'directions'     => [
                    'd1' => [ 'section_heading_name' => 'Mix' ],
                    'd2' => [ 'content' => 'Stir <em>well</em>.' ],
                ],
            ],
            $settings
        );
    }

    public function test_reads_a_published_recipe_as_plain_text() {
        $recipe = RecipeReader::get( [ 'id' => '701' ] );

        $this->assertSame( 701, $recipe['id'] );
        $this->assertSame( 4, (int) $recipe['servings'] );
        $this->assertSame( 'A good one', $recipe['excerpt'] );
        $this->assertSame( [ [ 'heading' => 'Mix' ], [ 'text' => 'Stir well.' ] ], $recipe['directions'] );
        $this->assertSame( [ 'calories' => '120' ], (array) $recipe['nutrition'] );
        $this->assertSame( '2', $recipe['ingredients'][0]['amount'] );
        $this->assertSame( 'cup', $recipe['ingredients'][0]['unit'] );
        $this->assertFalse( $recipe['can_edit'] );
    }

    public function test_leaves_out_what_the_site_hides_on_recipes() {
        $recipe = RecipeReader::get( [ 'id' => 701 ] );

        foreach ( [ 'notes', 'difficulty', 'prep_time', 'terms', 'seo_description', 'edit_url' ] as $field ) {
            $this->assertArrayNotHasKey( $field, $recipe );
        }
        $this->assertArrayHasKey( 'total_time', $recipe );
    }

    public function test_editors_get_the_stored_text_and_the_item_keys() {
        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $recipe = RecipeReader::get( [ 'id' => 701 ] );

        $this->assertSame( 'A <b>good</b> [gallery]one', $recipe['excerpt'] );
        $this->assertSame( 'Hidden by the site', $recipe['notes'] );
        $this->assertSame( [ 'key' => 'd2', 'text' => 'Stir <em>well</em>.' ], $recipe['directions'][1] );
    }

    public function test_never_returns_the_email_of_a_guest_author() {
        $this->recipe( 702, [], [ 'guest_name' => 'Guest', 'guest_email' => 'guest@example.com' ] );
        unset( $GLOBALS['_cooked_test_current_user_can'] );

        foreach ( [ 'get', 'get_scaled' ] as $ability ) {
            $this->assertStringNotContainsString( 'guest@example.com', json_encode( RecipeReader::$ability( [ 'id' => 702 ] ) ) );
        }
    }

    /** @dataProvider recipes_that_stay_closed */
    public function test_a_recipe_the_user_cannot_open_looks_like_a_missing_one( $post, $state = [] ) {
        $this->recipe( 703, [], [], $post );
        foreach ( $state as $name => $value ) {
            $GLOBALS[ $name ] = $value;
        }

        foreach ( [ 'get', 'get_scaled' ] as $ability ) {
            $this->assertEquals( RecipeReader::not_found(), RecipeReader::$ability( [ 'id' => 703 ] ), $ability );
        }
        $this->assertEquals( RecipeReader::not_found(), ShoppingList::get( [ 'recipes' => [ [ 'id' => 703 ] ] ] ) );
    }

    public static function recipes_that_stay_closed() {
        return [
            'draft'      => [ [ 'post_status' => 'draft' ] ],
            'private'    => [ [ 'post_status' => 'private' ] ],
            'scheduled'  => [ [ 'post_status' => 'future' ] ],
            'other type' => [ [ 'post_type' => 'post' ] ],
            'password'   => [ [], [ '_cooked_test_password_required' => [ 703 ] ] ],
            'membership' => [ [], [ '_cooked_test_members_only' => [ 703 ] ] ],
        ];
    }

    public function test_an_empty_id_is_not_the_current_post() {
        $GLOBALS['post'] = $GLOBALS['_cooked_test_posts'][701];

        foreach ( [ 0, '', null, [], 'abc' ] as $id ) {
            $this->assertNull( RecipeReader::readable( $id ) );
        }
        unset( $GLOBALS['post'] );
    }

    public function test_the_trash_stays_closed_for_editors() {
        unset( $GLOBALS['_cooked_test_current_user_can'] );
        $this->recipe( 704, [], [], [ 'post_status' => 'trash' ] );

        $this->assertNull( RecipeReader::readable( 704 ) );
    }

    public function test_scales_without_converting() {
        $recipe = RecipeReader::get_scaled( [ 'id' => 701, 'servings' => 6 ] );

        $this->assertSame( 'original', $recipe['measurement_system'] );
        $this->assertSame( 6.0, $recipe['servings'] );
        $this->assertSame( 4, (int) $recipe['original_servings'] );
        $this->assertEquals( 3, $recipe['ingredients'][0]['decimal'] );
        $this->assertSame( 'cups', $recipe['ingredients'][0]['unit'] );
    }

    public function test_converts_without_scaling_and_with_the_refinements_that_are_on() {
        $metric = function ( $options ) {
            $GLOBALS['_cooked_settings']['unit_conversion'] = $options;
            return RecipeReader::get_scaled( [ 'id' => 701, 'measurement_system' => 'metric' ] )['ingredients'][0];
        };

        $this->assertSame( 'g', $metric( [ 'density_cups' ] )['unit'] );

        // An empty setting turns the refinements off: a cup of flour stays a volume, and is not rounded.
        $plain = $metric( [] );
        $this->assertSame( 'ml', $plain['unit'] );
        $this->assertEqualsWithDelta( 473.2, $plain['decimal'], 0.5 );
    }

    public function test_reading_does_not_change_the_page_that_runs_it() {
        $GLOBALS['recipe_settings']      = [ 'id' => 5 ];
        $GLOBALS['wp_query']->query_vars = [ 'servings' => '9' ];

        RecipeReader::get_scaled( [ 'id' => 701, 'servings' => 2, 'measurement_system' => 'metric' ] );

        $this->assertSame( [ 'id' => 5 ], $GLOBALS['recipe_settings'] );
        $this->assertSame( [ 'servings' => '9' ], $GLOBALS['wp_query']->query_vars );
    }

    /** @dataProvider search_scopes */
    public function test_search_scope( $input, $denied, $author, $has_password ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) use ( $denied ) {
            return ! in_array( $capability, $denied, true );
        };
        $GLOBALS['_cooked_test_query_posts']      = [ $GLOBALS['_cooked_test_posts'][701] ];

        $result = RecipeReader::search( $input );
        $query  = $GLOBALS['_cooked_test_last_query'];

        $this->assertSame( $author, $query['author'] ?? null );
        $this->assertSame( $has_password, $query['has_password'] ?? null );
        $this->assertSame( $input['status'] ?? 'publish', $query['post_status'] );
        $this->assertSame( 1, $result['total'] );
        $this->assertArrayNotHasKey( 'directions', $result['recipes'][0] );
    }

    public static function search_scopes() {
        $visitor = [ 'edit_others_posts' ];
        return [
            'visitor'        => [ [], $visitor, null, false ],
            'visitor drafts' => [ [ 'status' => 'draft' ], $visitor, 1, null ],
            'mine'           => [ [ 'mine' => 'true' ], $visitor, 1, null ],
            'editor'         => [ [], [], null, null ],
            'editor drafts'  => [ [ 'status' => 'draft' ], [], null, null ],
        ];
    }

    public function test_search_does_not_count_recipes_for_members() {
        $this->recipe( 705, [] );
        $GLOBALS['_cooked_test_query_posts']  = [ $GLOBALS['_cooked_test_posts'][701], $GLOBALS['_cooked_test_posts'][705] ];
        $GLOBALS['_cooked_test_members_only'] = [ 705 ];

        $result = RecipeReader::search( null );

        $this->assertSame( [ 701 ], array_column( $result['recipes'], 'id' ) );
        $this->assertSame( 1, $result['total'] );
    }

    public function test_search_counts_only_recipes_the_user_can_open() {
        $this->recipe( 705, [] );
        $GLOBALS['_cooked_test_query_posts']       = [ $GLOBALS['_cooked_test_posts'][701], $GLOBALS['_cooked_test_posts'][705] ];
        $GLOBALS['_cooked_test_password_required'] = [ 705 ];
        $GLOBALS['_cooked_test_current_user_can']  = function ( $capability ) {
            return ! in_array( $capability, [ 'edit_post', 'edit_published_posts' ], true );
        };

        $result = RecipeReader::search( [ 'per_page' => 1 ] );

        $this->assertSame( [ 1, 1 ], [ $result['total'], $result['total_pages'] ] );
    }

    public function test_search_leaves_out_private_recipes_the_user_can_edit_but_not_read() {
        $this->recipe( 705, [], [], [ 'post_status' => 'private' ] );
        $GLOBALS['_cooked_test_query_posts']      = [ $GLOBALS['_cooked_test_posts'][705] ];
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) {
            return ! in_array( $capability, [ 'read_post', 'read_private_posts' ], true );
        };

        $result = RecipeReader::search( [ 'status' => 'private' ] );

        $this->assertSame( [ [], 0 ], [ $result['recipes'], $result['total'] ] );
    }

    public function test_search_refuses_terms_of_other_taxonomies() {
        $this->assertSame( 'cooked_term_not_found', RecipeReader::search( [ 'term_ids' => [ 999 ] ] )->get_error_code() );
    }

    public function test_shopping_list_adds_up_the_same_name_and_unit() {
        $this->recipe(
            706,
            [
                [ 'section_heading_name' => 'Dough' ],
                [ 'amount' => '1/2', 'measurement' => 'cup', 'name' => 'All-Purpose  Flour' ],
                [ 'amount' => '1', 'measurement' => 'tbsp', 'name' => 'all-purpose flour' ],
                [ 'amount' => '', 'measurement' => '', 'name' => 'salt' ],
            ]
        );

        $list = ShoppingList::get( [ 'recipes' => [ [ 'id' => 701, 'servings' => 2 ], [ 'id' => 706 ], [ 'id' => 0 ] ] ] );

        $this->assertSame( [ 'all-purpose flour', 'salt' ], array_column( $list['items'], 'name' ) );
        $this->assertEquals( [ 1.5, 1 ], array_column( $list['items'][0]['amounts'], 'decimal' ) );
        $this->assertSame( '1 ½', $list['items'][0]['amounts'][0]['amount'] );
        $this->assertSame( [ 701, 706 ], $list['items'][0]['recipes'] );
        $this->assertTrue( $list['items'][1]['without_amount'] );
        $this->assertSame( [], $list['items'][1]['amounts'] );
        $this->assertSame( [ 0 ], $list['unavailable'] );
    }

    public function test_shopping_list_adds_up_converted_units() {
        $GLOBALS['_cooked_settings']['unit_conversion'] = [ 'density_cups' ];
        $this->recipe( 707, [ [ 'amount' => '100', 'measurement' => 'g', 'name' => 'all-purpose flour' ] ] );

        $input = [ 'recipes' => [ [ 'id' => 701 ], [ 'id' => 707 ] ] ];
        $this->assertSame( [ 'cups', 'g' ], array_column( ShoppingList::get( $input )['items'][0]['amounts'], 'unit' ) );

        $converted = ShoppingList::get( $input + [ 'measurement_system' => 'metric' ] )['items'][0]['amounts'];
        $this->assertSame( [ 'g' ], array_column( $converted, 'unit' ) );
        $this->assertGreaterThan( 300, $converted[0]['decimal'] );
    }
}
