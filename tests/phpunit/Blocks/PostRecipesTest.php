<?php

use Cooked\Blocks\PostRecipes;

require_once dirname( __DIR__ ) . '/framework/rest-api.php';

class PostRecipesTest extends FilterTestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['post'], $GLOBALS['_cooked_test_password_required'], $GLOBALS['_cooked_test_is_singular'], $GLOBALS['_cooked_test_queried_object_id'], $GLOBALS['_cooked_test_single_events'] );
        parent::tearDown();
    }

    private function add_post( $id, $type, $status, $parent = null, $content = '' ) {
        $GLOBALS['_cooked_test_posts'][ $id ] = (object) [
            'ID'           => $id,
            'post_type'    => $type,
            'post_status'  => $status,
            'post_title'   => '',
            'post_content' => $content,
            'post_excerpt' => '',
            'post_date_gmt' => '0000-00-00 00:00:00',
        ];
        if ( null !== $parent ) {
            $GLOBALS['_cooked_test_post_meta'][ $id ][ PostRecipes::META_KEY ] = (string) $parent;
        }

        return $GLOBALS['_cooked_test_posts'][ $id ];
    }

    /** The test functions of WooCommerce Memberships always exist, so recipes are published by an event. */
    private function change_status( $new_status, $old_status, $post ) {
        PostRecipes::publish_with_post( $new_status, $old_status, $post );
        foreach ( $GLOBALS['_cooked_test_single_events'] ?? [] as list( , $args ) ) {
            PostRecipes::publish_drafts( ...$args );
        }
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
        $GLOBALS['_cooked_test_post_meta'][18]['_recipe_settings'] = [ 'ingredients' => [ 'i1' => [ 'name' => 'flour' ] ] ];

        $content = '[cooked-recipe id="17"]<!-- wp:cooked/recipe-ingredients {"id":18} /-->';
        foreach ( [ 11, 12, 13, 14, 15 ] as $id ) {
            $content .= '<!-- wp:cooked/recipe {"id":' . $id . '} /-->';
        }
        $this->change_status( 'publish', 'future', $this->add_post( 5, 'post', 'publish', null, $content ) );

        $this->assertEqualsCanonicalizing( [ 11, 17, 18 ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' ) );
        $this->assertSame( [ 'publish', 'publish', 'publish' ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'post_status' ) );
    }

    /** @dataProvider restricted_posts */
    public function test_a_post_that_is_not_open_to_everyone_keeps_its_recipe_a_draft( $post_fields ) {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $post = $this->add_post( 5, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /-->' );
        foreach ( $post_fields as $name => $value ) {
            $post->$name = $value;
        }

        foreach ( [ 'draft', 'publish' ] as $old_status ) {
            $this->change_status( $post->post_status, $old_status, $post );
        }

        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }

    public static function restricted_posts() {
        return [
            'password' => [ [ 'post_password' => 'x' ] ],
            'private'  => [ [ 'post_status' => 'private' ] ],
        ];
    }

    /** @dataProvider membership_rules */
    public function test_with_a_membership_plugin_recipes_are_published_once_everything_is_saved( $restricted_afterwards ) {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $this->add_post( 12, 'cp_recipe', 'draft', 6 );
        $post = $this->add_post( 5, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /--><!-- wp:cooked/recipe {"id":12} /-->' );

        $restricted = false;
        add_filter(
            'cooked_membership_restricted',
            function () use ( &$restricted ) {
                return $restricted;
            }
        );
        PostRecipes::publish_with_post( 'publish', 'draft', $post );

        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
        $this->assertSame( [ [ PostRecipes::PUBLISH_EVENT, [ 5, [ 11 ], [ 11 ] ] ] ], $GLOBALS['_cooked_test_single_events'] );

        // The categories or the rules of the post are saved now.
        $restricted                               = $restricted_afterwards;
        $GLOBALS['_cooked_test_current_user_can'] = function () {
            return false;
        };
        PostRecipes::publish_drafts( 5, [ 11, 12 ] );

        $this->assertSame( $restricted_afterwards ? [] : [ 11 ], array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' ) );
    }

    public static function membership_rules() {
        return [
            'members only' => [ true ],
            'open'         => [ false ],
        ];
    }

    public function test_a_post_that_changed_before_the_event_ran_does_not_publish_its_recipe() {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );

        PostRecipes::publish_drafts( 5, [ 11 ] );
        $post = $this->add_post( 5, 'post', 'publish', null, 'No recipe' );
        PostRecipes::publish_drafts( 5, [ 11 ] );
        $post->post_content = '<!-- wp:cooked/recipe {"id":11} /-->';
        $post->post_status  = 'draft';
        PostRecipes::publish_drafts( 5, [ 11 ] );

        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }

    /** @dataProvider recipes_unpublished_before_the_event */
    public function test_a_recipe_unpublished_before_the_event_ran_stays_a_draft( $date_when_scheduled, $published ) {
        $recipe                = $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $recipe->post_date_gmt = $date_when_scheduled;
        PostRecipes::publish_with_post( 'publish', 'draft', $this->add_post( 5, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /-->' ) );

        $recipe->post_date_gmt = '2026-12-01 10:00:00';
        PostRecipes::publish_drafts( ...$GLOBALS['_cooked_test_single_events'][0][1] );

        $this->assertSame( $published, array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' ) );
    }

    public static function recipes_unpublished_before_the_event() {
        return [
            'new when scheduled'              => [ '0000-00-00 00:00:00', [] ],
            'unpublished before the post was' => [ '2026-12-01 10:00:00', [ 11 ] ],
        ];
    }

    public function test_publishing_keeps_html_that_the_current_user_may_not_add() {
        $recipe               = $this->add_post( 11, 'cp_recipe', 'draft', 5, '<p>Mix \\ stir.</p><iframe src="https://example.com/"></iframe>' );
        $recipe->post_title   = 'Soup <span class="new">new</span>';
        $recipe->post_excerpt = '<p>One<br>two</p>';
        $this->add_post( 5, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /-->' );

        $saved    = [];
        $filtered = wp_slash( [ 'post_title' => 'Soup new', 'post_content' => '<p>Mix \\ stir.</p>', 'post_excerpt' => 'One two', 'post_status' => 'publish' ] );
        $GLOBALS['_cooked_test_on_update_post'] = function () use ( &$saved, $filtered ) {
            // A post that another plugin saves first, the recipe, and a second save of the recipe.
            foreach ( [ 12, 11, 11 ] as $id ) {
                $saved[] = wp_unslash( apply_filters( 'wp_insert_post_data', $filtered, [ 'ID' => $id ] ) );
            }
        };
        PostRecipes::publish_drafts( 5, [ 11 ] );
        unset( $GLOBALS['_cooked_test_on_update_post'] );

        $kept = [ 'post_title' => $recipe->post_title, 'post_content' => $recipe->post_content, 'post_excerpt' => $recipe->post_excerpt, 'post_status' => 'publish' ];
        $this->assertSame( [ wp_unslash( $filtered ), $kept, wp_unslash( $filtered ) ], $saved );
    }

    public function test_a_recipe_that_could_not_be_published_leaves_no_filter_behind() {
        $this->add_post( 11, 'cp_recipe', 'draft', 5, 'Old' );
        foreach ( [ 'post_title', 'post_excerpt' ] as $field ) {
            $GLOBALS['_cooked_test_posts'][11]->$field = 'Old';
        }
        $this->add_post( 5, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /-->' );

        PostRecipes::publish_drafts( 5, [ 11 ] );

        $this->assertSame( [ 'post_content' => 'New' ], apply_filters( 'wp_insert_post_data', [ 'post_content' => 'New' ], [ 'ID' => 11 ] ) );
    }

    /** @dataProvider references_without_content */
    public function test_a_reference_that_shows_nothing_does_not_publish_the_recipe( $content ) {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $GLOBALS['_cooked_test_post_meta'][11]['_recipe_settings'] = [ 'directions' => [ 'd1' => [ 'content' => 'Mix.' ] ] ];

        $this->change_status( 'publish', 'draft', $this->add_post( 5, 'post', 'publish', null, $content ) );

        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }

    public static function references_without_content() {
        return [
            'details'           => [ '<!-- wp:cooked/recipe-details {"id":11,"details":[]} /-->' ],
            'notes'             => [ '<!-- wp:cooked/recipe-notes {"id":11} /-->' ],
            'image shortcode'   => [ '[cooked-image id="11"]' ],
            'empty ingredients' => [ '<!-- wp:cooked/recipe-ingredients {"id":11} /-->' ],
        ];
    }

    /** @dataProvider updates_of_a_published_post */
    public function test_updating_a_published_post_publishes_only_new_recipes( $published, $date, $can_publish = true ) {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 )->post_date_gmt = $date;
        $GLOBALS['_cooked_test_current_user_can']                     = function ( $capability ) use ( $can_publish ) {
            return 'publish_post' !== $capability || $can_publish;
        };

        $this->change_status( 'publish', 'publish', $this->add_post( 5, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /-->' ) );

        $this->assertSame( $published ? [ 11 ] : [], array_column( $GLOBALS['_cooked_test_updated_posts'], 'ID' ) );
    }

    public static function updates_of_a_published_post() {
        return [
            'new recipe'                => [ true, '0000-00-00 00:00:00' ],
            'unpublished by someone'    => [ false, '2026-12-01 10:00:00' ],
            'user who may not publish'  => [ false, '0000-00-00 00:00:00', false ],
        ];
    }

    /** @dataProvider drafts_in_a_post */
    public function test_only_the_post_a_new_recipe_was_created_in_shows_its_draft( $shown, $recipe_fields = [], $post_id = 5, $password_required = false ) {
        $recipe = $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        foreach ( $recipe_fields as $name => $value ) {
            $recipe->$name = $value;
        }
        $GLOBALS['post']                           = $this->add_post( $post_id, 'post', 'publish', null, '<!-- wp:cooked/recipe {"id":11} /-->' );
        $GLOBALS['_cooked_test_current_user_can']  = function () {
            return false;
        };
        $GLOBALS['_cooked_test_password_required'] = $password_required ? [ $post_id ] : false;

        $this->assertSame( $shown, PostRecipes::shows_draft( 11 ) );
    }

    public static function drafts_in_a_post() {
        return [
            'its own post'        => [ true ],
            'another post'        => [ false, [], 6 ],
            'password not given'  => [ false, [], 5, true ],
            'unpublished'         => [ false, [ 'post_date_gmt' => '2026-12-01 10:00:00' ] ],
            'waiting for review'  => [ false, [ 'post_status' => 'pending' ] ],
            'in the trash'        => [ false, [ 'post_status' => 'trash' ] ],
        ];
    }

    public function test_a_list_of_posts_shows_only_drafts_from_the_content_of_each_post() {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $GLOBALS['post']                           = $this->add_post( 5, 'post', 'publish', null, 'No recipe' );
        $GLOBALS['_cooked_test_is_singular']       = true;
        $GLOBALS['_cooked_test_queried_object_id'] = 6;

        $this->assertFalse( PostRecipes::shows_draft( 11 ) );

        $GLOBALS['post']->post_content = '<!-- wp:cooked/recipe-ingredients {"id":11} /-->';
        $this->assertTrue( PostRecipes::shows_draft( 11 ) );

        // On its own page, the recipe can also come from a synced pattern.
        $GLOBALS['post']->post_content             = '<!-- wp:block {"ref":7} /-->';
        $GLOBALS['_cooked_test_queried_object_id'] = 5;
        $this->assertTrue( PostRecipes::shows_draft( 11 ) );
    }

    /** @dataProvider other_status_changes */
    public function test_other_status_changes_leave_the_recipe_alone( $new_status, $old_status ) {
        $this->add_post( 11, 'cp_recipe', 'draft', 5 );
        $post = $this->add_post( 5, 'post', $new_status, null, '<!-- wp:cooked/recipe {"id":11} /-->' );

        $this->change_status( $new_status, $old_status, $post );

        $this->assertSame( [], $GLOBALS['_cooked_test_updated_posts'] );
    }

    public static function other_status_changes() {
        return [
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

    public function test_a_recipe_keeps_its_own_url_when_its_post_cannot_be_indexed() {
        $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $this->add_post( 5, 'post', 'publish', null, '[cooked-recipe id="11"]' );

        $this->with_filter(
            'cooked_post_is_indexable',
            fn() => false,
            function () {
                $this->assertSame( '', PostRecipes::post_url( 11 ) );

                $GLOBALS['_cooked_settings'] = [ 'advanced' => [ 'disable_public_recipes' ] ];
                $this->assertSame( get_permalink( 5 ), PostRecipes::post_url( 11 ) );
            }
        );
    }

    /** @dataProvider noindex_cases */
    public function test_yoast_and_rank_math_say_whether_a_post_can_be_indexed( $expected, $meta, $type_is_noindex = false ) {
        $post = $this->add_post( 5, 'post', 'publish' );

        $GLOBALS['_cooked_test_post_meta'][5]['_yoast_wpseo_meta-robots-noindex'] = $meta;
        $GLOBALS['_cooked_test_options']['wpseo_titles']                          = [ 'noindex-post' => $type_is_noindex ];
        $GLOBALS['_cooked_test_rank_math_indexable']                              = $expected;

        foreach ( [ new \Cooked\Integrations\YoastSeo(), new \Cooked\Integrations\RankMathSeo() ] as $plugin ) {
            $this->assertSame( $expected, $plugin->is_post_indexable( true, $post ) );
            $this->assertFalse( $plugin->is_post_indexable( false, $post ) );
        }
        unset( $GLOBALS['_cooked_test_rank_math_indexable'] );
    }

    public static function noindex_cases() {
        return [
            'default'                     => [ true, '' ],
            'noindex'                     => [ false, '1' ],
            'noindex for the type'        => [ false, '', true ],
            'index, noindex for the type' => [ true, '2', true ],
        ];
    }

    public function test_a_recipe_that_points_to_a_post_is_not_in_the_sitemaps() {
        $moved = $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $own   = $this->add_post( 12, 'cp_recipe', 'publish', 5 );
        $post  = $this->add_post( 5, 'post', 'publish', null, '[cooked-recipe id="11"]' );

        $GLOBALS['_cooked_test_get_posts'] = [ 11, 12 ];
        $this->assertSame( [ 'post__not_in' => [ 7, 11 ] ], PostRecipes::sitemap_query_args( [ 'post__not_in' => [ 7 ] ], 'cp_recipe' ) );
        $this->assertSame( [], PostRecipes::sitemap_query_args( [], 'post' ) );
        unset( $GLOBALS['_cooked_test_get_posts'] );

        $entry = [ 'loc' => 'url' ];
        foreach ( [ '_yoast_wpseo_canonical' => new \Cooked\Integrations\YoastSeo(), 'rank_math_canonical_url' => new \Cooked\Integrations\RankMathSeo() ] as $key => $plugin ) {
            $this->assertFalse( $plugin->filter_sitemap_entry( $entry, 'post', $moved ) );
            $this->assertSame( $entry, $plugin->filter_sitemap_entry( $entry, 'post', $own ) );
            $this->assertSame( $entry, $plugin->filter_sitemap_entry( $entry, 'post', $post ) );
            $this->assertSame( $entry, $plugin->filter_sitemap_entry( $entry, 'term', (object) [ 'term_id' => 11 ] ) );

            $GLOBALS['_cooked_test_post_meta'][11][ $key ] = 'own';
            $this->assertSame( $entry, $plugin->filter_sitemap_entry( $entry, 'post', $moved ) );
        }
    }

    public function test_only_a_recipe_on_its_own_page_has_steps_without_its_id() {
        $this->add_post( 11, 'cp_recipe', 'publish', 5 );
        $this->add_post( 12, 'cp_recipe', 'publish' );
        $GLOBALS['_cooked_test_is_singular'] = true;

        foreach ( [ 11, 12 ] as $page ) {
            $GLOBALS['_cooked_test_queried_object_id'] = $page;
            $this->assertSame( 'cooked-recipe-11-step-2', PostRecipes::step_anchor( 11, 2 ) );
        }
        $this->assertSame( 'cooked-single-direction-step-2', PostRecipes::step_anchor( 12, 2 ) );
        $this->assertSame( 'cooked-single-direction-step-2', PostRecipes::step_anchor( 0, 2 ) );

        $GLOBALS['_cooked_test_queried_object_id'] = 5;
        $this->assertSame( 'cooked-recipe-12-step-2', PostRecipes::step_anchor( 12, 2 ) );
        $this->assertSame( 'cooked-single-direction-step-2', PostRecipes::step_anchor( 12, 2, true ) );
    }

    public function test_step_urls_lead_to_the_current_page_without_public_recipes() {
        $this->add_post( 12, 'cp_recipe', 'publish' );
        $this->add_post( 5, 'post', 'publish', null, '[cooked-recipe id="12"]' );
        $GLOBALS['_cooked_test_is_singular']       = true;
        $GLOBALS['_cooked_test_queried_object_id'] = 5;

        $this->assertSame( '', PostRecipes::steps_url( 12 ) );

        $GLOBALS['_cooked_settings'] = [ 'advanced' => [ 'disable_public_recipes' ] ];
        $this->assertSame( get_permalink( 5 ), PostRecipes::steps_url( 12 ) );

        $GLOBALS['_cooked_test_queried_object_id'] = 12;
        $this->assertSame( '', PostRecipes::steps_url( 12 ) );
    }
}
