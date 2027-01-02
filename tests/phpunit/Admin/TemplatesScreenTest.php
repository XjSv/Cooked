<?php
/**
 * Tests for Recipes > Templates and the recipe list's template filter.
 *
 * @package Cooked
 * @subpackage Tests
 */

use Cooked\Admin\TemplatesScreen;
use Cooked\Recipe\Templates;
use Cooked\Recipe\TemplateSwitch;

class TemplatesScreenTest extends FilterTestCase {

    protected function setUp(): void {
        parent::setUp();
        update_option( Templates::SITE_OPTION, 'classic' );
        $GLOBALS['_cooked_test_json']    = [];
        $GLOBALS['_cooked_test_get_col'] = function () {
            return [ '5' ];
        };
    }

    protected function tearDown(): void {
        $_GET  = [];
        $_POST = [];
        unset(
            $GLOBALS['_cooked_test_posts'],
            $GLOBALS['_cooked_test_get_posts'],
            $GLOBALS['_cooked_test_options'][ Templates::SITE_OPTION ],
            $GLOBALS['_cooked_test_options'][ TemplateSwitch::OPTION ],
            $GLOBALS['_cooked_test_inserted_posts'],
            $GLOBALS['_cooked_test_updated_posts'],
            $GLOBALS['_cooked_test_deleted_posts'],
            $GLOBALS['_cooked_test_insert_post_fails'],
            $GLOBALS['_cooked_test_get_col'],
            $GLOBALS['_cooked_test_wpdb_results'],
            $GLOBALS['_cooked_test_wpdb_updates'],
            $GLOBALS['_cooked_test_wpdb_update_fails'],
            $GLOBALS['_cooked_settings']['advanced'],
            $GLOBALS['_cooked_test_cache_deleted'],
            $GLOBALS['_cooked_test_current_user_can'],
            $GLOBALS['_cooked_test_is_admin'],
            $GLOBALS['pagenow']
        );
        parent::tearDown();
    }

    private function add_template( $key, $id = 900 ) {
        $template = new WP_Post();
        foreach ( [ 'ID' => $id, 'post_title' => ucfirst( $key ), 'post_name' => $key, 'post_type' => Templates::POST_TYPE, 'post_status' => 'publish', 'post_content' => strtoupper( $key ) ] as $field => $value ) {
            $template->$field = $value;
        }
        $GLOBALS['_cooked_test_posts'][ $id ] = $template;
        $GLOBALS['_cooked_test_get_posts']    = array_values( $GLOBALS['_cooked_test_posts'] );
    }

    private function allow_only( ...$capabilities ) {
        $GLOBALS['_cooked_test_current_user_can'] = function ( $capability ) use ( $capabilities ) {
            return in_array( $capability, $capabilities, true );
        };
    }

    private function screen() {
        return $this->capture_output(
            function () {
                include COOKED_DIR . 'templates/admin/parts/templates.php';
            }
        );
    }

    public function test_adding_a_template() {
        $this->add_template( 'holiday', 1 ); // The post the stubbed wp_insert_post() returns.

        $this->assertSame( [ 'template' => 'holiday', 'message' => 'saved' ], TemplatesScreen::process( [ 'do' => 'save', 'template' => '', 'name' => ' <b>Holiday</b> ', 'content' => 'NEW' ] ) );
        $this->assertSame( 'NEW', $GLOBALS['_cooked_test_inserted_posts'][0]['post_content'] );
    }

    public function test_a_template_without_a_name_gets_one() {
        TemplatesScreen::process( [ 'do' => 'save', 'template' => '', 'content' => 'NEW' ] );

        $this->assertSame( 'Untitled template', $GLOBALS['_cooked_test_inserted_posts'][0]['post_title'] );
    }

