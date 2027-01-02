<?php
/**
 * Tests for recipe templates and the layout a recipe shows.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Recipe\Templates;

class TemplatesTest extends FilterTestCase {

    protected function tearDown(): void {
        unset(
            $GLOBALS['_cooked_test_posts'],
            $GLOBALS['_cooked_test_post_meta'][5],
            $GLOBALS['_cooked_test_options'][ Templates::SITE_OPTION ],
            $GLOBALS['_cooked_test_options']['cooked_settings_version'],
            $GLOBALS['_cooked_test_registered_post_types'][ Templates::POST_TYPE ],
            $GLOBALS['_cooked_test_is_singular'],
            $GLOBALS['recipe_settings'],
            $GLOBALS['recipe'],
            $GLOBALS['post'],
            $GLOBALS['wp_embed'],
            $GLOBALS['_cooked_test_get_posts'],
            $GLOBALS['_cooked_test_inserted_posts'],
            $GLOBALS['_cooked_test_updated_posts'],
            $GLOBALS['_cooked_test_deleted_posts'],
            $GLOBALS['_cooked_test_insert_post_fails'],
            $GLOBALS['_cooked_test_get_col'],
            $GLOBALS['_cooked_test_wpdb_results'],
            $GLOBALS['_cooked_test_wpdb_updates'],
            $GLOBALS['_cooked_test_cache_deleted'],
            $_POST['cooked_recipe_custom_box_nonce'],
            $_POST['_recipe_settings'],
            $_POST['_cooked_template']
        );
        parent::tearDown();
    }

    private function save_template( $key, $content, $post = [] ) {
        $template = new WP_Post();
        foreach ( array_merge( [ 'ID' => 900, 'post_title' => 'Saved ' . $key, 'post_name' => $key, 'post_type' => Templates::POST_TYPE, 'post_status' => 'publish', 'post_content' => $content ], $post ) as $field => $value ) {
            $template->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][ $template->ID ] = $template;
    }

    private function seed_recipe( $settings, $template = null ) {
        $recipe             = new WP_Post();
        $recipe->ID         = 5;
        $recipe->post_title = 'Recipe 5';

        $GLOBALS['_cooked_test_posts'][5]                         = $recipe;
        $GLOBALS['_cooked_test_post_meta'][5]['_recipe_settings'] = array_merge( [ 'cooked_version' => COOKED_VERSION ], $settings );
        if ( null !== $template ) {
            $GLOBALS['_cooked_test_post_meta'][5][ Templates::META_KEY ] = $template;
        }
    }

    // The layout the recipe page starts with, before its shortcodes run.
    private function shown_layout() {
        $GLOBALS['post']            = $GLOBALS['_cooked_test_posts'][5];
        $GLOBALS['recipe_settings'] = null;
        $layout                     = null;

        $this->with_filter(
            'cooked_pre_recipe_content',
            function ( $content ) use ( &$layout ) {
                $layout = $content;
                return $content;
            },
            function () {
                return $this->capture_output(
                    function () {
                        include COOKED_DIR . 'templates/front/recipe.php';
                    }
                );
            }
        );

        return $layout;
    }

    public function test_classic_is_the_default_layout_with_its_filter() {
        $this->assertSame( Cooked_Recipes::default_content(), Templates::get( 'classic' )['content'] );

        $filtered = $this->with_filter(
            'cooked_default_content',
            function () {
                return '[cooked-notes]';
            },
            function () {
                return Templates::get( 'classic' );
            }
        );

        $this->assertSame( [ 'key' => 'classic', 'name' => 'Classic', 'content' => '[cooked-notes]' ], $filtered );
    }

    public function test_modern_has_its_own_filter() {
        $this->assertSame( Cooked_Recipes::modern_content(), Templates::get( 'modern' )['content'] );

        $filtered = $this->with_filter(
            'cooked_modern_content',
            function ( $content ) {
                return $content . '[e2e]';
            },
            function () {
                return Templates::get( 'modern' );
            }
        );

        $this->assertSame( [ 'key' => 'modern', 'name' => 'Modern', 'content' => Cooked_Recipes::modern_content() . '[e2e]' ], $filtered );
    }

    public function test_a_saved_template_replaces_the_built_in_one() {
        $this->save_template( 'classic', '[cooked-image]' );

        $this->assertSame( [ 'key' => 'classic', 'name' => 'Saved classic', 'content' => '[cooked-image]' ], Templates::get( 'classic' ) );
    }

    public function test_only_published_templates_are_found() {
        $this->save_template( 'holiday', '[cooked-image]', [ 'post_status' => 'trash' ] );
        $this->save_template( 'photo', 'An image', [ 'ID' => 901, 'post_type' => 'attachment' ] );

        $this->assertNull( Templates::get( 'holiday' ) );
        $this->assertNull( Templates::get( 'photo' ) );
        $this->assertNull( Templates::get( '' ) );
    }

    public function test_another_plugin_can_add_a_built_in_template() {
        $names = $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () {
                $this->assertSame( 'PRO', Templates::get( 'pro' )['content'] );
                $this->assertTrue( Templates::is_built_in( 'pro' ) );

                return Templates::names();
            }
        );

        // Cooked's own templates cannot be taken away: the site template falls back to one.
        $this->assertSame( [ 'pro' => 'Pro', 'modern' => 'Modern', 'classic' => 'Classic' ], $names );
        $this->assertNull( Templates::get( 'pro' ) );
        $this->assertTrue( Templates::is_reserved_key( false, 'pro', Templates::POST_TYPE ) );
    }

    public function test_a_new_site_uses_modern() {
        $this->assertSame( 'modern', Templates::site_template()['key'] );

        update_option( Templates::SITE_OPTION, 'classic' );
        $this->assertSame( 'classic', Templates::site_template()['key'] );

        update_option( Templates::SITE_OPTION, 'holiday' );
        $this->assertSame( 'modern', Templates::site_template()['key'] );

        $this->save_template( 'holiday', '[cooked-image]' );
        $this->assertSame( 'holiday', Templates::site_template()['key'] );
    }

    public function test_a_new_site_with_cooked_pro_uses_its_template() {
        $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () {
                $this->assertSame( [ 'key' => 'pro', 'name' => 'Pro', 'content' => 'PRO' ], Templates::site_template() );

                update_option( Templates::SITE_OPTION, 'modern' );
                $this->assertSame( 'modern', Templates::site_template()['key'] );
            }
        );

        // Edited while Cooked Pro was active.
        unset( $GLOBALS['_cooked_test_options'][ Templates::SITE_OPTION ] );
        $this->save_template( 'pro', '[cooked-image]' );
        $this->assertSame( 'modern', Templates::site_template()['key'] );
    }

    public function test_a_new_site_keeps_its_template_when_cooked_pro_is_turned_on() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '2.0.0';
        Templates::set_for_recipe( 5, 'gone' );
        $this->assertFalse( get_option( Templates::SITE_OPTION ) );

        Templates::set_for_recipe( 5, 'classic' );

        $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () {
                $this->assertSame( 'modern', Templates::site_template()['key'] );
            }
        );
    }

    public function test_a_recipe_does_not_choose_the_site_template_before_the_update_does() {
        $GLOBALS['_cooked_test_options']['cooked_settings_version'] = '1.18.1';
        Templates::set_for_recipe( 5, 'modern' );

        $this->assertFalse( get_option( Templates::SITE_OPTION ) );
    }

    public function test_a_new_site_uses_its_own_version_of_modern() {
        $this->save_template( 'modern', '[cooked-image]' );

        $this->assertSame( [ 'key' => 'modern', 'name' => 'Saved modern', 'content' => '[cooked-image]' ], Templates::site_template() );
    }

    /**
     * @dataProvider recipe_layouts
     */
    public function test_the_layout_a_recipe_shows( $settings, $template, $expected ) {
        $this->save_template( 'holiday', 'HOLIDAY' );
        $this->save_template( 'site', 'SITE', [ 'ID' => 901 ] );
        update_option( Templates::SITE_OPTION, 'site' );
        $this->seed_recipe( $settings, $template );

        $this->assertSame( $expected, $this->shown_layout() );
    }

    public function recipe_layouts() {
        return [
            'follows a template'                        => [ [], 'holiday', 'HOLIDAY' ],
            'follows a template, own layout is ignored' => [ [ 'content' => 'OWN' ], 'holiday', 'HOLIDAY' ],
            'customized'                                => [ [ 'content' => 'OWN' ], 'custom', 'OWN' ],
            'saved before templates existed'            => [ [ 'content' => 'OWN' ], null, 'OWN' ],
            'an empty layout stays empty'               => [ [ 'content' => '' ], null, '' ],
            'no template and no layout'                 => [ [], null, 'SITE' ],
            'deleted template with a layout'            => [ [ 'content' => 'OWN' ], 'gone', 'OWN' ],
            'deleted template without a layout'         => [ [], 'gone', 'SITE' ],
        ];
    }

    public function test_the_stored_layout_is_not_changed_by_following_a_template() {
        $this->save_template( 'holiday', 'HOLIDAY' );
        $this->seed_recipe( [ 'content' => 'OWN' ], 'holiday' );

        $this->assertSame( 'HOLIDAY', Cooked_Recipes::get_settings( 5 )['content'] );
        $this->assertSame( 'OWN', get_post_meta( 5, '_recipe_settings', true )['content'] );
    }

    public function test_a_recipe_without_a_layout_gets_none_in_its_settings() {
        $this->seed_recipe( [] );

        $this->assertArrayNotHasKey( 'content', Cooked_Recipes::get_settings( 5 ) );
    }

    public function test_names_lists_the_built_in_templates_first_and_saved_names_win() {
        $this->save_template( 'holiday', 'HOLIDAY' );
        $GLOBALS['_cooked_test_get_posts'] = [ $GLOBALS['_cooked_test_posts'][900] ];
        $this->assertSame( [ 'modern' => 'Modern', 'classic' => 'Classic', 'holiday' => 'Saved holiday' ], Templates::names() );

        $this->save_template( 'classic', 'MINE' );
        $GLOBALS['_cooked_test_get_posts'] = [ $GLOBALS['_cooked_test_posts'][900] ];
        $this->assertSame( [ 'modern' => 'Modern', 'classic' => 'Saved classic' ], Templates::names() );
    }

    public function test_a_new_template_gets_its_key_from_wordpress() {
        $this->save_template( 'summer', '', [ 'ID' => 1 ] );

        $this->assertSame( 'summer', Templates::save( "Mum's", '<p title="a\\b">[cooked-image]</p>' ) );

        $post = $GLOBALS['_cooked_test_inserted_posts'][0];
        $this->assertSame( [ Templates::POST_TYPE, 'publish', "Mum's", '<p title="a\\b">[cooked-image]</p>' ], [ $post['post_type'], $post['post_status'], $post['post_title'], $post['post_content'] ] );
        $this->assertArrayNotHasKey( 'post_name', $post );
        $this->assertEmpty( array_filter( $GLOBALS['_cooked_test_filters']['wp_unique_post_slug_is_bad_flat_slug'][10] ?? [] ) );
    }

    public function test_a_renamed_template_keeps_its_key() {
        $this->save_template( 'holiday', 'HOLIDAY' );

        $this->assertSame( 'holiday', Templates::save( 'Christmas', 'NEW', 'holiday' ) );

        $post = $GLOBALS['_cooked_test_updated_posts'][0];
        $this->assertSame( [ 900, 'holiday', 'Christmas' ], [ $post['ID'], $post['post_name'], $post['post_title'] ] );
    }

    public function test_editing_a_built_in_template_adds_a_post_with_its_key() {
        Templates::save( 'Classic', 'MINE', 'classic' );

        $this->assertSame( 'classic', $GLOBALS['_cooked_test_inserted_posts'][0]['post_name'] );
    }

    public function test_a_template_that_cannot_be_saved() {
        $GLOBALS['_cooked_test_insert_post_fails'] = true;

        $this->assertFalse( Templates::save( 'Holiday', 'HOLIDAY' ) );
    }

    public function test_reserved_keys() {
        $this->assertTrue( Templates::is_reserved_key( false, 'custom', Templates::POST_TYPE ) );
        $this->assertTrue( Templates::is_reserved_key( false, 'classic', Templates::POST_TYPE ) );
        $this->assertFalse( Templates::is_reserved_key( false, 'holiday', Templates::POST_TYPE ) );
        $this->assertFalse( Templates::is_reserved_key( false, 'classic', 'cp_recipe' ) );
        $this->assertTrue( Templates::is_reserved_key( true, 'holiday', 'cp_recipe' ) );
    }

    public function test_deleting_a_template() {
        $this->save_template( 'holiday', 'HOLIDAY' );

        $this->assertTrue( Templates::is_saved( 'holiday' ) );
        $this->assertFalse( Templates::is_saved( 'classic' ) );
        $this->assertTrue( Templates::delete( 'holiday' ) );
        $this->assertFalse( Templates::delete( 'classic' ) );
        $this->assertSame( [ 900 ], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    public function test_moving_recipes_to_another_template() {
        $GLOBALS['_cooked_test_get_col'] = function ( $query ) {
            return false !== strpos( $query, "meta_value = 'holiday'" ) ? [ '5', '6' ] : [];
        };

        Templates::move_recipes( 'gone', 'classic' );
        $this->assertArrayNotHasKey( '_cooked_test_wpdb_updates', $GLOBALS );

        Templates::move_recipes( 'holiday', 'classic' );
        $this->assertSame(
            [ [ 'wp_postmeta', [ 'meta_value' => 'classic' ], [ 'meta_key' => Templates::META_KEY, 'meta_value' => 'holiday' ] ] ],
            $GLOBALS['_cooked_test_wpdb_updates']
        );
        $this->assertSame( [ 'post_meta' => [ '5', '6' ] ], $GLOBALS['_cooked_test_cache_deleted'] );
    }

    public function test_usage_counts_recipes_by_template() {
        $GLOBALS['_cooked_test_wpdb_results'] = [
            (object) [ 'template' => 'classic', 'recipes' => '12' ],
            (object) [ 'template' => 'custom', 'recipes' => '3' ],
        ];

        $this->assertSame( [ 'classic' => 12, 'custom' => 3 ], Templates::usage() );
    }

    // Saves recipe 5 from the editor; returns its template and its stored layout.
    private function submit( $content, $template = null ) {
        $GLOBALS['_cooked_test_posts'][5]->post_type = 'cp_recipe';

        $_POST['cooked_recipe_custom_box_nonce'] = 'test_nonce';
        $_POST['_recipe_settings']               = [ 'content' => $content, 'excerpt' => 'Saved' ];
        if ( null !== $template ) {
            $_POST['_cooked_template'] = $template;
        }

        ( new Cooked_Recipe_Meta() )->save_recipe_meta_box( 5 );

        $meta = $GLOBALS['_cooked_test_post_meta'][5];
        $this->assertSame( 'Saved', $meta['_recipe_settings']['excerpt'] );

        return [ $meta[ Templates::META_KEY ] ?? null, $meta['_recipe_settings']['content'] ?? null ];
    }

    /**
     * @dataProvider saved_templates
     */
    public function test_saving_a_recipe( $settings, $template, $submitted, $expected ) {
        $this->save_template( 'holiday', 'HOLIDAY' );
        $this->seed_recipe( $settings, $template );

        $this->assertSame( $expected, $this->submit( 'EDITOR', $submitted ) );
    }

    public function saved_templates() {
        return [
            'new recipe follows a template'               => [ [], null, 'classic', [ 'classic', null ] ],
            'own layout is kept while following'          => [ [ 'content' => 'OWN' ], 'custom', 'holiday', [ 'holiday', 'OWN' ] ],
            'customized'                                  => [ [ 'content' => 'OWN' ], 'holiday', 'custom', [ 'custom', 'EDITOR' ] ],
            'saved before templates existed'              => [ [ 'content' => 'OWN' ], null, '', [ null, 'EDITOR' ] ],
            'unknown template'                            => [ [ 'content' => 'OWN' ], 'custom', 'gone', [ 'custom', 'EDITOR' ] ],
            'not a string'                                => [ [ 'content' => 'OWN' ], 'holiday', [ 'custom' ], [ 'holiday', 'OWN' ] ],
            'form without the field, follows a template'  => [ [ 'content' => 'OWN' ], 'holiday', null, [ 'holiday', 'OWN' ] ],
            'form without the field, customized'          => [ [ 'content' => 'OWN' ], 'custom', null, [ 'custom', 'EDITOR' ] ],
        ];
    }

    public function test_every_change_to_a_saved_template_needs_the_template_capability() {
        ( new Templates() )->register_post_type();

        $args = $GLOBALS['_cooked_test_registered_post_types'][ Templates::POST_TYPE ];
        $this->assertFalse( $args['public'] );
        $this->assertFalse( $args['map_meta_cap'] );
        $this->assertSame( [ 'edit_cooked_default_template' ], array_values( array_unique( $args['capabilities'] ) ) );
        $this->assertLessThanOrEqual( 20, strlen( Templates::POST_TYPE ) );
    }
}
