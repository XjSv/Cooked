<?php

class RecipeButtonsTest extends FilterTestCase {

    private $shortcodes;

    protected function setUp(): void {
        parent::setUp();
        $this->shortcodes           = new Cooked_Shortcodes();
        $GLOBALS['recipe_settings'] = null;
        $this->seed_recipe( 41 );
        $this->seed_recipe( 42 );
        $this->seed_recipe( 43, 'draft' );
        $GLOBALS['_cooked_test_posts'][44] = $this->post( 44, 'page', '' );
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
    }

    protected function tearDown(): void {
        unset( $GLOBALS['post'], $GLOBALS['_cooked_test_is_feed'], $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['_cooked_test_password_required'] );
        parent::tearDown();
    }

    private function seed_recipe( $post_id, $status = 'publish' ) {
        $GLOBALS['_cooked_test_posts'][ $post_id ] = $this->post( $post_id, 'cp_recipe', '', $status );
    }

    private function post( $post_id, $post_type, $content, $status = 'publish' ) {
        $post = new WP_Post();
        foreach ( [ 'ID' => $post_id, 'post_title' => 'Post ' . $post_id, 'post_type' => $post_type, 'post_status' => $status, 'post_content' => $content ] as $field => $value ) {
            $post->$field = $value;
        }

        return $post;
    }

    private function jump( $content, $atts = [] ) {
        $GLOBALS['post'] = $this->post( 7, 'post', $content );

        return $this->shortcodes->cooked_jump_to_recipe_shortcode( $atts );
    }

    private function print_button( $content, $atts = [] ) {
        $GLOBALS['post'] = $this->post( 7, 'post', $content );

        return $this->shortcodes->cooked_print_recipe_shortcode( $atts );
    }

    public function test_jump_goes_to_the_first_published_recipe_of_the_post() {
        $content = '[cooked-recipe id="43"]<!-- wp:cooked/recipe {"id":42} /-->[cooked-recipe id="41"]';

        $this->assertStringContainsString( 'href="#cooked-recipe-embed-42"', $this->jump( $content ) );
        $this->assertStringContainsString( 'href="#cooked-recipe-embed-41"', $this->jump( $content, [ 'id' => '41' ] ) );
    }

    public function test_jump_prints_nothing_without_the_recipe_on_the_page() {
        $this->assertSame( '', $this->jump( 'No recipe here' ) );
        $this->assertSame( '', $this->jump( '[cooked-recipe-card id="41"]' ) );
        $this->assertSame( '', $this->jump( '[cooked-recipe id="41"]', [ 'id' => '42' ] ) );
        $this->assertSame( '', $this->jump( '[cooked-recipe id="43"]', [ 'id' => '43' ] ) );

        $GLOBALS['_cooked_test_is_feed'] = true;
        $this->assertSame( '', $this->jump( '[cooked-recipe id="41"]' ) );
    }

    public function test_the_text_can_be_changed_and_is_escaped() {
        $content = '[cooked-recipe id="41"]';

        $this->assertStringContainsString( '>Jump to Recipe<', $this->jump( $content, [ 'text' => ' ' ] ) );
        $this->assertStringContainsString( '&lt;b&gt;Go', $this->jump( $content, [ 'text' => '<b>Go' ] ) );
        $this->assertStringContainsString( '>Print<', $this->print_button( $content ) );
        $this->assertStringContainsString( '&lt;b&gt;Go', $this->print_button( $content, [ 'text' => '<b>Go' ] ) );
    }

    public function test_print_uses_the_id_then_the_current_recipe_then_the_first_in_the_post() {
        $content = '[cooked-recipe id="41"]';

        $this->assertStringContainsString( '/recipe/41/', $this->print_button( $content ) );
        $this->assertStringContainsString( '/recipe/42/', $this->print_button( $content, [ 'id' => '42' ] ) );

        $GLOBALS['recipe_settings'] = [ 'id' => 42 ];
        $this->assertStringContainsString( '/recipe/42/', $this->print_button( $content ) );
        $GLOBALS['recipe_settings'] = null;

        $GLOBALS['post'] = get_post( 42 );
        $this->assertStringContainsString( '/recipe/42/', $this->shortcodes->cooked_print_recipe_shortcode( [] ) );
    }

    public function test_print_needs_a_recipe_the_visitor_may_see() {
        $this->assertSame( '', $this->print_button( 'No recipe here' ) );
        $this->assertSame( '', $this->print_button( '', [ 'id' => '43' ] ) );
        $this->assertSame( '', $this->print_button( '', [ 'id' => '44' ] ) );

        $GLOBALS['_cooked_test_password_required'] = true;
        $this->assertSame( '', $this->print_button( '', [ 'id' => '41' ] ) );
    }

    public function test_print_uses_the_page_when_recipes_are_not_public() {
        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_public_recipes' ];

        $output = $this->print_button( '[cooked-recipe id="41"]' );
        $this->assertStringContainsString( '/recipe/7/?', $output );
        $this->assertStringContainsString( 'cooked_print=41', $output );
        $this->assertSame( '', $this->print_button( '[cooked-recipe id="41"]', [ 'id' => '42' ] ) );
    }

    public function test_embedded_recipes_keep_the_order_of_the_content() {
        $content = '<!-- wp:cooked/recipe /-->[cooked-recipe id=42]<!-- wp:cooked/recipe {"id":41} /-->[cooked-recipe id="42"]';

        $this->assertSame( [ 42, 41 ], Cooked_Recipes::embedded_recipe_ids( $content ) );
        $this->assertSame( [], Cooked_Recipes::embedded_recipe_ids( '' ) );
    }
}
