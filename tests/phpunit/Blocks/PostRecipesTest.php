<?php

use Cooked\Blocks\PostRecipes;

require_once dirname( __DIR__ ) . '/framework/rest-api.php';

class PostRecipesTest extends FilterTestCase {

    private function add_post( $id, $type, $status, $parent = null, $content = '' ) {
        $GLOBALS['_cooked_test_posts'][ $id ] = (object) [
            'ID'           => $id,
            'post_type'    => $type,
            'post_status'  => $status,
            'post_content' => $content,
        ];
        if ( null !== $parent ) {
            $GLOBALS['_cooked_test_post_meta'][ $id ][ PostRecipes::META_KEY ] = (string) $parent;
        }

        return $GLOBALS['_cooked_test_posts'][ $id ];
    }

    /** @dataProvider needed_capabilities */
    public function test_creating_needs_every_capability( $needed ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability, $post_id = null ) use ( $needed ) {
            return $capability !== $needed && ( 'edit_post' !== $capability || 5 === $post_id );
        };

        $allowed = PostRecipes::can_create( [ 'post' => 5 ] );
        if ( null === $needed ) {
            $this->assertTrue( $allowed );
        } else {
            $this->assertSame( 'cooked_recipe_forbidden', $allowed->get_error_code() );
        }
    }

    public static function needed_capabilities() {
        return [ [ null ], [ 'edit_cooked_recipes' ], [ 'edit_posts' ], [ 'edit_post' ] ];
    }

    public function test_creates_an_auto_draft_that_belongs_to_the_post() {
        $this->add_post( 5, 'post', 'draft' );

        $response = PostRecipes::create( [ 'post' => 5 ] );

        $recipe = $GLOBALS['_cooked_test_inserted_posts'][0];
        $this->assertSame( [ 'cp_recipe', 'auto-draft', 5 ], [ $recipe['post_type'], $recipe['post_status'], $recipe['meta_input'][ PostRecipes::META_KEY ] ] );
        $this->assertSame( [ 201, [ 'id' => 1, 'title' => '' ] ], [ $response->status, $response->data ] );
        $this->assertNotEmpty( get_post_meta( 1, '_cooked_template', true ) );
    }

    public function test_copying_needs_a_recipe_the_user_can_edit() {
        $this->add_post( 11, 'cp_recipe', 'publish' );
        $this->add_post( 12, 'cp_recipe', 'publish' );
        $this->add_post( 13, 'post', 'publish' );
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability, $post_id = null ) {
            return 'edit_post' !== $capability || 12 !== $post_id;
        };

        $this->assertTrue( PostRecipes::can_create( [ 'post' => 5, 'copy' => 11 ] ) );
        foreach ( [ 12, 13 ] as $id ) {
            $this->assertSame( 'cooked_recipe_forbidden', PostRecipes::can_create( [ 'post' => 5, 'copy' => $id ] )->get_error_code() );
        }
    }

    public function test_a_copy_has_the_settings_but_not_the_guest_author() {
        $this->add_post( 5, 'post', 'draft' );
        $source               = $this->add_post( 11, 'cp_recipe', 'publish', 3, 'Text' );
        $source->post_title   = 'Soup';
        $source->post_excerpt = 'Quick';
        $GLOBALS['_cooked_test_post_meta'][11]['_recipe_settings'] = [ 'cooked_version' => '2.0.0', 'notes' => 'a\\b', 'guest_name' => 'Ana', 'guest_email' => 'ana@example.com' ];
        $GLOBALS['_cooked_test_post_meta'][11]['_cooked_template'] = 'modern';

        $this->assertSame( 201, PostRecipes::create( [ 'post' => 5, 'copy' => 11 ] )->status );

        $recipe = $GLOBALS['_cooked_test_inserted_posts'][0];
        $this->assertSame( [ 'Soup (copy)', 'auto-draft', 5 ], [ $recipe['post_title'], $recipe['post_status'], $recipe['meta_input'][ PostRecipes::META_KEY ] ] );
        $this->assertSame( [ 'cooked_version' => '2.0.0', 'notes' => 'a\\b' ], $recipe['meta_input']['_recipe_settings'] );
        $this->assertSame( 'modern', get_post_meta( 1, '_cooked_template', true ) );
    }

    public function test_a_recipe_from_an_old_version_is_not_copied() {
        $this->add_post( 5, 'post', 'draft' );
        $this->add_post( 11, 'cp_recipe', 'publish' );
        $GLOBALS['_cooked_test_post_meta'][11] = [ '_cp_recipe_ingredients' => [ 'x' ] ];

        $this->assertSame( 'cooked_recipe_outdated', PostRecipes::create( [ 'post' => 5, 'copy' => 11 ] )->get_error_code() );
    }

    public function test_lists_only_posts_with_this_recipe_and_counts_those_the_user_cannot_read() {
        $row = function ( $id, $content ) {
            return (object) [ 'ID' => (string) $id, 'post_content' => $content ];
        };
        $GLOBALS['_cooked_test_wpdb_results']     = [
            $row( 21, '<!-- wp:cooked/recipe {"id":11,"layout":"modern"} /-->' ),
            $row( 22, '<!-- wp:cooked/recipe {"id":112} /-->' ),
            $row( 23, '[cooked-recipe id="11"]' ),
            $row( 24, '[cooked-recipe id="11"]' ),
            $row( 25, '<!-- wp:cooked/recipe-notes {"id":11} /-->' ),
            $row( 26, '[cooked-recipe-card id="11"]' ),
        ];
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability, $post_id = null ) {
            return 'read_post' !== $capability || 24 !== $post_id;
        };

        $usage = PostRecipes::posts( [ 'id' => 11, 'exclude' => 5 ] )->data;
        unset( $GLOBALS['_cooked_test_wpdb_results'] );

        $this->assertSame( 4, $usage['total'] );
        $this->assertSame( [ 21, 23, 25 ], array_column( $usage['posts'], 'id' ) );
    }

    public function test_a_recipe_cannot_hold_a_new_recipe() {
        $this->add_post( 5, 'cp_recipe', 'draft' );

        $this->assertSame( 'cooked_invalid_post', PostRecipes::create( [ 'post' => 5 ] )->get_error_code() );
        $this->assertSame( [], $GLOBALS['_cooked_test_inserted_posts'] );
    }

    public function test_publishing_a_post_publishes_only_its_own_drafts() {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $this->add_post( 12, 'cp_recipe', 'draft' );
        $this->add_post( 13, 'cp_recipe', 'draft', 6 );
        $this->add_post( 14, 'cp_recipe', 'pending', 5 );
        $this->add_post( 15, 'cp_recipe', 'trash', 5 );
        $this->add_post( 16, 'cp_recipe', 'draft', 5 ); // No longer in the post.
        $this->add_post( 17, 'cp_recipe', 'draft', 5 );

        $this->add_post( 18, 'cp_recipe', 'draft', 5 );

        $content = '[cooked-recipe id="17"]<!-- wp:cooked/recipe-ingredients {"id":18} /-->';
        foreach ( [ 11, 12, 13, 14, 15 ] as $id ) {
            $content .= '<!-- wp:cooked/recipe {"id":' . $id . '} /-->';
        }
        PostRecipes::publish_with_post( 'publish', 'future', $this->add_post( 5, 'post', 'publish', null, $content ) );

        $this->assertEqualsCanonicalizing( [ 11, 17, 18 ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' ) );
        $this->assertSame( [ 'publish', 'publish', 'publish' ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'post_status' ) );
    }

    /** @dataProvider other_status_changes */
    public function test_other_status_changes_leave_the_recipe_alone( $new_status, $old_status ) {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $post = $this->add_post( 5, 'post', $new_status, null, '<!-- wp:cooked/recipe {"id":11} /-->' );

        PostRecipes::publish_with_post( $new_status, $old_status, $post );

        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }

    public static function other_status_changes() {
        return [
            'update'    => [ 'publish', 'publish' ],
            'unpublish' => [ 'draft', 'publish' ],
            'trash'     => [ 'trash', 'publish' ],
            'schedule'  => [ 'future', 'draft' ],
            'review'    => [ 'pending', 'draft' ],
        ];
    }

    /** @dataProvider canonical_cases */
    public function test_the_canonical_url_is_the_public_post_that_shows_the_recipe( $uses_post, $content, $post_fields = [], $settings = [], $parent = 5 ) {
        $GLOBALS['_cooked_settings'] = $settings;
        $recipe                      = $this->add_post( 11, 'cp_recipe', 'publish', $parent );
        $post                        = $this->add_post( 5, 'post', 'publish', null, $content );
        foreach ( $post_fields as $name => $value ) {
            $post->$name = $value;
        }

        $this->assertSame( $uses_post ? get_permalink( 5 ) : 'https://example.com/own/', PostRecipes::canonical_url( 'https://example.com/own/', $recipe ) );
    }

    public static function canonical_cases() {
        $block = '<!-- wp:cooked/recipe {"id":11} /-->';
        $parts = '<!-- wp:cooked/recipe-ingredients {"id":11} /--><!-- wp:cooked/recipe-directions {"id":11} /-->';

        return [
            'block'                     => [ true, $block ],
            'shortcode'                 => [ true, '[cooked-recipe id="11"]' ],
            'both main parts'           => [ true, $parts ],
            'one part'                  => [ false, '<!-- wp:cooked/recipe-nutrition {"id":11} /-->' ],
            'no longer in the post'     => [ false, '<!-- wp:cooked/recipe {"id":12} /-->' ],
            'draft post'                => [ false, $block, [ 'post_status' => 'draft' ] ],
            'password'                  => [ false, $block, [ 'post_password' => 'x' ] ],
            'not created in a post'     => [ false, $block, [], [], null ],
            'setting: post'             => [ true, $block, [], [ 'post_recipe_url' => 'post' ] ],
            'setting: own page'         => [ false, $block, [], [ 'post_recipe_url' => 'recipe' ] ],
            'own page, but not public'  => [ true, $block, [], [ 'post_recipe_url' => 'recipe', 'advanced' => [ 'disable_public_recipes' ] ] ],
        ];
    }

    public function test_the_canonical_url_has_the_page_the_recipe_is_on() {
        $GLOBALS['_cooked_test_options']['permalink_structure'] = '/%postname%/';
        $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $this->add_post( 5, 'post', 'publish', null, 'Intro<!--nextpage--><!-- wp:cooked/recipe {"id":11} /-->' );

        $this->assertSame( rtrim( get_permalink( 5 ), '/' ) . '/2/', PostRecipes::post_url( 11 ) );
    }

    public function test_an_empty_canonical_url_stays_empty() {
        $recipe = $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $this->add_post( 5, 'post', 'publish', null, '[cooked-recipe id="11"]' );

        $this->assertSame( '', PostRecipes::canonical_url( '', $recipe ) );
    }

    public function test_a_canonical_url_set_in_yoast_or_rank_math_wins() {
        $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $this->add_post( 5, 'post', 'publish', null, '[cooked-recipe id="11"]' );
        $model = [ 'object_type' => 'post', 'object_sub_type' => 'cp_recipe', 'object_id' => 11, 'canonical' => null ];

        $yoast = new \Cooked\Integrations\YoastSeo();
        $this->assertSame( get_permalink( 5 ), $yoast->modify_recipe_canonical_url( 'own', (object) [ 'model' => (object) $model ] ) );
        $this->assertSame( 'own', $yoast->modify_recipe_canonical_url( 'own', (object) [ 'model' => (object) array_merge( $model, [ 'canonical' => 'own' ] ) ] ) );
        $this->assertSame( 'own', $yoast->modify_recipe_canonical_url( 'own' ) );

        $GLOBALS['_cooked_test_is_singular']       = true;
        $GLOBALS['_cooked_test_queried_object_id'] = 11;
        $rank_math                                 = new \Cooked\Integrations\RankMathSeo();
        $this->assertSame( get_permalink( 5 ), $rank_math->modify_recipe_canonical_url( 'own' ) );
        $GLOBALS['_cooked_test_post_meta'][11]['rank_math_canonical_url'] = 'own';
        $this->assertSame( 'own', $rank_math->modify_recipe_canonical_url( 'own' ) );
        unset( $GLOBALS['_cooked_test_queried_object_id'] );
    }

    public function test_only_steps_of_recipes_created_in_a_post_have_the_recipe_in_their_id() {
        $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $this->add_post( 12, 'cp_recipe', 'publish' );

        $this->assertSame( 'cooked-recipe-11-step-2', PostRecipes::step_anchor( 11, 2 ) );
        $this->assertSame( 'cooked-single-direction-step-2', PostRecipes::step_anchor( 12, 2 ) );
        $this->assertSame( 'cooked-single-direction-step-2', PostRecipes::step_anchor( 0, 2 ) );
    }
}
