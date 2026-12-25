<?php

use Cooked\Blocks\RecipeField;
use Cooked\Plugin;

require_once dirname( __DIR__ ) . '/framework/rest-api.php';

class RecipeFieldTest extends FilterTestCase {

    const STORED = [
        'cooked_version' => '1.0.0',
        'content'        => '[cooked-ingredients]',
        'excerpt'        => '<b>Old</b> excerpt',
        'notes'          => 'Old notes',
        'prep_time'      => 10,
        'guest_name'     => 'Ana',
        'guest_email'    => 'ana@example.com',
        'nutrition'      => [ 'servings' => '4', 'calories' => '120' ],
        'ingredients'    => [
            '902' => [ 'amount' => '2', 'measurement' => 'cup', 'name' => 'flour', 'url' => 'https://example.com/flour', 'description' => 'Sifted' ],
            '101' => [ 'section_heading_name' => 'Topping' ],
            'i3'  => [ 'amount' => '1', 'measurement' => 'tsp', 'name' => 'salt' ],
        ],
        'directions'     => [ 'd1' => [ 'content' => '<b>Mix.</b>' ] ],
    ];

    private $instance;

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_logged_in'] = true;

        $this->instance = new ReflectionProperty( Plugin::class, 'instance' );
        $this->instance->setAccessible( true );
        $plugin              = ( new ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
        $plugin->recipe_meta = new Cooked_Recipe_Meta();
        $this->instance->setValue( null, $plugin );

        $this->store( self::STORED );
    }

    protected function tearDown(): void {
        $this->instance->setValue( null, null );
        unset( $GLOBALS['recipe_settings'], $GLOBALS['_cooked_test_rest_fields'], $GLOBALS['_cooked_test_post_lock'] );
        parent::tearDown();
    }

    private function store( $settings ) {
        $GLOBALS['_cooked_test_post_meta'][801] = [ '_recipe_settings' => $settings ];
    }

    private function saved() {
        return $GLOBALS['_cooked_test_post_meta'][801]['_recipe_settings'];
    }