    public function test_saving_a_template_that_was_deleted_in_the_meantime_adds_none() {
        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'save', 'template' => 'gone', 'name' => 'Gone' ] ) );
        $this->assertSame( [], $GLOBALS['_cooked_test_inserted_posts'] );
    }

    public function test_a_failed_save_says_so() {
        $GLOBALS['_cooked_test_insert_post_fails'] = true;

        $this->assertSame( 'failed', TemplatesScreen::process( [ 'do' => 'save', 'name' => 'Holiday' ] )['message'] );
        $this->assertSame( 'failed', TemplatesScreen::process( [ 'do' => 'save', 'template' => 'classic', 'name' => 'Classic' ] )['message'] );
    }

    public function test_choosing_the_site_template() {
        $this->add_template( 'holiday' );

        $this->assertSame( [ 'message' => 'site' ], TemplatesScreen::process( [ 'do' => 'site', 'template' => 'holiday' ] ) );
        $this->assertSame( 'holiday', Templates::site_template()['key'] );
    }

    public function test_deleting_a_template_moves_its_recipes() {
        $this->add_template( 'holiday' );
        $this->add_template( 'summer', 901 );

        $this->assertSame( [ 'message' => 'deleted' ], TemplatesScreen::process( [ 'do' => 'delete', 'template' => 'holiday', 'move_to' => 'summer' ] ) );
        $this->assertSame( [ 'meta_value' => 'summer' ], $GLOBALS['_cooked_test_wpdb_updates'][0][1] );
        $this->assertSame( [ 900 ], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    public function test_a_template_stays_when_its_recipes_cannot_be_moved() {
        $this->add_template( 'holiday' );
        $GLOBALS['_cooked_test_wpdb_update_fails'] = true;

        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'delete', 'template' => 'holiday' ] ) );
        $this->assertArrayNotHasKey( '_cooked_test_deleted_posts', $GLOBALS );
    }

    /**
     * @dataProvider bad_targets
     */
    public function test_recipes_of_a_deleted_template_move_to_the_site_template_by_default( $move_to ) {
        $this->add_template( 'holiday' );

        TemplatesScreen::process( [ 'do' => 'delete', 'template' => 'holiday', 'move_to' => $move_to ] );

        $this->assertSame( [ 'meta_value' => 'classic' ], $GLOBALS['_cooked_test_wpdb_updates'][0][1] );
    }

    public function bad_targets() {
        return [ 'none' => [ '' ], 'unknown' => [ 'gone' ], 'itself' => [ 'holiday' ], 'not a string' => [ [ 'classic' ] ] ];
    }

    public function test_the_site_template_and_built_in_templates_cannot_be_deleted() {
        $this->add_template( 'holiday' );
        $this->add_template( 'classic', 901 );
        update_option( Templates::SITE_OPTION, 'holiday' );

        $this->assertSame( 'failed', TemplatesScreen::process( [ 'do' => 'delete', 'template' => 'holiday' ] )['message'] );
        $this->assertSame( 'failed', TemplatesScreen::process( [ 'do' => 'delete', 'template' => 'classic' ] )['message'] );
        $this->assertArrayNotHasKey( '_cooked_test_deleted_posts', $GLOBALS );
        $this->assertArrayNotHasKey( '_cooked_test_wpdb_updates', $GLOBALS );
    }

    private function add_unused_templates() {
        // "classic" and "pro" are edited copies of built-in ones; Cooked Pro is off.
        foreach ( [ 'holiday', 'summer', 'used', 'classic', 'pro' ] as $i => $key ) {
            $this->add_template( $key, 900 + $i );
        }
        update_option( Templates::SITE_OPTION, 'modern' );
        $GLOBALS['_cooked_test_wpdb_results'] = [ (object) [ 'template' => 'used', 'recipes' => '1' ] ];
    }

    public function test_only_listed_templates_that_are_still_unused_are_deleted() {
        $this->add_unused_templates();
        $this->assertSame( [ 'holiday' => 'Holiday', 'summer' => 'Summer' ], Templates::unused() );
        $this->assertStringContainsString( 'name="unused" value="holiday,summer"', $this->screen() );

        $this->assertSame( [ 'message' => 'unused' ], TemplatesScreen::process( [ 'do' => 'delete_unused', 'unused' => 'holiday,used,classic,pro,modern,gone' ] ) );
        $this->assertSame( [ 900 ], $GLOBALS['_cooked_test_deleted_posts'] );
        // A recipe that was not saved yet follows the site template from now on.
        $this->assertSame( [ 'meta_value' => 'modern' ], $GLOBALS['_cooked_test_wpdb_updates'][0][1] );
    }

    public function test_deleting_no_unused_template_is_not_a_success() {
        $this->add_unused_templates();

        foreach ( [ '', 'gone', 'used' ] as $unused ) {
            $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'delete_unused', 'unused' => $unused ] ) );
        }
        $this->assertArrayNotHasKey( '_cooked_test_deleted_posts', $GLOBALS );
    }

    private function trash_recipes_of( $key, $in_trash, $others = 0 ) {
        $GLOBALS['_cooked_test_wpdb_results'] = function ( $query ) use ( $key, $in_trash, $others ) {
            $recipes = false === strpos( $query, "'trash'" ) ? $in_trash + $others : $others;
            return $recipes ? [ (object) [ 'template' => $key, 'recipes' => (string) $recipes ] ] : [];
        };
    }

    public function test_a_template_of_a_recipe_in_the_trash_is_not_unused() {
        $this->add_template( 'holiday' );
        $this->add_template( 'summer', 901 );
        $this->trash_recipes_of( 'holiday', 1 );

        $this->assertSame( [], Templates::usage() );
        $this->assertSame( [ 'summer' => 'Summer' ], Templates::unused() );

        TemplatesScreen::process( [ 'do' => 'delete_unused', 'unused' => 'holiday,summer' ] );
        $this->assertSame( [ 901 ], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    public function test_deleting_a_template_mentions_its_recipes_in_the_trash() {
        $this->add_template( 'holiday' );
        $_GET['template'] = 'holiday';

        $this->assertStringNotContainsString( 'name="move_to"', $this->screen() );

        $this->trash_recipes_of( 'holiday', 0, 2 );
        $screen = $this->screen();
        $this->assertStringContainsString( 'Move its 2 recipes to', $screen );
        $this->assertStringNotContainsString( 'in the trash', $screen );

        $this->trash_recipes_of( 'holiday', 1, 2 );
        $screen = $this->screen();
        $this->assertStringContainsString( 'Move its 3 recipes to', $screen );
        $this->assertStringContainsString( 'This includes 1 recipe in the trash.', $screen );
        $this->assertStringContainsString( 'Saving changes the layout of 2 recipes.', $screen );
    }

    public function test_the_site_template_is_never_unused() {
        $this->add_template( 'holiday' );
        update_option( Templates::SITE_OPTION, 'holiday' );

        $this->assertSame( [], Templates::unused() );
        $this->assertStringNotContainsString( 'delete_unused', $this->screen() );
    }

    public function test_an_unused_template_stays_when_its_recipes_cannot_be_moved() {
        $this->add_unused_templates();
        $GLOBALS['_cooked_test_wpdb_update_fails'] = true;

        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'delete_unused', 'unused' => 'holiday' ] ) );
        $this->assertArrayNotHasKey( '_cooked_test_deleted_posts', $GLOBALS );
    }

    public function test_deleting_what_undo_needs_ends_undo() {
        $this->add_unused_templates();
        $warning = 'You can no longer undo the last switch after this.';
        update_option( TemplateSwitch::OPTION, [ 'to' => 'modern', 'site' => 'classic', 'count' => 1, 'recipes' => [ 'summer' => '5' ] ] );
        $this->assertStringContainsString( $warning, $this->screen() );

        TemplatesScreen::process( [ 'do' => 'delete_unused', 'unused' => 'holiday' ] );
        $this->assertNotNull( TemplateSwitch::last() );

        TemplatesScreen::process( [ 'do' => 'delete_unused', 'unused' => 'summer' ] );
        $this->assertNull( TemplateSwitch::last() );
        $this->assertStringNotContainsString( $warning, $this->screen() );
    }

    public function test_the_preview_mentions_elementor_pro_while_it_is_active() {
        $this->add_template( 'holiday' );
        $this->assertStringNotContainsString( 'Theme Builder', $this->screen() );

        define( 'ELEMENTOR_PRO_VERSION', '3.0.0' );
        $this->assertStringContainsString( 'Theme Builder', $this->screen() );
    }

    public function test_only_a_built_in_template_can_be_restored() {
        $this->add_template( 'holiday' );
        $this->assertSame( 'failed', TemplatesScreen::process( [ 'do' => 'restore', 'template' => 'holiday' ] )['message'] );
        $this->assertSame( 'failed', TemplatesScreen::process( [ 'do' => 'restore', 'template' => 'classic' ] )['message'] );

        $this->add_template( 'classic', 901 );
        $this->assertSame( [ 'template' => 'classic', 'message' => 'restored' ], TemplatesScreen::process( [ 'do' => 'restore', 'template' => 'classic' ] ) );
        $this->assertSame( [ 901 ], $GLOBALS['_cooked_test_deleted_posts'] );
    }

    public function test_an_unknown_action_changes_nothing() {
        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [ 'do' => 'explode', 'template' => 'classic' ] ) );
        $this->assertSame( [ 'message' => 'failed' ], TemplatesScreen::process( [] ) );
    }

    public function test_the_list_shows_who_uses_each_template() {
        $this->add_template( 'holiday' );
        $GLOBALS['_cooked_test_wpdb_results'] = [
            (object) [ 'template' => 'classic', 'recipes' => '12' ],
            (object) [ 'template' => 'custom', 'recipes' => '3' ],
        ];

        $html = $this->screen();

        $this->assertStringContainsString( 'Used by 12 recipes and all new ones', $html );
        $this->assertStringContainsString( 'Not in use', $html );
        $this->assertStringContainsString( '3 recipes have their own customized layout', $html );
        $this->assertSame( 1, substr_count( $html, 'Site template' ) );
        $this->assertStringNotContainsString( 'value="save"', $html );
    }

    public function test_the_switch_dialog_lists_templates_in_use() {
        $this->add_template( 'holiday' );
        $GLOBALS['_cooked_test_wpdb_results'] = [
            (object) [ 'template' => 'custom', 'recipes' => '3' ],
            (object) [ 'template' => 'holiday', 'recipes' => '1' ],
            (object) [ 'template' => 'classic', 'recipes' => '12' ],
        ];

        $html = $this->screen();

        preg_match_all( '/name="from\[\]" value="([^"]+)"/', $html, $matches );
        $this->assertSame( [ 'classic', 'holiday', 'custom' ], $matches[1] );
        $this->assertStringContainsString( '12 recipes on Classic', $html );
        $this->assertStringContainsString( '1 recipe on Holiday', $html );
        $this->assertStringContainsString( '3 customized recipes', $html );
        $this->assertSame( 3, substr_count( $html, '>Preview</button>' ) );
    }

    public function test_there_is_no_preview_while_recipes_have_no_page() {
        $this->add_template( 'holiday' );
        $this->assertStringContainsString( '<iframe', $this->screen() );

        $GLOBALS['_cooked_settings']['advanced'] = [ 'disable_public_recipes' ];
        $html                                    = $this->screen();
        $this->assertStringNotContainsString( '<iframe', $html );
        $this->assertStringContainsString( 'There is no preview because', $html );
        $this->assertStringContainsString( 'value="switch"', $html );
    }

    public function test_modern_is_new_until_it_is_used() {
        $new = '<span class="cooked-templates-label is-new">';
        $this->assertSame( 1, substr_count( $this->screen(), $new ) );

        $GLOBALS['_cooked_test_wpdb_results'] = [ (object) [ 'template' => 'modern', 'recipes' => '1' ] ];
        $this->assertStringNotContainsString( $new, $this->screen() );

        $GLOBALS['_cooked_test_wpdb_results'] = [];
        update_option( Templates::SITE_OPTION, 'modern' );
        $this->assertStringNotContainsString( $new, $this->screen() );
    }

    public function test_the_notice_offers_the_template_of_cooked_pro_while_it_is_active() {
        $offer = '/<strong>The new (.+?) layout is ready<\/strong>.*?data-template="(.+?)" data-name="(.+?)".*?name="do" value="dismiss"><input type="hidden" name="template" value="(.+?)"/s';
        $this->assertSame( 1, preg_match( $offer, $this->screen(), $offered ) );
        $this->assertSame( [ 'Modern', 'modern', 'Modern', 'modern' ], array_slice( $offered, 1 ) );

        $this->with_filter(
            'cooked_built_in_templates',
            function ( $templates ) {
                return $templates + [ 'pro' => [ 'name' => 'Pro', 'content' => 'PRO' ] ];
            },
            function () use ( $offer ) {
                foreach ( [ 'classic', 'modern' ] as $key ) {
                    update_option( Templates::SITE_OPTION, $key );
                    $this->assertSame( 1, preg_match( $offer, $this->screen(), $offered ) );
                    $this->assertSame( [ 'Pro', 'pro', 'Pro', 'pro' ], array_slice( $offered, 1 ) );
                }

                update_option( Templates::SITE_OPTION, 'pro' );
                $this->assertStringNotContainsString( 'layout is ready', $this->screen() );
            }
        );
    }

    public function test_the_editor_only_offers_what_is_possible() {
        $this->add_template( 'holiday' );

        $_GET = [ 'template' => 'classic' ];
        $html = $this->screen();
        $this->assertStringNotContainsString( 'value="site"', $html );
        $this->assertStringNotContainsString( 'value="restore"', $html );
        $this->assertStringNotContainsString( 'value="delete"', $html );

        $_GET = [ 'template' => 'holiday' ];
        $html = $this->screen();
        $this->assertStringContainsString( 'value="site"', $html );
        $this->assertStringContainsString( 'value="delete"', $html );
        $this->assertStringNotContainsString( 'value="restore"', $html );
        $this->assertStringNotContainsString( 'name="move_to"', $html );

        $GLOBALS['_cooked_test_wpdb_results'] = [ (object) [ 'template' => 'holiday', 'recipes' => '2' ] ];
        $html                                 = $this->screen();
        $this->assertStringContainsString( 'Saving changes the layout of 2 recipes.', $html );
        $this->assertStringContainsString( '<option value="classic" selected="selected">', $html );
        $this->assertStringNotContainsString( '<option value="holiday"', $html );

        $this->add_template( 'classic', 901 );
        $_GET = [ 'template' => 'classic' ];
        $this->assertStringContainsString( 'value="restore"', $this->screen() );
    }

    public function test_a_new_template_starts_with_the_site_template() {
        $this->add_template( 'holiday' );
        update_option( Templates::SITE_OPTION, 'holiday' );
        $_GET = [ 'add' => '1' ];

        $html = $this->screen();

        $this->assertStringContainsString( '>HOLIDAY</textarea>', $html );
        $this->assertStringContainsString( 'name="template" value=""', $html );
    }

    public function test_each_screen_needs_its_own_capability() {
        $this->allow_only( 'edit_cooked_default_template' );
        $this->assertSame( [ TemplatesScreen::PAGE ], array_keys( Cooked_Admin_Enqueues::app_screens() ) );

        $this->allow_only( 'edit_cooked_settings' );
        $this->assertArrayNotHasKey( TemplatesScreen::PAGE, Cooked_Admin_Enqueues::app_screens() );
        $this->assertArrayHasKey( 'cooked_settings', Cooked_Admin_Enqueues::app_screens() );

        $this->allow_only( 'edit_cooked_recipes' );
        $this->assertSame( [], Cooked_Admin_Enqueues::app_screens() );
    }

    private function filtered_query( $post_type = 'cp_recipe', $main = true ) {
        $GLOBALS['_cooked_test_is_admin'] = true;
        $GLOBALS['pagenow']               = 'edit.php';

        $query = new class( $post_type, $main ) {
            public $vars;
            private $main;

            public function __construct( $post_type, $main ) {
                $this->vars = [ 'post_type' => $post_type ];
                $this->main = $main;
            }

            public function is_main_query() {
                return $this->main;
            }

            public function get( $name ) {
                return $this->vars[ $name ] ?? '';
            }

            public function set( $name, $value ) {
                $this->vars[ $name ] = $value;
            }
        };
        ( new TemplatesScreen() )->filter_list( $query );

        return array_values( $query->vars['meta_query'] ?? [] );
    }

    public function test_the_recipe_list_can_show_one_template() {
        $this->assertSame( [], $this->filtered_query() );

        $_GET = [ 'cooked_template' => 'custom' ];
        $this->assertSame( [ [ 'key' => Templates::META_KEY, 'value' => 'custom' ] ], $this->filtered_query() );
        $this->assertSame( [], $this->filtered_query( 'post' ) );
        $this->assertSame( [], $this->filtered_query( 'cp_recipe', false ) );

        $_GET = [ 'cooked_template' => [ 'custom' ] ];
        $this->assertSame( [], $this->filtered_query() );
    }

    private function save_as_template( $post ) {
        $_POST = $post;
        $ajax  = ( new ReflectionClass( 'Cooked_Ajax' ) )->newInstanceWithoutConstructor();
        try {
            $ajax->save_as_template();
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'wp_send_json_error', $e->getMessage() );
        }
        return end( $GLOBALS['_cooked_test_json'] );
    }

    public function test_saving_a_recipes_layout_as_a_template() {
        $this->add_template( 'holiday', 1 );

        $this->assertSame( [ 'success' => true, 'data' => [ 'key' => 'holiday', 'name' => 'Holiday' ] ], $this->save_as_template( [ 'name' => 'Holiday', 'content' => 'OWN' ] ) );
        $this->assertSame( 'OWN', $GLOBALS['_cooked_test_inserted_posts'][0]['post_content'] );
    }

    public function test_saving_as_a_template_needs_the_capability_and_a_layout() {
        $this->assertFalse( $this->save_as_template( [ 'name' => 'Holiday' ] )['success'] );
        $this->assertFalse( $this->save_as_template( [ 'name' => [ 'Holiday' ], 'content' => 'OWN' ] )['success'] );

        $this->allow_only( 'edit_cooked_recipes', 'edit_cooked_settings' );
        $this->assertFalse( $this->save_as_template( [ 'name' => 'Holiday', 'content' => 'OWN' ] )['success'] );
        $this->assertSame( [], $GLOBALS['_cooked_test_inserted_posts'] );
    }
}
