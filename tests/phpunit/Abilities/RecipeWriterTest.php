<?php

use Cooked\Abilities\RecipeReader;
use Cooked\Abilities\RecipeWriter;
use Cooked\Plugin;

class RecipeWriterTest extends FilterTestCase {

    const STORED = [
        'cooked_version'    => '2.0.0',
        'excerpt'           => 'Old excerpt',
        'hide_step_amounts' => '1',
        'gallery'           => [ 'type' => 'cooked' ],
        'prep_time'         => 10,
        'cook_time'         => 20,
        'total_time'        => 30,
        'nutrition'         => [ 'servings' => '4', 'calories' => '120' ],
        'ingredients'       => [
            'i1' => [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'flour', 'url' => 'https://example.com/flour' ],
            'i2' => [ 'amount' => '1', 'measurement' => 'tsp', 'name' => 'salt' ],
        ],
        'directions'        => [
            'd1' => [ 'content' => 'Mix.', 'image' => '55' ],
        ],
    ];

    private $instance;

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_query']               = new WP_Query();
        $GLOBALS['_cooked_test_logged_in'] = true;

        $this->instance = new ReflectionProperty( Plugin::class, 'instance' );
        $this->instance->setAccessible( true );
        $plugin              = ( new ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
        $plugin->recipe_meta = new Cooked_Recipe_Meta();
        $this->instance->setValue( null, $plugin );

        $GLOBALS['_cooked_test_deleted_posts']  = [];
        $GLOBALS['_cooked_test_on_insert_post'] = function ( $postarr ) {
            $GLOBALS['_cooked_test_posts'][801] = (object) ( [ 'ID' => 801 ] + $postarr );
            return 801;
        };
        $GLOBALS['_cooked_test_on_update_post'] = function ( $postarr ) {
            foreach ( $postarr as $field => $value ) {
                $GLOBALS['_cooked_test_posts'][ $postarr['ID'] ]->$field = $value;
            }
        };
    }

    protected function tearDown(): void {
        $this->instance->setValue( null, null );
        unset( $GLOBALS['wp_query'], $GLOBALS['recipe_settings'], $GLOBALS['_cooked_test_on_insert_post'], $GLOBALS['_cooked_test_on_update_post'], $GLOBALS['_cooked_test_deleted_posts'] );
        parent::tearDown();
    }

    private function stored( $status = 'draft', $settings = self::STORED ) {
        $GLOBALS['_cooked_test_posts'][801] = (object) [
            'ID'           => 801,
            'post_title'   => 'Old title',
            'post_type'    => 'cp_recipe',
            'post_status'  => $status,
            'post_author'  => 1,
            'post_date'    => '2024-01-15 10:00:00',
            'post_excerpt' => '',
            'post_content' => '',
        ];
        $GLOBALS['_cooked_test_post_meta'][801]['_recipe_settings'] = $settings;
    }

    private function saved() {
        return $GLOBALS['_cooked_test_post_meta'][801]['_recipe_settings'] ?? null;
    }

    public function test_creates_a_draft_of_the_current_user() {
        $result = RecipeWriter::create(
            [
                'title'       => 'Cake \ "one"',
                'post_status' => 'publish',
                'status'      => 'publish',
                'servings'    => 6,
                'prep_time'   => 10,
                'cook_time'   => 25,
                'ingredients' => [
                    [ 'heading' => 'Batter' ],
                    [ 'amount' => 0.5, 'unit' => 'cups', 'name' => 'sugar', 'substitutions' => [ [ 'amount' => '1/3', 'unit' => 'cup', 'name' => 'honey' ] ] ],
                    [ 'amount' => 1, 'unit' => 'splash', 'name' => 'milk' ],
                ],
                'directions'  => [ [ 'text' => '<script>x</script>Mix.' ] ],
            ]
        );

        $post = $GLOBALS['_cooked_test_inserted_posts'][0];
        $this->assertSame( [ 'cp_recipe', 'draft', 1, 'Cake \ "one"' ], [ $post['post_type'], $post['post_status'], $post['post_author'], $post['post_title'] ] );
        $this->assertSame( 'draft', $result['status'] );

        $saved       = $this->saved();
        $ingredients = array_values( $saved['ingredients'] );
        $this->assertSame( '6', $saved['nutrition']['servings'] );
        $this->assertSame( 35, $saved['total_time'] );
        $this->assertSame( 'Batter', $ingredients[0]['section_heading_name'] );
        $this->assertSame( [ '0.5', 'cup', 'sugar' ], [ $ingredients[1]['amount'], $ingredients[1]['measurement'], $ingredients[1]['name'] ] );
        $this->assertSame( 'honey', $ingredients[1]['sub_name'] );
        $this->assertSame( 'splash milk', $ingredients[2]['name'] );
        $this->assertStringNotContainsString( '<script>', json_encode( $saved ) );
        $this->assertNotEmpty( get_post_meta( 801, '_cooked_template', true ) );
        $this->assertArrayNotHasKey( 'content', $saved );
    }

