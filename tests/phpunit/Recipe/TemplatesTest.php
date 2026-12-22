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
            $GLOBALS['wp_embed']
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

    public function test_every_change_to_a_saved_template_needs_the_template_capability() {
        ( new Templates() )->register_post_type();

        $args = $GLOBALS['_cooked_test_registered_post_types'][ Templates::POST_TYPE ];
        $this->assertFalse( $args['public'] );
        $this->assertFalse( $args['map_meta_cap'] );
        $this->assertSame( [ 'edit_cooked_default_template' ], array_values( array_unique( $args['capabilities'] ) ) );
        $this->assertLessThanOrEqual( 20, strlen( Templates::POST_TYPE ) );
    }
}
