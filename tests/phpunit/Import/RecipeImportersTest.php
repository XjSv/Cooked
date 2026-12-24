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

    private function comment( $id, $parent, $content ) {
        return (object) [
            'comment_ID'           => (string) $id,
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
        ];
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
}
