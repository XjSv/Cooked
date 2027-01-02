<?php
/**
 * Tests for switching recipes to a template, undoing it, and the preview.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Admin\TemplatesScreen;
use Cooked\Recipe\TemplatePreview;
use Cooked\Recipe\Templates;
use Cooked\Recipe\TemplateSwitch;

class TemplateSwitchTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        update_option( Templates::SITE_OPTION, 'classic' );
        $GLOBALS['wpdb']->queries             = [];
        $GLOBALS['_cooked_test_wpdb_results'] = [
            (object) [ 'template' => 'classic', 'recipes' => '2' ],
            (object) [ 'template' => 'custom', 'recipes' => '1' ],
        ];
        $GLOBALS['_cooked_test_get_col']      = function ( $query ) {
            if ( false !== strpos( $query, "meta_value = 'classic'" ) ) {
                return [ '5', '6', '7' ]; // One is in the trash.
            }
            return false !== strpos( $query, "meta_value = 'custom'" ) ? [ '8' ] : [];
        };
    }

    protected function tearDown(): void {
        $_GET = [];
        unset(
            $GLOBALS['_cooked_test_options'][ Templates::SITE_OPTION ],
            $GLOBALS['_cooked_test_options'][ TemplateSwitch::OPTION ],
            $GLOBALS['_cooked_test_options'][ TemplatesScreen::NOTICE_OPTION ],
            $GLOBALS['_cooked_test_locked_options'],
            $GLOBALS['_cooked_test_posts'],
            $GLOBALS['_cooked_test_get_posts'],
            $GLOBALS['_cooked_test_wpdb_results'],
            $GLOBALS['_cooked_test_wpdb_updates'],
            $GLOBALS['_cooked_test_get_col'],
            $GLOBALS['_cooked_test_cache_deleted'],
            $GLOBALS['_cooked_test_current_user_can'],
            $GLOBALS['_cooked_test_is_singular'],
            $GLOBALS['_cooked_test_queried_object_id']
        );
        parent::tearDown();
    }

    private function add_template( $key, $id = 900 ) {
        $template = new WP_Post();
        foreach ( [ 'ID' => $id, 'post_title' => ucfirst( $key ), 'post_name' => $key, 'post_type' => Templates::POST_TYPE, 'post_status' => 'publish', 'post_content' => strtoupper( $key ) ] as $field => $value ) {
            $template->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][ $id ] = $template;
    }

    private function updates() {
        return array_values(
            array_filter(
                $GLOBALS['wpdb']->queries,
                function ( $query ) {
                    return 0 === strpos( $query, 'UPDATE' );
                }
            )
        );
    }

    public function test_switching_moves_the_chosen_recipes_and_the_site_template() {
        $this->assertTrue( TemplateSwitch::run( 'modern', [ 'classic', 'gone' ] ) );

        $this->assertSame( 'modern', Templates::site_template()['key'] );
        $this->assertSame(
            [ [ 'wp_postmeta', [ 'meta_value' => 'modern' ], [ 'meta_key' => Templates::META_KEY, 'meta_value' => 'classic' ] ] ],
            $GLOBALS['_cooked_test_wpdb_updates']
        );
        $this->assertSame( [ 'to' => 'modern', 'site' => 'classic', 'count' => 2, 'recipes' => [ 'classic' => '5,6,7' ] ], TemplateSwitch::last() );
    }

    public function test_undo_gives_every_recipe_its_previous_template() {
        TemplateSwitch::run( 'modern', [ 'classic', 'custom' ] );

        $this->assertTrue( TemplateSwitch::undo() );

        $updates = $this->updates();
        $this->assertCount( 2, $updates );
        // Only recipes that still follow the template.
        $this->assertStringContainsString( "SET meta_value = 'classic' WHERE meta_key = '_cooked_template' AND meta_value = 'modern' AND post_id IN ( 5,6,7 )", $updates[0] );
        $this->assertStringContainsString( "SET meta_value = 'custom' WHERE meta_key = '_cooked_template' AND meta_value = 'modern' AND post_id IN ( 8 )", $updates[1] );
        $this->assertSame( 'classic', Templates::site_template()['key'] );
        $this->assertNull( TemplateSwitch::last() );
        $this->assertFalse( TemplateSwitch::undo() );
    }

    public function test_a_switch_sent_twice_can_still_be_undone() {
        TemplateSwitch::run( 'modern', [ 'classic' ] );
        $switch                          = TemplateSwitch::last();
        $GLOBALS['_cooked_test_get_col'] = function () {
            return [];
        };

        $this->assertTrue( TemplateSwitch::run( 'modern', [ 'classic' ] ) );
        $this->assertSame( $switch, TemplateSwitch::last() );
    }

    public function test_undo_keeps_a_site_template_chosen_since() {
        $this->add_template( 'holiday' );
        TemplateSwitch::run( 'modern', [] );
        update_option( Templates::SITE_OPTION, 'holiday' );

        $this->assertTrue( TemplateSwitch::undo() );
        $this->assertSame( 'holiday', Templates::site_template()['key'] );
    }

    public function test_undo_leaves_recipes_of_a_deleted_template_alone() {
        $this->add_template( 'holiday' );
        $GLOBALS['_cooked_test_get_col'] = function () {
            return [ '9' ];
        };
        TemplateSwitch::run( 'modern', [ 'holiday' ] );
        unset( $GLOBALS['_cooked_test_posts'][900] );

        $this->assertTrue( TemplateSwitch::undo() );
        $this->assertSame( [], $this->updates() );
    }

    public function test_a_switch_to_a_template_deleted_since_cannot_be_undone() {
        $this->add_template( 'holiday' );
        TemplateSwitch::run( 'holiday', [ 'classic' ] );
        unset( $GLOBALS['_cooked_test_posts'][900] );

        $this->assertNull( TemplateSwitch::last() );
    }

    public function test_nothing_moves_when_the_site_template_cannot_be_saved() {
        $GLOBALS['_cooked_test_locked_options'] = [ Templates::SITE_OPTION ];

        $this->assertFalse( TemplateSwitch::run( 'modern', [ 'classic' ] ) );
        $this->assertArrayNotHasKey( '_cooked_test_wpdb_updates', $GLOBALS );
        $this->assertNull( TemplateSwitch::last() );
    }

    public function test_the_forms_of_the_screen() {
        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'undo', 'template' => 'modern' ] ) );
        $this->assertSame( [], TemplatesScreen::process( [ 'do' => 'switch', 'template' => 'modern', 'from' => [ 'classic', 'modern', [ 'custom' ] ] ] ) );
        $this->assertSame( [ 'classic' ], array_keys( TemplateSwitch::last()['recipes'] ) );

        // From another tab, about an older switch.
        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'undo', 'template' => 'classic' ] ) );
        $this->assertSame( [ 'message' => 'undone' ], TemplatesScreen::process( [ 'do' => 'undo', 'template' => 'modern' ] ) );

        TemplatesScreen::process( [ 'do' => 'switch', 'template' => 'modern', 'from' => 'classic' ] );
        $this->assertSame( [], TemplateSwitch::last()['recipes'] );
        $this->assertSame( [], TemplatesScreen::process( [ 'do' => 'keep', 'template' => 'modern' ] ) );
        $this->assertNull( TemplateSwitch::last() );
        $this->assertSame( 'modern', Templates::site_template()['key'] );
    }

    public function test_the_modern_notice() {
        $this->assertTrue( TemplatesScreen::shows_modern_notice() );

        TemplateSwitch::run( 'modern', [ 'classic' ] );
        $this->assertFalse( TemplatesScreen::shows_modern_notice() );
        TemplateSwitch::undo();
        $this->assertTrue( TemplatesScreen::shows_modern_notice() );

        $this->assertSame( [], TemplatesScreen::process( [ 'do' => 'dismiss', 'template' => 'modern' ] ) );
        $this->assertFalse( TemplatesScreen::shows_modern_notice() );
    }

    public function test_hiding_the_modern_notice_keeps_the_offer_of_the_pro_template() {
        TemplatesScreen::process( [ 'do' => 'dismiss', 'template' => 'modern' ] );

        $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () {
                $this->assertTrue( TemplatesScreen::shows_modern_notice() );

                TemplatesScreen::process( [ 'do' => 'dismiss', 'template' => 'pro' ] );
                $this->assertFalse( TemplatesScreen::shows_modern_notice() );
            }
        );
    }

    public function test_a_switch_that_was_not_answered_keeps_the_offer_of_the_pro_template() {
        TemplateSwitch::run( 'modern', [ 'classic' ] );

        $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () {
                $this->assertTrue( TemplatesScreen::shows_modern_notice() );

                TemplateSwitch::run( 'pro', [ 'modern' ] );
                $this->assertFalse( TemplatesScreen::shows_modern_notice() );

                // Undo already leads back to it.
                TemplateSwitch::forget();
                TemplateSwitch::run( 'classic', [ 'pro' ] );
                $this->assertFalse( TemplatesScreen::shows_modern_notice() );
            }
        );
    }

    public function test_a_template_the_site_left_is_not_offered_again() {
        update_option( Templates::SITE_OPTION, 'modern' );
        TemplateSwitch::run( 'classic', [] );
        TemplatesScreen::process( [ 'do' => 'keep', 'template' => 'classic' ] );
        $this->assertFalse( TemplatesScreen::shows_modern_notice() );

        $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () {
                // It never had this one.
                $this->assertTrue( TemplatesScreen::shows_modern_notice() );
                TemplateSwitch::run( 'modern', [] );
                TemplatesScreen::process( [ 'do' => 'keep', 'template' => 'modern' ] );
                $this->assertTrue( TemplatesScreen::shows_modern_notice() );

                TemplatesScreen::process( [ 'do' => 'site', 'template' => 'pro' ] );
                TemplatesScreen::process( [ 'do' => 'site', 'template' => 'classic' ] );
                $this->assertFalse( TemplatesScreen::shows_modern_notice() );
            }
        );
    }

    public function test_the_last_switch_in_words() {
        $this->assertSame( 'New recipes now start with Modern.', TemplatesScreen::switch_text( [ 'to' => 'modern', 'count' => 0 ] ) );
        $this->assertSame( '1 recipe now uses Modern, and so do new ones.', TemplatesScreen::switch_text( [ 'to' => 'modern', 'count' => 1 ] ) );
        $this->assertSame( '12 recipes now use Modern, and so do new ones.', TemplatesScreen::switch_text( [ 'to' => 'modern', 'count' => 12 ] ) );
    }

    // The layouts of recipe 5, whose page is open, and of recipe 6.
    private function previewed( $template ) {
        $_GET                                      = [ TemplatePreview::QUERY_ARG => $template ];
        $GLOBALS['_cooked_test_queried_object_id'] = 5;

        $GLOBALS['_cooked_test_filters'] = [];
        ( new TemplatePreview() )->start();

        return [
            apply_filters( 'cooked_single_recipe_settings', [ 'content' => 'OWN' ], 5 )['content'],
            apply_filters( 'cooked_single_recipe_settings', [ 'content' => 'OWN' ], 6 )['content'],
        ];
    }

    public function test_the_preview_only_changes_the_recipe_of_the_page() {
        $this->add_template( 'holiday' );
        $GLOBALS['_cooked_test_is_singular'] = true;

        $this->assertSame( [ 'HOLIDAY', 'OWN' ], $this->previewed( 'holiday' ) );
        $this->assertSame( [ 'OWN', 'OWN' ], $this->previewed( '' ) );
        $this->assertSame( [ 'OWN', 'OWN' ], $this->previewed( 'gone' ) );
        $this->assertSame( [ 'OWN', 'OWN' ], $this->previewed( [ 'holiday' ] ) );
    }

    public function test_the_preview_needs_a_recipe_page_and_the_capability() {
        $this->add_template( 'holiday' );
        $this->assertSame( [ 'OWN', 'OWN' ], $this->previewed( 'holiday' ) );

        $GLOBALS['_cooked_test_is_singular']      = true;
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) {
            return TemplatesScreen::CAPABILITY !== $capability;
        };
        $this->assertSame( [ 'OWN', 'OWN' ], $this->previewed( 'holiday' ) );
    }
}
