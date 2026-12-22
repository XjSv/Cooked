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
            $GLOBALS['_cooked_test_registered_post_types'][ Templates::POST_TYPE ],
            $GLOBALS['_cooked_test_is_singular'],
            $GLOBALS['recipe_settings'],
            $GLOBALS['recipe'],
            $GLOBALS['post'],
            $GLOBALS['wp_embed'],
            $GLOBALS['_cooked_test_get_posts'],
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

    public function test_the_site_template_falls_back_to_classic() {
        $this->assertSame( 'classic', Templates::site_template()['key'] );

        update_option( Templates::SITE_OPTION, 'holiday' );
        $this->assertSame( 'classic', Templates::site_template()['key'] );

        $this->save_template( 'holiday', '[cooked-image]' );
        $this->assertSame( 'holiday', Templates::site_template()['key'] );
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
        $this->assertSame( [ 'classic' => 'Classic', 'holiday' => 'Saved holiday' ], Templates::names() );

        $this->save_template( 'classic', 'MINE' );
        $GLOBALS['_cooked_test_get_posts'] = [ $GLOBALS['_cooked_test_posts'][900] ];
        $this->assertSame( [ 'classic' => 'Saved classic' ], Templates::names() );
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
