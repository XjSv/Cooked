<?php

use Cooked\Blocks\Blocks;
use Cooked\Blocks\PostRecipes;
use Cooked\Frontend\Roundup;

require_once dirname( __DIR__ ) . '/framework/blocks-api.php';

class RoundupTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_cooked_test_is_singular']      = true;
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        $this->forget_urls();
        foreach ( [ 41, 42, 43 ] as $recipe_id ) {
            $this->seed( $recipe_id, 'cp_recipe' );
        }
    }

    protected function tearDown(): void {
        $this->forget_urls();
        unset( $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['_cooked_test_queried_object_id'] );
        parent::tearDown();
    }

    private function forget_urls() {
        $urls = new ReflectionProperty( Roundup::class, 'urls' );
        $urls->setAccessible( true );
        $urls->setValue( null, [] );
    }

    private function seed( $post_id, $post_type, $content = '' ) {
        $post = new WP_Post();
        foreach ( [ 'ID' => $post_id, 'post_title' => 'Post ' . $post_id, 'post_type' => $post_type, 'post_status' => 'publish', 'post_content' => $content ] as $field => $value ) {
            $post->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][ $post_id ] = $post;
        if ( 'cp_recipe' === $post_type ) {
            $GLOBALS['_cooked_test_post_meta'][ $post_id ]['_recipe_settings'] = [ 'cooked_version' => COOKED_VERSION ];
        }
    }

    private function shortcode( $atts, $content = null ) {
        return ( new Cooked_Shortcodes() )->cooked_roundup_shortcode( $atts, $content );
    }

    private function links( $html ) {
        preg_match_all( '#href="http://example.com/recipe/(\d+)/#', $html, $matches );

        return array_map( 'intval', $matches[1] );
    }

    private function schema_urls() {
        ob_start();
        Roundup::print_schema();
        $output = ob_get_clean();
        if ( '' === $output ) {
            return [];
        }

        $schema = json_decode( strip_tags( $output ), true );
        $this->assertSame( 'ItemList', $schema['@type'] );
        $this->assertSame( range( 1, count( $schema['itemListElement'] ) ), array_column( $schema['itemListElement'], 'position' ) );

        return array_column( $schema['itemListElement'], 'url' );
    }

    public function test_the_short_form_numbers_the_recipes_in_order() {
        $html = $this->shortcode( [ 'recipes' => '42, 41' ] );

        $this->assertSame( [ 42, 41 ], $this->links( $html ) );
        $this->assertStringContainsString( 'aria-hidden="true">2</span>', $html );
        $this->assertStringNotContainsString( 'cooked-roundup-note', $html );
        $this->assertStringNotContainsString( 'cooked-roundup-number', $this->shortcode( [ 'recipes' => '42', 'numbers' => 'false' ] ) );
        $this->assertSame( '', $this->shortcode( [] ) );
    }

    public function test_the_long_form_keeps_each_note_with_its_recipe() {
        $html = $this->shortcode(
            [],
            "</p>\n[cooked-roundup-item id=\"41\" /]<br />\n[cooked-roundup-item id=\"43\"]\n<p>[cooked-roundup-item id=\"42\"]</p>\n<p>My <b>note</b></p>\n<p>[/cooked-roundup-item]</p>"
        );

        $this->assertSame( [ 41, 43, 42 ], $this->links( $html ) );
        $this->assertSame( 1, substr_count( $html, 'cooked-roundup-note' ) );
        $this->assertStringContainsString( '<div class="cooked-roundup-note"><p>My <b>note</b></p></div>', $html );
        $this->assertGreaterThan( strpos( $html, '/recipe/42/' ), strpos( $html, 'My <b>note</b>' ) );
    }

    public function test_the_schema_covers_every_roundup_on_the_page_once() {
        $this->shortcode( [ 'recipes' => '41' ] );
        $this->assertSame( [], $this->schema_urls() );

        $this->shortcode( [ 'recipes' => '42,41' ] );
        $this->assertSame( [ get_permalink( 41 ), get_permalink( 42 ) ], $this->schema_urls() );

        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_schema_output' ];
        $this->assertSame( [], $this->schema_urls() );
        $GLOBALS['_cooked_settings']['advanced'] = [];

        $GLOBALS['_cooked_test_is_singular'] = false;
        $this->assertSame( [], $this->schema_urls() );
    }

    public function test_the_schema_leaves_out_recipes_that_visitors_cannot_see() {
        $GLOBALS['_cooked_test_password_required'] = [ 42 ];

        $this->assertSame( [ 41, 42, 43 ], $this->links( $this->shortcode( [ 'recipes' => '41,42,43' ] ) ) );
        $this->assertSame( [ get_permalink( 41 ), get_permalink( 43 ) ], $this->schema_urls() );
    }

    public function test_a_recipe_created_in_a_post_links_to_the_post() {
        $this->seed( 5, 'post', '[cooked-recipe id="41"]' );
        $GLOBALS['_cooked_test_post_meta'][41][ PostRecipes::META_KEY ] = 5;

        $this->assertSame( [ 5, 42, 43 ], $this->links( $this->shortcode( [ 'recipes' => '41,42,43' ] ) ) );
        $this->assertSame( [ get_permalink( 5 ), get_permalink( 42 ), get_permalink( 43 ) ], $this->schema_urls() );

        // The page of the roundup is not in its own list.
        $GLOBALS['_cooked_test_queried_object_id'] = 5;
        $this->assertSame( [ get_permalink( 42 ), get_permalink( 43 ) ], $this->schema_urls() );
    }

    public function test_the_block_shows_its_notes_and_options() {
        $html = Blocks::render_roundup(
            [
                'items'       => [ [ 'id' => 42, 'note' => 'See [x]' ], [ 'id' => 41 ], [] ],
                'numbers'     => false,
                'showImage'   => true,
                'showExcerpt' => true,
                'showAuthor'  => false,
            ]
        );

        $this->assertStringStartsWith( '<div class="wp-block"><div class="cooked-roundup" role="list">', $html );
        $this->assertSame( [ 42, 41 ], $this->links( $html ) );
        $this->assertStringContainsString( 'See &#91;x]', $html );
        $this->assertStringNotContainsString( 'cooked-roundup-number', $html );
        $this->assertStringNotContainsString( 'cooked-recipe-card-author', $html );
        $this->assertSame( '', Blocks::render_roundup( [] ) );
    }

    public function test_a_roundup_does_not_count_as_showing_its_recipes() {
        $content = '<!-- wp:cooked/roundup {"items":[{"id":41,"note":""}]} /-->[cooked-roundup recipes="42"][cooked-roundup][cooked-roundup-item id="43"][/cooked-roundup]';

        $this->assertSame( [], Cooked_Recipes::shown_recipe_ids( $content ) );
    }
}
