<?php

use Cooked\Frontend\RecipeEmbed;

class RecipeEmbedTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_query']                 = (object) [ 'query' => [] ];
        $GLOBALS['_cooked_test_is_singular'] = false;
        $GLOBALS['_cooked_test_is_feed']     = false;
        $GLOBALS['wp_embed']                 = new class() {
            public function autoembed( $content ) {
                return $content;
            }
        };
        $this->seed_recipe( 41 );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_embed'], $GLOBALS['_cooked_test_is_singular'], $GLOBALS['_cooked_test_current_user_can'], $GLOBALS['_cooked_test_password_required'] );
        parent::tearDown();
    }

    private function seed_recipe( $post_id, $status = 'publish' ) {
        $post = new WP_Post();
        foreach ( [ 'ID' => $post_id, 'post_title' => 'Recipe ' . $post_id, 'post_type' => 'cp_recipe', 'post_status' => $status ] as $field => $value ) {
            $post->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][ $post_id ] = $post;
        $GLOBALS['_cooked_test_post_meta'][ $post_id ]['_recipe_settings'] = [
            'cooked_version' => COOKED_VERSION,
            'content'        => 'LAYOUT[cooked-ingredients]',
            'nutrition'      => [ 'servings' => 1 ],
        ];
    }

    private function requested_status( $preview ) {
        RecipeEmbed::render( 41, '', $preview );

        return $GLOBALS['_cooked_test_last_query']['post_status'];
    }

    public function test_shortcodes_of_the_layout_only_stay_outside_a_page_in_a_preview() {
        $this->assertStringContainsString( 'LAYOUT[cooked-ingredients]', RecipeEmbed::render( 41, '', true ) );

        $output = RecipeEmbed::render( 41 );
        $this->assertStringContainsString( 'LAYOUT', $output );
        $this->assertStringNotContainsString( '[cooked-ingredients]', $output );
    }

    public function test_a_preview_prints_no_schema() {
        $GLOBALS['_cooked_test_is_singular'] = true;

        $this->assertStringContainsString( 'application/ld+json', RecipeEmbed::render( 41 ) );
        $this->assertStringNotContainsString( 'application/ld+json', RecipeEmbed::render( 41, '', true ) );
    }

    /**
     * @dataProvider pages_with_parts
     */
    public function test_a_recipe_in_parts_gets_one_schema( $expected, $tags, $full, $preview ) {
        $shown = new ReflectionProperty( RecipeEmbed::class, 'shown' );
        $shown->setAccessible( true );
        $shown->setValue( null, [] );
        $GLOBALS['_cooked_test_is_singular'] = true;
        $GLOBALS['recipe_settings']          = null;

        foreach ( $tags as $tag ) {
            $shortcode = RecipeEmbed::render_part( 41, $tag, [], $preview );
            $this->assertSame( "[$tag" . ( $preview ? '' : ' id="41"' ) . ']', $shortcode );
            RecipeEmbed::mark_part( 'HTML', $tag, $preview ? '' : [ 'id' => '41' ] );
        }
        if ( $full ) {
            RecipeEmbed::render( 41 );
        }

        ob_start();
        RecipeEmbed::print_parts_schema();
        $this->assertSame( $expected, substr_count( ob_get_clean(), 'application/ld+json' ) );
        $this->assertNull( $GLOBALS['recipe_settings'] );
    }

    public function test_a_part_without_output_gets_no_schema() {
        $shown = new ReflectionProperty( RecipeEmbed::class, 'shown' );
        $shown->setAccessible( true );
        $shown->setValue( null, [] );

        $this->assertSame( 'HTML', RecipeEmbed::mark_part( 'HTML', 'cooked-ingredients', [ 'id' => '41' ] ) );
        $this->assertSame( '', RecipeEmbed::mark_part( '', 'cooked-directions', [ 'id' => '41' ] ) );
        $this->assertSame( [ 41 => [ 'cooked-ingredients' => true ] ], $shown->getValue() );
    }

    public static function pages_with_parts() {
        return [
            'ingredients and directions' => [ 1, [ 'cooked-ingredients', 'cooked-directions', 'cooked-directions' ], false, false ],
            'only one of them'           => [ 0, [ 'cooked-ingredients', 'cooked-notes' ], false, false ],
            'with the full recipe'       => [ 0, [ 'cooked-ingredients', 'cooked-directions' ], true, false ],
            'preview'                    => [ 0, [ 'cooked-ingredients', 'cooked-directions' ], false, true ],
        ];
    }

    public function test_only_a_preview_shows_a_part_of_an_unpublished_recipe() {
        $this->seed_recipe( 41, 'draft' );
        $this->assertSame( '[cooked-notes]', RecipeEmbed::render_part( 41, 'cooked-notes', [], true ) );

        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) {
            return 'read_post' !== $capability;
        };
        $this->assertSame( '', RecipeEmbed::render_part( 41, 'cooked-notes', [], true ) );
    }

    /**
     * @dataProvider embeds_in_a_loop
     */
    public function test_an_embed_leaves_the_post_of_the_loop_around_it( $embed ) {
        $main     = new WP_Post();
        $main->ID = 7;
        $item     = new WP_Post();
        $item->ID = 8;

        $GLOBALS['wp_query']                  = new WP_Query();
        $GLOBALS['wp_query']->post            = $main;
        $GLOBALS['post']                      = $item;
        $GLOBALS['id']                        = 8;
        $GLOBALS['_cooked_test_do_shortcode'] = function ( $content ) {
            $GLOBALS['id'] = 7;
            wp_reset_postdata();
            return $content;
        };

        try {
            $embed();
            $this->assertSame( $item, $GLOBALS['post'] );
            $this->assertSame( 8, $GLOBALS['id'] );
        } finally {
            unset( $GLOBALS['post'], $GLOBALS['id'], $GLOBALS['_cooked_test_do_shortcode'] );
        }
    }

    public static function embeds_in_a_loop() {
        return [
            'full recipe'    => [ fn() => RecipeEmbed::render( 41 ) ],
            'missing recipe' => [ fn() => RecipeEmbed::render( 999 ) ],
            'part'           => [ fn() => RecipeEmbed::render_part( 41, 'cooked-info', [] ) ],
        ];
    }

    public function test_a_preview_ends_with_the_recipe() {
        $inside = null;
        $this->with_filter(
            'cooked_pre_recipe_content',
            function ( $content ) use ( &$inside ) {
                $inside = RecipeEmbed::is_preview();
                return $content;
            },
            function () {
                RecipeEmbed::render( 41, '', true );
            }
        );

        $this->assertTrue( $inside );
        $this->assertFalse( RecipeEmbed::is_preview() );
    }

    public function test_only_a_preview_shows_an_unpublished_recipe() {
        $this->seed_recipe( 41, 'draft' );

        $this->assertSame( 'publish', $this->requested_status( false ) );
        $this->assertSame( 'draft', $this->requested_status( true ) );

        $this->seed_recipe( 41, 'trash' );
        $this->assertSame( 'publish', $this->requested_status( true ) );
    }

    public function test_a_preview_keeps_unpublished_recipes_from_users_who_may_not_read_them() {
        $this->seed_recipe( 41, 'draft' );
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) {
            return 'read_post' !== $capability;
        };

        $this->assertSame( 'publish', $this->requested_status( true ) );
    }

    public function test_a_preview_asks_for_the_password_of_an_unpublished_recipe() {
        $this->seed_recipe( 41, 'draft' );
        $GLOBALS['_cooked_test_password_required'] = true;

        $output = RecipeEmbed::render( 41, '', true );
        $this->assertStringContainsString( 'post-password-form', $output );
        $this->assertStringNotContainsString( 'LAYOUT', $output );
    }

    public function test_the_message_for_a_missing_recipe_holds_no_shortcode_that_would_run_again() {
        $GLOBALS['_cooked_test_posts'] = [];

        $output = RecipeEmbed::render( 41 );
        $this->assertStringContainsString( '&#91;cooked-recipe id="41"&#93;', $output );
        $this->assertStringNotContainsString( '[cooked-recipe', $output );
    }

    /**
     * @dataProvider embedding_content
     */
    public function test_finds_the_embedded_recipe( $expected, $content ) {
        $this->assertSame( $expected, Cooked_Recipes::content_has_self_recipe_embed_shortcode( $content, 41 ) );
    }

    public function embedding_content() {
        return [
            'shortcode'                 => [ true, 'Text [cooked-recipe id="41"]' ],
            'second shortcode'          => [ true, '[cooked-recipe id=5][cooked-recipe layout="classic" id=41]' ],
            'other shortcode'           => [ false, '[cooked-recipe id="410"]' ],
            'recipe card'               => [ false, '[cooked-recipe-card id="41"]' ],
            'block'                     => [ true, '<!-- wp:cooked/recipe {"id":41} /-->' ],
            'block with options'        => [ true, '<!-- wp:cooked/recipe {"style":{"spacing":{"margin":"1"}},"layout":"classic","id":41} /-->' ],
            'second block in a group'   => [ true, "<!-- wp:cooked/recipe {\"id\":5} /-->\n<!-- wp:group {\"id\":7} --><div><!-- wp:cooked/recipe {\"id\":41} /--></div><!-- /wp:group -->" ],
            'other block'               => [ false, '<!-- wp:cooked/recipe {"id":410} /-->' ],
            'nested ID is not a recipe' => [ false, '<!-- wp:cooked/recipe {"id":5,"style":{"id":41}} /-->' ],
            'part of a recipe'          => [ false, '<!-- wp:cooked/recipe-ingredients {"id":41} /-->' ],
            'block without a recipe'    => [ false, '<!-- wp:cooked/recipe /--><!-- wp:image {"id":41} /-->' ],
            'text'                      => [ false, 'wp:cooked/recipe {"id":41}' ],
        ];
    }
}