    private function deny( ...$denied ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) use ( $denied ) {
            return ! in_array( $capability, $denied, true );
        };
    }

    private function get( $context = 'edit' ) {
        return RecipeField::get( [ 'id' => 801 ], RecipeField::NAME, [ 'context' => $context ] );
    }

    private function update( $submitted ) {
        return RecipeField::update( $submitted, (object) [ 'ID' => 801 ] );
    }

    public function test_the_field_is_only_in_the_edit_context() {
        RecipeField::register();

        $this->assertSame( [ 'edit' ], $GLOBALS['_cooked_test_rest_fields']['cp_recipe'][ RecipeField::NAME ]['schema']['context'] );
        $this->assertNull( $this->get( 'view' ) );
    }

    public function test_a_recipe_the_user_can_only_read_shows_no_settings() {
        $this->deny( 'edit_post' );

        $this->assertNull( $this->get() );
    }

    public function test_shows_where_a_recipe_was_created_and_who_has_it_open() {
        $GLOBALS['_cooked_test_post_meta'][801]['_cooked_parent_post'] = '12';
        $info = function ( $context ) {
            return RecipeField::info( [ 'id' => 801 ], RecipeField::INFO, [ 'context' => $context ] );
        };

        $this->assertSame( [ 'post' => 12, 'is_new' => false, 'members_only' => false, 'locked_by' => '' ], $info( 'edit' ) );
        $this->assertNull( $info( 'view' ) );

        $GLOBALS['_cooked_test_post_lock'] = 7;
        $this->assertSame( 'Admin User', $info( 'edit' )['locked_by'] );

        $this->deny( 'edit_post' );
        $this->assertNull( $info( 'edit' ) );
    }

    public function test_the_guest_author_is_only_for_users_who_edit_the_recipes_of_others() {
        $this->assertSame( 'ana@example.com', $this->get()['guest_email'] );

        $this->deny( 'edit_others_posts' );
        $this->assertArrayNotHasKey( 'guest_name', $this->get() );
        $this->assertArrayNotHasKey( 'guest_email', $this->get() );
    }

    public function test_lists_keep_their_order_and_keys_and_the_layout_is_left_out() {
        $field = $this->get();

        $this->assertSame( [ '902', '101', 'i3' ], array_column( $field['ingredients'], 'key' ) );
        $this->assertSame( 'https://example.com/flour', $field['ingredients'][0]['url'] );
        $this->assertSame( '10', $field['prep_time'] );
        $this->assertArrayNotHasKey( 'content', $field );
    }

    public function test_an_empty_recipe_has_empty_lists() {
        $this->store( '' );

        $this->assertSame( [ 'ingredients' => [], 'directions' => [] ], $this->get() );
    }

    public function test_saving_what_was_read_changes_nothing_but_the_version() {
        $this->deny( 'edit_others_posts' );

        $this->assertTrue( $this->update( json_decode( json_encode( $this->get() ), true ) ) );

        $expected = [ 'cooked_version' => COOKED_VERSION ] + self::STORED;
        $saved    = $this->saved();
        foreach ( [ 'content', 'excerpt', 'notes', 'guest_name', 'guest_email', 'nutrition', 'directions', 'cooked_version' ] as $key ) {
            $this->assertSame( $expected[ $key ], $saved[ $key ], $key );
        }
        $this->assertSame( array_keys( self::STORED['ingredients'] ), array_keys( $saved['ingredients'] ) );
    }

    public function test_an_edited_ingredient_keeps_its_key_and_the_fields_of_other_plugins() {
        $ingredients = $this->get()['ingredients'];

        $ingredients[0]['amount'] = '3';
        $this->update( [ 'ingredients' => array_reverse( $ingredients ) ] );

        $saved = $this->saved();
        $this->assertSame( [ 'i3', 101, 902 ], array_keys( $saved['ingredients'] ) );
        $this->assertSame( [ '3', 'https://example.com/flour', 'Sifted' ], [ $saved['ingredients'][902]['amount'], $saved['ingredients'][902]['url'], $saved['ingredients'][902]['description'] ] );
        $this->assertArrayNotHasKey( 'key', $saved['ingredients'][902] );
        $this->assertSame( 'Old notes', $saved['notes'] );
    }

    public function test_items_without_a_key_of_their_own_get_a_new_one() {
        $this->update(
            [
                'directions' => [
                    [ 'content' => 'One' ],
                    [ 'key' => 'd1', 'content' => 'Two' ],
                    [ 'key' => 'd1', 'content' => 'Three' ],
                    [ 'key' => [ 'x' ], 'content' => 'Four' ],
                ],
            ]
        );

        $directions = $this->saved()['directions'];
        $this->assertSame( [ 'One', 'Two', 'Three', 'Four' ], array_column( $directions, 'content' ) );
        $this->assertSame( 'Two', $directions['d1']['content'] );
    }

    public function test_an_empty_list_removes_the_items() {
        $this->update( [ 'ingredients' => [] ] );

        $this->assertArrayNotHasKey( 'ingredients', $this->saved() );
        $this->assertArrayHasKey( 'directions', $this->saved() );
    }

    public function test_the_layout_and_unknown_settings_are_not_saved() {
        $this->update( [ 'content' => 'New layout', 'cooked_version' => '0.1', 'hacked' => 'x' ] );

        $this->assertSame( self::STORED['content'], $this->saved()['content'] );
        $this->assertSame( COOKED_VERSION, $this->saved()['cooked_version'] );
        $this->assertArrayNotHasKey( 'hacked', $this->saved() );
    }

    public function test_a_recipe_from_an_old_version_is_refused() {
        $GLOBALS['_cooked_test_post_meta'][801] = [ '_cp_recipe_ingredients' => [ 'x' ] ];

        $this->assertNull( $this->get() );
        $this->assertSame( 'cooked_recipe_outdated', $this->update( [ 'notes' => 'New' ] )->get_error_code() );
        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }
}