    public function test_a_failed_save_leaves_no_draft_behind() {
        $GLOBALS['_cooked_test_on_update_post'] = function () {
            throw new RuntimeException( 'Another plugin failed.' );
        };

        try {
            RecipeWriter::create( [ 'title' => 'Cake' ] );
            $this->fail( 'The error was hidden.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( [ 801 ], $GLOBALS['_cooked_test_deleted_posts'] );
        }
    }

    /** @dataProvider malformed_input */
    public function test_malformed_input_creates_nothing( $input ) {
        $this->assertSame( 'cooked_invalid_recipe', RecipeWriter::create( $input + [ 'title' => 'Cake' ] )->get_error_code() );
        $this->assertSame( [], $GLOBALS['_cooked_test_inserted_posts'] );
    }

    public static function malformed_input() {
        $ingredient = function ( $item ) {
            return [ [ 'ingredients' => [ $item ] ] ];
        };
        return [
            'no title'         => [ [ 'title' => ' ' ] ],
            'title of tags'    => [ [ 'title' => '<b></b>' ] ],
            'range'            => $ingredient( [ 'amount' => '1-2', 'name' => 'eggs' ] ),
            'words'            => $ingredient( [ 'amount' => 'a pinch', 'name' => 'salt' ] ),
            'zero denominator' => $ingredient( [ 'amount' => '1/0', 'name' => 'salt' ] ),
            'trailing text'    => $ingredient( [ 'amount' => '1; 2', 'name' => 'salt' ] ),
            'no name'          => $ingredient( [ 'amount' => '1' ] ),
            'array as name'    => $ingredient( [ 'name' => [ 'flour' ] ] ),
            'string'           => $ingredient( 'flour' ),
            'null'             => $ingredient( null ),
            'name and heading' => $ingredient( [ 'name' => 'salt', 'heading' => 'Dough' ] ),
            'bad substitute'   => $ingredient( [ 'name' => 'salt', 'substitutions' => [ [ 'amount' => '1-2', 'name' => 'soy sauce' ] ] ] ),
            'nameless sub'     => $ingredient( [ 'name' => 'salt', 'substitutions' => [ 'soy sauce' ] ] ),
            'empty step'       => [ [ 'directions' => [ [ 'text' => ' ' ] ] ] ],
        ];
    }

    /** @dataProvider single_amounts */
    public function test_single_amounts_are_accepted( $amount ) {
        $this->assertIsArray( RecipeWriter::create( [ 'title' => 'Cake', 'ingredients' => [ [ 'amount' => $amount, 'name' => 'eggs' ] ] ] ) );
    }

    public static function single_amounts() {
        return [ [ 2 ], [ 0.25 ], [ '2' ], [ '0.5' ], [ '1,5' ], [ '1/2' ], [ '1 1/2' ], [ '½' ], [ '1½' ], [ '1 ½' ], [ '' ] ];
    }

    public function test_update_keeps_everything_that_is_not_sent() {
        $this->stored();

        RecipeWriter::update( [ 'id' => 801, 'title' => 'New title', 'servings' => 8 ] );

        $expected                          = self::STORED;
        $expected['cooked_version']        = COOKED_VERSION;
        $expected['nutrition']['servings'] = '8';
        $saved                             = $this->saved();
        foreach ( $expected as $field => $value ) {
            if ( 'ingredients' !== $field ) {
                $this->assertEquals( $value, $saved[ $field ], $field );
            }
        }
        $this->assertSame( 'https://example.com/flour', $saved['ingredients']['i1']['url'] );
        $this->assertSame( 'New title', $GLOBALS['_cooked_test_posts'][801]->post_title );
    }

    public function test_items_with_a_key_keep_what_the_fields_do_not_cover() {
        $this->stored();

        RecipeWriter::update(
            [
                'id'          => 801,
                'ingredients' => [
                    [ 'key' => 'i1', 'amount' => '3' ],
                    [ 'name' => 'water' ],
                ],
                'directions'  => [ [ 'key' => 'd1', 'text' => 'Mix well.' ] ],
            ]
        );

        $saved = $this->saved();
        $this->assertCount( 2, $saved['ingredients'] );
        $this->assertArrayNotHasKey( 'i2', $saved['ingredients'] );
        $this->assertSame( [ '3', 'cup', 'flour', 'https://example.com/flour' ], array_map( function ( $field ) use ( $saved ) { return $saved['ingredients']['i1'][ $field ]; }, [ 'amount', 'measurement', 'name', 'url' ] ) );
        $this->assertSame( [ 'Mix well.', '55' ], [ $saved['directions']['d1']['content'], $saved['directions']['d1']['image'] ] );
    }

    public function test_an_empty_list_removes_the_items() {
        $this->stored();
        RecipeWriter::update( [ 'id' => 801, 'ingredients' => [] ] );

        $this->assertEmpty( $this->saved()['ingredients'] ?? [] );
        $this->assertNotEmpty( $this->saved()['directions'] );
    }

    public function test_the_total_time_follows_unless_it_was_set() {
        $this->stored();
        RecipeWriter::update( [ 'id' => 801, 'cook_time' => 40 ] );
        $this->assertSame( 50, $this->saved()['total_time'] );

        $this->stored( 'draft', [ 'total_time' => 90 ] + self::STORED );
        RecipeWriter::update( [ 'id' => 801, 'cook_time' => 40 ] );
        $this->assertSame( 90, $this->saved()['total_time'] );
    }

    public function test_the_total_time_follows_decimal_minutes() {
        $this->stored( 'draft', [ 'prep_time' => 7.5, 'cook_time' => 22.5, 'total_time' => 30 ] + self::STORED );
        RecipeWriter::update( [ 'id' => 801, 'cook_time' => 25 ] );

        $this->assertSame( 32.5, $this->saved()['total_time'] );
    }

    public function test_a_recipe_as_it_was_read_can_be_saved_again() {
        $settings               = [ 'prep_time' => 7.5, 'total_time' => 27.5, 'difficulty_level' => '2' ] + self::STORED;
        $settings['directions'] = [ 'd0' => [ 'section_heading_name' => 'Bake' ] ] + $settings['directions'] + [ 'd2' => [ 'content' => '' ] ];
        $this->stored( 'draft', $settings );

        $recipe = RecipeReader::get( [ 'id' => 801 ] );
        $result = RecipeWriter::update( [ 'nutrition' => (array) $recipe['nutrition'] ] + $recipe );

        $this->assertIsArray( $result );
        $this->assertEquals( $recipe, RecipeReader::get( [ 'id' => 801 ] ) );
        $this->assertSame( '55', $this->saved()['directions']['d1']['image'] );

        RecipeWriter::update( [ 'id' => 801, 'difficulty' => 0 ] );
        $this->assertSame( 0, RecipeReader::get( [ 'id' => 801 ] )['difficulty'] );
    }

    /** @dataProvider refused_statuses */
    public function test_update_refuses_everything_but_drafts( $status, $code ) {
        $this->stored( $status );

        $result = RecipeWriter::update( [ 'id' => 801, 'title' => 'New title' ] );

        $this->assertSame( $code, $result->get_error_code() );
        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertSame( self::STORED, $this->saved() );
    }

    public static function refused_statuses() {
        return [
            [ 'publish', 'cooked_recipe_not_draft' ],
            [ 'future', 'cooked_recipe_not_draft' ],
            [ 'private', 'cooked_recipe_not_draft' ],
            [ 'trash', 'cooked_recipe_not_found' ],
        ];
    }

    public function test_a_recipe_waiting_for_review_becomes_a_draft() {
        $this->stored( 'pending' );

        $this->assertSame( 'draft', RecipeWriter::update( [ 'id' => 801, 'excerpt' => 'New' ] )['status'] );
    }

    public function test_update_checks_the_recipe_itself() {
        $this->stored();
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) {
            return 'edit_post' !== $capability;
        };

        $this->assertSame( 'cooked_recipe_forbidden', RecipeWriter::update( [ 'id' => 801, 'title' => 'New title' ] )->get_error_code() );
        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }

    public function test_an_invalid_title_changes_nothing() {
        $this->stored( 'pending' );

        $this->assertSame( 'cooked_invalid_recipe', RecipeWriter::update( [ 'id' => 801, 'title' => '' ] )->get_error_code() );
        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }
}
