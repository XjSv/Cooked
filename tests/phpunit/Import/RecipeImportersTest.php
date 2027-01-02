<?php

use Cooked\Recipe\Templates;
use PHPUnit\Framework\TestCase;

class RecipeImportersTest extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['_cooked_test_update_post_meta_fails'], $GLOBALS['_cooked_test_deleted_posts'], $GLOBALS['_cooked_test_comments'], $GLOBALS['_cooked_test_comment_meta'], $GLOBALS['_cooked_test_inserted_comments'] );
    }

    /**
     * @dataProvider importers
     */
    public function test_import_removes_a_recipe_whose_data_could_not_be_saved( $importer, $message ) {
        $GLOBALS['_cooked_test_update_post_meta_fails'] = true;
        $GLOBALS['_cooked_test_deleted_posts']          = [];

        $result = $importer::import_recipe( 50 );

        $this->assertSame( [ 'status' => false, 'message' => $message ], $result );
        $this->assertSame( [ 1 ], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    public function importers() {
        return [
            'WP Delicious'    => [ Cooked_Delicious_Recipes::class, 'Error importing WP Delicious recipe.' ],
            'WP Recipe Maker' => [ Cooked_Recipe_Maker_Recipes::class, 'Error importing WP Recipe Maker recipe.' ],
        ];
    }

    /**
     * @dataProvider importers
     */
    public function test_import_removes_a_recipe_when_saving_throws( $importer ) {
        $GLOBALS['_cooked_test_deleted_posts'] = [];
        $throw                                 = function () {
            throw new TypeError( 'Malformed recipe' );
        };
        add_filter( 'cooked_measurements', $throw );
        $GLOBALS['_cooked_test_post_meta'][50] = [
            'delicious_recipes_metadata' => serialize( [ 'recipeIngredients' => [ [ 'ingredients' => [] ] ] ] ),
        ];

        try {
            $importer::import_recipe( 50 );
            $this->fail( 'The error should reach the caller.' );
        } catch ( TypeError $e ) {
            $this->assertSame( [ 1 ], $GLOBALS['_cooked_test_deleted_posts'] );
        } finally {
            unset( $GLOBALS['_cooked_test_filters']['cooked_measurements'], $GLOBALS['_cooked_test_post_meta'][50] );
        }
    }

    /**
     * @dataProvider importers
     */
    public function test_imported_recipe_follows_the_site_template( $importer ) {
        $template               = new WP_Post();
        $template->ID           = 900;
        $template->post_title   = 'Holiday';
        $template->post_name    = 'holiday';
        $template->post_type    = Templates::POST_TYPE;
        $template->post_status  = 'publish';
        $template->post_content = '[cooked-image]';

        $GLOBALS['_cooked_test_posts'][900] = $template;
        update_option( Templates::SITE_OPTION, 'holiday' );

        try {
            $importer::import_recipe( 50 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1];
        } finally {
            unset( $GLOBALS['_cooked_test_posts'][900], $GLOBALS['_cooked_test_options'][ Templates::SITE_OPTION ], $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( 'holiday', $saved[ Templates::META_KEY ] );
        $this->assertArrayNotHasKey( 'content', $saved['_recipe_settings'] );
    }

    /**
     * @dataProvider sources
     */
    public function test_imported_recipe_keeps_its_source( $importer, $source ) {
        try {
            $importer::import_recipe( 50 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( $source, $saved['_cooked_import_source'] );
    }

    public function sources() {
        return [
            'WP Delicious'    => [ Cooked_Delicious_Recipes::class, 'delicious_recipes:50' ],
            'WP Recipe Maker' => [ Cooked_Recipe_Maker_Recipes::class, 'wp_recipe_maker:50' ],
        ];
    }

    /**
     * @dataProvider rating_keys
     */
    public function test_imported_replies_stay_with_their_comment( $importer, $rating_key ) {
        $GLOBALS['_cooked_test_comments'] = [
            $this->comment( 11, 0, 'Great' ),
            $this->comment( 12, 11, 'Thanks' ),
            $this->comment( 13, 12, 'Welcome' ),
            $this->comment( 14, 9, 'Reply to a comment in the trash' ),
        ];
        $GLOBALS['_cooked_test_comment_meta']      = [ 11 => [ $rating_key => '5' ], 14 => [ $rating_key => '4' ] ];
        $GLOBALS['_cooked_test_inserted_comments'] = [];

        try {
            $importer::import_recipe( 50 );
            $rating = $GLOBALS['_cooked_test_post_meta'][1]['_recipe_rating'];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $copies = $GLOBALS['_cooked_test_inserted_comments'];
        $this->assertSame( [ 'Great', 'Thanks', 'Welcome', 'Reply to a comment in the trash' ], array_column( $copies, 'comment_content' ) );
        $this->assertSame( [ 0, 101, 102, 0 ], array_column( $copies, 'comment_parent' ) );
        $this->assertSame( [ 1 ], array_unique( array_column( $copies, 'comment_post_ID' ) ) );
        $this->assertSame( '4.5', $rating );
    }

    public function rating_keys() {
        return [
            'WP Delicious'    => [ Cooked_Delicious_Recipes::class, 'rating' ],
            'WP Recipe Maker' => [ Cooked_Recipe_Maker_Recipes::class, 'wprm-comment-rating' ],
        ];
    }

    /**
     * @dataProvider rating_keys
     */
    public function test_ratings_in_comments_are_imported_as_votes( $importer, $rating_key ) {
        $GLOBALS['_cooked_test_comments']     = [
            $this->comment( 11, 0, 'First', [ 'user_id' => '7' ] ),
            $this->comment( 12, 0, 'Guest' ),
            $this->comment( 13, 0, 'Other guest' ),
            $this->comment( 14, 0, 'Changed my mind', [ 'user_id' => '7' ] ),
            $this->comment( 15, 0, 'No rating', [ 'user_id' => '8' ] ),
            $this->comment( 16, 0, 'Pending', [ 'comment_approved' => '0' ] ),
            $this->comment( 17, 0, 'Other post', [ 'comment_post_ID' => '51' ] ),
        ];
        $GLOBALS['_cooked_test_comment_meta'] = array_map(
            function ( $rating ) use ( $rating_key ) {
                return [ $rating_key => $rating ];
            },
            [ 11 => '1', 12 => '4', 13 => '2', 14 => '4.5', 15 => '0', 16 => '1', 17 => '1' ]
        );

        $meta  = $this->imported_meta( $importer );
        $votes = $meta['_recipe_votes'];

        $this->assertSame( 5, $votes[7] );
        unset( $votes[7] );
        $this->assertSame( [ 4, 2 ], array_values( $votes ) );
        foreach ( array_keys( $votes ) as $guest_id ) {
            $this->assertMatchesRegularExpression( '/^(?=.*[a-f])[a-f0-9]{12}$/', $guest_id );
        }
        $this->assertSame( '3.7', $meta['_recipe_rating'] );
        $this->assertSame( 2, $meta['_recipe_thumbs_up'] );
        $this->assertSame( 1, $meta['_recipe_thumbs_down'] );
    }

    public function test_wprm_recipe_keeps_its_parent_post_and_the_ratings_on_it() {
        $GLOBALS['_cooked_test_post_meta'][50]['wprm_parent_post_id'] = '60';
        $GLOBALS['_cooked_test_comments']                             = [ $this->comment( 21, 0, 'Lovely', [ 'comment_post_ID' => '60', 'user_id' => '7' ] ) ];
        $GLOBALS['_cooked_test_comment_meta']                         = [ 21 => [ 'wprm-comment-rating' => '5' ] ];
        $GLOBALS['_cooked_test_inserted_comments']                    = [];

        try {
            $meta = $this->imported_meta( Cooked_Recipe_Maker_Recipes::class );
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][50] );
        }

        $this->assertSame( [ 7 => 5 ], $meta['_recipe_votes'] );
        $this->assertSame( '5.0', $meta['_recipe_rating'] );
        $this->assertSame( 60, $meta['_cooked_parent_post'] );
        $this->assertSame( [], $GLOBALS['_cooked_test_inserted_comments'] );
    }

    /**
     * @dataProvider rating_keys
     */
    public function test_recipes_without_ratings_or_parent_post_get_neither( $importer ) {
        $GLOBALS['_cooked_test_comments'] = [ $this->comment( 11, 0, 'Great' ) ];

        $meta = $this->imported_meta( $importer );

        $this->assertSame( 0, $meta['_recipe_rating'] );
        $this->assertArrayNotHasKey( '_recipe_votes', $meta );
        $this->assertArrayNotHasKey( '_cooked_parent_post', $meta );
    }

    private function imported_meta( $importer ) {
        try {
            $importer::import_recipe( 50 );
            return $GLOBALS['_cooked_test_post_meta'][1];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][1] );
        }
    }

    private function comment( $id, $parent, $content, $fields = [] ) {
        return (object) ( $fields + [
            'comment_ID'           => (string) $id,
            'comment_post_ID'      => '50',
            'comment_author'       => 'Visitor',
            'comment_author_email' => 'visitor@example.com',
            'comment_author_url'   => '',
            'comment_content'      => $content,
            'comment_type'         => 'comment',
            'comment_parent'       => (string) $parent,
            'user_id'              => '0',
            'comment_author_IP'    => '192.0.2.1',
            'comment_agent'        => '',
            'comment_date'         => '2026-01-' . $id . ' 10:00:00',
            'comment_approved'     => '1',
        ] );
    }

    /**
     * @dataProvider delicious_times
     */
    public function test_wp_delicious_times_are_imported_in_minutes( $times, $expected ) {
        $GLOBALS['_cooked_test_post_meta'][50] = [ 'delicious_recipes_metadata' => serialize( $times ) ];

        try {
            Cooked_Delicious_Recipes::import_recipe( 50 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][50], $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( $expected, [ $saved['prep_time'], $saved['cook_time'], $saved['rest_time'], $saved['total_time'] ] );
    }

    public function delicious_times() {
        return [
            'hours'            => [ [ 'prepTime' => '2', 'prepTimeUnit' => 'hour', 'cookTime' => '1.5', 'cookTimeUnit' => 'hour' ], [ 120, 90, 0, 210 ] ],
            'mixed, with rest' => [ [ 'prepTime' => '20', 'prepTimeUnit' => 'min', 'cookTime' => '1', 'cookTimeUnit' => 'hour', 'restTime' => '8', 'restTimeUnit' => 'hour' ], [ 20, 60, 480, 560 ] ],
            'no unit'          => [ [ 'prepTime' => '20', 'cookTime' => '' ], [ 20, 0, 0, 20 ] ],
        ];
    }

    /**
     * @dataProvider wprm_times
     */
    public function test_wprm_custom_and_total_times_are_imported( $times, $expected ) {
        $GLOBALS['_cooked_test_post_meta'][50] = $times;

        try {
            Cooked_Recipe_Maker_Recipes::import_recipe( 50 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][50], $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( $expected, [ $saved['prep_time'], $saved['cook_time'], $saved['rest_time'], $saved['total_time'] ] );
    }

    public function wprm_times() {
        $list = serialize(
            [
                [ 'label' => 'Marinate', 'time' => 60, 'zero' => false ],
                [ 'label' => 'Rest', 'time' => 15, 'zero' => false ],
            ]
        );

        return [
            'custom time and total' => [ [ 'wprm_prep_time' => '10', 'wprm_cook_time' => '20', 'wprm_custom_time' => '60', 'wprm_total_time' => '90' ], [ 10, 20, 60, 90 ] ],
            'total of its own'      => [ [ 'wprm_prep_time' => '10', 'wprm_cook_time' => '20', 'wprm_total_time' => '45' ], [ 10, 20, 0, 45 ] ],
            'no total'              => [ [ 'wprm_prep_time' => '10', 'wprm_cook_time' => '20', 'wprm_custom_time' => '60', 'wprm_total_time' => '0' ], [ 10, 20, 60, 90 ] ],
            'several custom times'  => [ [ 'wprm_prep_time' => '10', 'wprm_custom_time' => '60', 'wprm_custom_times' => $list ], [ 10, 0, 75, 85 ] ],
            'empty list'            => [ [ 'wprm_prep_time' => '10', 'wprm_custom_time' => '0', 'wprm_custom_times' => serialize( [] ) ], [ 10, 0, 0, 10 ] ],
        ];
    }

    /**
     * @dataProvider servings
     */
    public function test_servings_are_imported( $importer, $meta, $expected ) {
        $GLOBALS['_cooked_test_post_meta'][50] = $meta;

        try {
            $importer::import_recipe( 50 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][50], $GLOBALS['_cooked_test_post_meta'][1] );
        }

        $this->assertSame( $expected, $saved['nutrition']['servings'] );
    }

    public function servings() {
        $delicious = static function ( $fields ) {
            return [ 'delicious_recipes_metadata' => serialize( $fields ) ];
        };

        return [
            'WP Delicious yield'              => [ Cooked_Delicious_Recipes::class, $delicious( [ 'noOfServings' => '4' ] ), '4' ],
            'WP Delicious yield before label' => [ Cooked_Delicious_Recipes::class, $delicious( [ 'noOfServings' => '4', 'servings' => '2' ] ), '4' ],
            'WP Delicious label only'         => [ Cooked_Delicious_Recipes::class, $delicious( [ 'noOfServings' => '', 'servings' => '2' ] ), '2' ],
            'WP Delicious fraction'           => [ Cooked_Delicious_Recipes::class, $delicious( [ 'noOfServings' => '2.5' ] ), '2.5' ],
            'WP Delicious none'               => [ Cooked_Delicious_Recipes::class, $delicious( [ 'prepTime' => '5' ] ), '' ],
            'WP Recipe Maker'                 => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_servings' => '4' ], '4' ],
            'WP Recipe Maker fraction'        => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_servings' => '2.5' ], '2.5' ],
            'WP Recipe Maker not set'         => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_servings' => '0' ], '' ],
            'WP Recipe Maker none'            => [ Cooked_Recipe_Maker_Recipes::class, [], '' ],
        ];
    }

    /**
     * @dataProvider serving_sizes
     */
    public function test_serving_size_keeps_its_unit_and_fraction( $importer, $meta, $expected, $settings = [] ) {
        $GLOBALS['_cooked_test_post_meta'][50] = $meta;
        update_option( 'wprm_settings', $settings );

        try {
            $importer::import_recipe( 50 );
            $saved = $GLOBALS['_cooked_test_post_meta'][1]['_recipe_settings'];
        } finally {
            unset( $GLOBALS['_cooked_test_post_meta'][50], $GLOBALS['_cooked_test_post_meta'][1], $GLOBALS['_cooked_test_options']['wprm_settings'] );
        }

        $this->assertSame( $expected, $saved['nutrition']['serving_size'] );
    }

    public function serving_sizes() {
        $delicious = static function ( $size ) {
            return [ 'delicious_recipes_metadata' => serialize( [ 'servingSize' => $size ] ) ];
        };

        return [
            'WP Delicious unit'            => [ Cooked_Delicious_Recipes::class, $delicious( '100 g' ), '100 g' ],
            'WP Delicious fraction'        => [ Cooked_Delicious_Recipes::class, $delicious( '1/2 cup' ), '1/2 cup' ],
            'WP Delicious empty'           => [ Cooked_Delicious_Recipes::class, $delicious( '' ), '' ],
            'WP Recipe Maker unit'         => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_nutrition_serving_size' => '1.5', 'wprm_nutrition_serving_unit' => ' cups' ], '1.5 cups' ],
            'WP Recipe Maker no unit'      => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_nutrition_serving_size' => '150', 'wprm_nutrition_serving_unit' => '' ], '150 g' ],
            'WP Recipe Maker default unit' => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_nutrition_serving_size' => '150' ], '150 ml', [ 'nutrition_default_serving_unit' => 'ml' ] ],
            'WP Recipe Maker no default'   => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_nutrition_serving_size' => '150' ], '150', [ 'nutrition_default_serving_unit' => '' ] ],
            'WP Recipe Maker no size'      => [ Cooked_Recipe_Maker_Recipes::class, [ 'wprm_nutrition_serving_size' => '', 'wprm_nutrition_serving_unit' => 'g' ], '' ],
        ];
    }
}
