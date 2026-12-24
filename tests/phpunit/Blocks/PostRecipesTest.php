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
        $this->assertSame( [ 201, [ 'id' => 1 ] ], [ $response->status, $response->data ] );
        $this->assertNotEmpty( get_post_meta( 1, '_cooked_template', true ) );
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

        $content = '[cooked-recipe id="17"]';
        foreach ( [ 11, 12, 13, 14, 15 ] as $id ) {
            $content .= '<!-- wp:cooked/recipe {"id":' . $id . '} /-->';
        }
        PostRecipes::publish_with_post( 'publish', 'future', $this->add_post( 5, 'post', 'publish', null, $content ) );

        $this->assertEqualsCanonicalizing( [ 11, 17 ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' ) );
        $this->assertSame( [ 'publish', 'publish' ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'post_status' ) );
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
}
